<?php
define('maindir', __DIR__);
require maindir . "/config.php";

//-----------------------------------//
require ROOTPATH . "/bot_file/function/function_tel.php";
require ROOTPATH . "/include/db.php";
require ROOTPATH . "/include/hkbot.php";
require ROOTPATH . "/include/jdf.php";
require ROOTPATH . '/api/api.php';
require ROOTPATH . "/media/index.php";

check_cron_token();

// Atomically move an order to $new_status only if it is still in one of the $from statuses.
// Returns true for the single caller that won the transition, so refunds/notifications run once.
function claim_order_status($order_id, $new_status, array $from = ['pending', 'in progress'], array $extra = [])
{
	global $db;
	$res = $db->update('orders', array_merge($extra, ['status' => $new_status]), [
		'id'     => $order_id,
		'status' => $from
	]);
	return $res && $res->rowCount() > 0;
}

// Keeps the lock alive while a long run is still working (throttled to one write per 20s).
function cron_orders_heartbeat()
{
	static $last = 0;
	if (time() - $last >= 20) {
		update_option('last_cron_orders', time());
		$last = time();
	}
}

//--------------------------------------------------------------//
//--------------------------------------------------------------//
if (!get_option('cron_order_lock', 1)) {

	update_option('cron_order_lock', 1);

	$show_channel = get_option('channel_main', 0);
	$settings['channel_errors'] = get_option('channel_errors', 0);

	$api   = new api();
	$media = new media;
	$bot   = new hkbot(Token);

	// getMe can fail (timeout / Telegram error): retry once, then fall back to the last known username
	$getBotInfo = $bot->bot('getMe');
	if (empty($getBotInfo['result'])) {
		$getBotInfo = $bot->bot('getMe');
	}
	$numberId = $getBotInfo['result']['id'] ?? null;
	$idbot    = $getBotInfo['result']['username'] ?? get_option('bot_username', '');
	if (!empty($getBotInfo['result']['username']) && get_option('bot_username', '') !== $idbot) {
		update_option('bot_username', $idbot);
	}

	define('DIFF_TIME', get_diff_time());

	//--------------------------------------------------------------//
	//--------------------------------------------------------------//
	$result_multi_apis = $db->select('apis', '*', ['multi' => 1, 'smart_panel' => 1]);
	$checked_apis = [];

	if ($result_multi_apis) {
		foreach ($result_multi_apis as $api_multi) {

			$checked_apis[] = $api_multi['name'];

			$limit_multi = (int) get_option('limit_multi', 50);
			$rounds      = max(1, (int) get_option('multi_check_rounds', 3));
			$last_id     = 0;

			for ($round = 0; $round < $rounds; $round++) {

				cron_orders_heartbeat();

				$ord_multi_check = $db->select("orders", '*', [
					'api' => $api_multi['name'],
					'OR'  => ['status' => ['pending', 'in progress']],
					'id[>]' => $last_id,
					'ORDER' => ['id' => 'ASC'],
					'LIMIT' => $limit_multi,
					'code_api[!]' => 0
				]);

				if (!$ord_multi_check) break;
				$last_id = end($ord_multi_check)['id'];

				if ($ord_multi_check) {
					$ids = [];
					foreach ($ord_multi_check as $co) {
						$ids[] = $co['code_api'];
					}

					$res_api = $api->status_multi($api_multi, $ids);

					if (!empty($res_api['result']) && is_array($res_api['data'] ?? null)) {
						foreach ($res_api['data'] as $order => $val) {

							$fd = $db->get('orders', '*', [
								'code_api' => $order,
								'api'      => $api_multi['name']
							]);

							if (empty($fd) || !is_array($fd)) continue;
							$user_id = $fd['user_id'];


							if (isset($val['status'])) {
								$val['status'] = strtolower($val['status']);
								switch ($val['status']) {
									case 'pending':
										break;

									case 'in progress':
										if (claim_order_status($fd['id'], 'in progress', ['pending'])) {
											sm_user(['order_go', $fd, $show_channel], null, $user_id);
										}
										break;

									case 'completed':
										if (claim_order_status($fd['id'], 'completed')) {
											sm_user(['order_confirmation', $fd, $show_channel], null, $user_id);
										}
										break;

									case 'canceled':
									case 'refunded':
										if (!claim_order_status($fd['id'], 'canceled')) break;

										$usResult    = $db->get('users_information', '*', ['user_id' => $user_id]);
										$old_balance = $usResult['balance'];
										$new_balance = $old_balance + $fd['price'];

										insertTransaction('orders_back', $user_id, $old_balance, $new_balance, $fd['price'], $fd['id']);
										$db->update('users_information', [
											'balance[+]'      => $fd['price'],
											'amount_spent[-]' => $fd['price']
										], ['user_id' => $user_id]);

										sm_user(['order_cancel', $fd, $show_channel], null, $user_id);
										break;

									case 'partial':
										if (!claim_order_status($fd['id'], 'partial')) break;

										$val['remains'] = (isset($val['remains']) && $val['remains'] > 0) ? $val['remains'] : 0;
										$back = (($val['remains'] * $fd['price']) / $fd['count']);

										$usResult    = $db->get('users_information', '*', ['user_id' => $user_id]);
										$old_balance = $usResult['balance'];
										$new_balance = $old_balance + $back;

										insertTransaction('orders_back', $user_id, $old_balance, $new_balance, $back, $fd['id']);

										$db->update('users_information', [
											'balance[+]'      => $back,
											'amount_spent[-]' => $back
										], ['user_id' => $user_id]);

										sm_user(['order_partial', $fd, $back, $show_channel], null, $user_id);
										break;
								}
							} else {
								$decode_data = [];
								if (!empty($fd['extra_data'])) {
									$tmpDecode = json_decode((string)$fd['extra_data'], true);
									if (is_array($tmpDecode)) {
										$decode_data = $tmpDecode;
									}
								}
								$decode_data['error_check'] = 'Error';
								claim_order_status($fd['id'], 'error', ['pending', 'in progress'], [
									'extra_data[JSON]' => $decode_data
								]);
							}
						}
					}
				}

				if (count($ord_multi_check) < $limit_multi) break;
			}
		}
	}

	//--------------------------------------------------------------//
	//--------------------------------------------------------------//
	$checked_apis[] = 'noapi';
	$order_unknown_days = (int) get_option('order_unknown_days', 15);

	$limit_single  = (int) get_option('limit', 100);
	$rounds_single = max(1, (int) get_option('single_check_rounds', 1));
	$last_id       = 0;

	for ($round = 0; $round < $rounds_single; $round++) {

		cron_orders_heartbeat();

		$orders_single_check = $db->select('orders', '*', [
			'api[!]' => $checked_apis,
			'OR' => ['status' => ['pending', 'in progress']],
			'id[>]' => $last_id,
			'ORDER' => ['id' => 'ASC'],
			'LIMIT' => $limit_single,
			'code_api[!]' => '0'
		]);

		if (!$orders_single_check) break;
		$last_id = end($orders_single_check)['id'];

		foreach ($orders_single_check as $order) {
			cron_orders_heartbeat();
			$now = (time() - $order['date']) / 86400;

			if ($now >= $order_unknown_days) {
				$db->update('orders', ['status' => 'unknow'], ['id' => $order['id']]);
				continue;
			}

			$api_info = $db->get('apis', '*', ['name' => $order['api']]);
			if ($api_info) {
				$result_order = $api->status($api_info, $order['code_api']);
				if ($result_order['result']) {
					$user_id = $order['user_id'];

					$result_order['data']['status'] = strtolower($result_order['data']['status']);

					switch ($result_order['data']['status']) {
						case 'pending':
							break;

						case 'in progress':
							if (claim_order_status($order['id'], 'in progress', ['pending'])) {
								sm_user(['order_go', $order, $show_channel], null, $user_id);
							}
							break;

						case 'completed':
							if (claim_order_status($order['id'], 'completed')) {
								sm_user(['order_confirmation', $order, $show_channel], null, $user_id);
							}
							break;

						case 'canceled':
						case 'refunded':
							if (!claim_order_status($order['id'], 'canceled')) break;

							$usResult    = $db->get('users_information', '*', ['user_id' => $user_id]);
							$old_balance = $usResult['balance'];
							$new_balance = $old_balance + $order['price'];

							insertTransaction('orders_back', $user_id, $old_balance, $new_balance, $order['price'], $order['id']);
							$db->update('users_information', [
								'balance[+]'      => $order['price'],
								'amount_spent[-]' => $order['price']
							], ['user_id' => $user_id]);

							sm_user(['order_cancel', $order, $show_channel], null, $user_id);
							break;

						case 'partial':
							if (!claim_order_status($order['id'], 'partial')) break;

							$remains = (isset($result_order['data']['remains']) && $result_order['data']['remains'] > 0) ? $result_order['data']['remains'] : 0;
							$back = (($remains * $order['price']) / $order['count']);

							$usResult    = $db->get('users_information', '*', ['user_id' => $user_id]);
							$old_balance = $usResult['balance'];
							$new_balance = $old_balance + $back;

							insertTransaction('orders_back', $user_id, $old_balance, $new_balance, $back, $order['id']);

							$db->update('users_information', [
								'balance[+]'      => $back,
								'amount_spent[-]' => $back
							], ['user_id' => $user_id]);

							sm_user(['order_partial', $order, $back, $show_channel], null, $user_id);
							break;
					}
				}
			}
		}

		if (count($orders_single_check) < $limit_single) break;
	}

	//--------------------------------------------------------------//
	//--------------------------------------------------------------//
	$limit_add  = 50;
	$rounds_add = max(1, (int) get_option('add_order_rounds', 1));
	$last_id    = 0;

	for ($round = 0; $round < $rounds_add; $round++) {

		cron_orders_heartbeat();

		$result_add_order = $db->select("orders", '*', [
			'status'   => 'pending',
			'api[!]'   => 'noapi',
			'code_api' => '0',
			'id[>]'    => $last_id,
			'ORDER'    => ['id' => 'ASC'],
			'LIMIT'    => $limit_add
		]);

		if (!$result_add_order) break;
		$last_id = end($result_add_order)['id'];

		foreach ($result_add_order as $order) {
			cron_orders_heartbeat();
			$now = (time() - $order['date']) / 86400;

			if ($now >= $order_unknown_days) {
				$db->update('orders', ['status' => 'unknow'], ['id' => $order['id']]);
				continue;
			}

			$api_info = $db->get('apis', '*', ['name' => $order['api']]);
			if (!$api_info) continue;

			if ($api_info['status'] != 1) {
				$user_id = $order['user_id'];

				$decode_data = !empty($order['extra_data'])
					? json_decode((string)$order['extra_data'], true)
					: [];

				$decode_data['error'] = 'Api status is off';

				if (!claim_order_status($order['id'], 'error', ['pending'], ['extra_data[JSON]' => $decode_data])) continue;

				$usResult = $db->get('users_information', '*', ['user_id' => $user_id]);
				$old_balance = $usResult['balance'];
				$new_balance = $old_balance + $order['price'];

				insertTransaction(
					'orders_back',
					$user_id,
					$old_balance,
					$new_balance,
					$order['price'],
					$order['id']
				);

				$db->update('users_information', [
					'balance[+]'      => $order['price'],
					'amount_spent[-]' => $order['price']
				], ['user_id' => $user_id]);

				sm_user(['order_cancel', $order, $show_channel], null, $user_id);
				sm_channel('channel_errors', [
					'order_add_error',
					$order,
					'Api status is off'
				]);

				continue;
			}

			$link     = $order['link'];
			$count    = $order['count'];
			$user_id  = $order['user_id'];
			$decode_data = !empty($order['extra_data'])
				? json_decode((string)$order['extra_data'], true)
				: [];

			$service  = $decode_data['product']['service_id'] ?? 0;
			$comments = $decode_data['comments'] ?? null;

			if ($db->get('orders', 'status', ['id' => $order['id']]) == 'pending') {
				$add_info = $api->add_order($api_info, $service, $link, $count, $comments);

				if ($add_info['result']) {
					$db->update('orders', ['code_api' => $add_info['order']], ['id' => $order['id']]);
				} else {
					$decode_data['error'] = $add_info['error'] ?? 'Error';
					if (!claim_order_status($order['id'], 'error', ['pending'], ['extra_data[JSON]' => $decode_data])) continue;

					$usResult    = $db->get('users_information', '*', ['user_id' => $user_id]);
					$old_balance = $usResult['balance'];
					$new_balance = $old_balance + $order['price'];

					insertTransaction('orders_back', $user_id, $old_balance, $new_balance, $order['price'], $order['id']);

					$db->update('users_information', [
						'balance[+]'      => $order['price'],
						'amount_spent[-]' => $order['price']
					], ['user_id' => $user_id]);

					sm_user(['order_cancel', $order, $show_channel], null, $user_id);
					sm_channel('channel_errors', ['order_add_error', $order, $decode_data['error']]);
				}
			}
		}

		if (count($result_add_order) < $limit_add) break;
	}

	echo 'OK';

	update_option('cron_order_lock', 0);
	update_option('last_cron_orders', time());
} else {
	echo 'Lock';
	$now  = time();
	$last = get_option('last_cron_orders', time()) + 120;
	if ($now >= $last) {
		update_option('cron_order_lock', 0);
		update_option('last_cron_orders', time());
	}
}

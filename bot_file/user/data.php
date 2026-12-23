<?php
function user_data()
{
	extract($GLOBALS);
	
	switch ($data) {
		case text_starts_with($data, 'quickpay_'):
			alert_user(['wallet_top_up'], true);
			break;
		case 'fyk':
			alert_user(['fyk']);
			break;
		case 'close':
			edt_user(['close']);
			break;
		case 'ozv':
			if ($tch['status'] == 'joined') {
				$bot->delete_msg($fid, $message_id);
				handleStart('start');
				alert_user(['joined']);
			} else {
				alert_user(['not_join'], true);
			}
			break;
		case 'rules_accept':
			# stored in user_settings (no column): the time the user accepted the rules
			set_user_setting((int) $fid, 'rules_ok', time());
			user_set_step();
			alert_user(['rules_accepted']);
			edk_user(['rules_done']);
			sm_user(['rules_accepted_msg'], ['home']);
			break;
		case 'support':
			if (empty($section_status['main']['support'])) {
				alert_user(['off_support'], true);
				break;
			}
			if (max(0, (int) $user['ticket']) >= $settings['ticket']) {
				alert_user(['pending_support'], true);
				break;
			}
			alert_user(['none']);
			user_set_data(['step' => 'poshtibani2', 'data' => media_text('user.support_reply_again')]);
			sm_user(['support'], ['back']);
			break;
		case text_starts_with($data, "ref_join"):
			if ($tch['status'] == 'joined') {
				$bot->delete_msg($fid, $message_id);
				$referral_id = str_replace('ref_join', '', $data);

				if (is_numeric($referral_id)) {
					if ($fid != $referral_id) {
						if ($db->has('users_information', ['user_id' => $referral_id])) {
							if (!$db->has('users_information', ['user_id' => $fid])) {
								if (!$section_status['free']['number']) {

									processReferral($referral_id, $fid);

									handleStart('start');
								} else {
									$db->insert('users_information', ['user_id' => $fid, 'step' => 'oknum', 'referral_id' => $referral_id . 'off', 'join_date' => time()]);
									sm_user(['referral_authentication'], ['request_contact']);
									StartGift($fid);
								}
							} else {
								handleStart('start');
							}
						} else {
							handleStart('start');
						}
					} else {
						handleStart('start');
					}
				} else {
					handleStart('start');
				}
			} else {
				alert_user(['not_join'], true);
			}

			break;
		case text_starts_with($data, "orderstatus_"):
			$id = substr($data, strlen('orderstatus_'));
			$order = ctype_digit($id) ? $db->get('orders', '*', ['id' => $id, 'user_id' => $fid]) : null;
			if ($order) {
				alert_user(['result_order_inline', $order]);
				$messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
				$receipt = $messages['user'] ?? [];
				if ((string) ($receipt['chat'] ?? '') === (string) $cid && (int) ($receipt['message'] ?? 0) === (int) $message_id) {
					order_repair_stored_user_receipt($id);
				}
			}
			break;
		case text_starts_with($data, "price_info_"):
			$str = str_replace('price_info_', '', $data);
			$ex = explode('_', $str);
			$type = $ex['0'];
			switch ($type) {
				case 'category':
					$type_2 = $ex['1'];
					switch ($type_2) {
						case 'show':
							$id = $ex['2'];
							$categoryResult = $db->get('categories', '*', ['id' => $id]);
							if ($categoryResult) {
								if ($db->has('categories', ['category_id' => $categoryResult['id']])) {
									$result = get_category(['inline', 'offset' => 0], $categoryResult['id']);
									if ($result) {
										$c = $db->count('categories', ['status' => 1, 'category_id' => $categoryResult['id']]);
										edk_user(['price_info', $result, $c, $categoryResult['id'], 0]);
									} else {
										alert_user(['not_found']);
									}
								} else {
									if ($db->has('products', ['category_id' => $categoryResult['id']])) {
										$result = get_products(['inline', 'offset' => 0], $categoryResult['id']);
										if ($result) {

											$c = get_products_count($categoryResult['id']);
											edt_user(['price_info'], ['price_info_products', $result, $c, $categoryResult['id'], 0]);
										} else {
											alert_user(['not_found']);
										}
									} else {
										alert_user(['not_found']);
									}
								}
							} else {
								alert_user(['not_found']);
							}
							break;
						case 'page':
							$depth = $ex['2'];
							$depth = ($depth == '0') ? null : $depth;
							$displaySettings = ($depth === null)
								? json_decode($settings['display_category'], true)
								: json_decode($settings['display_sub_category'], true);

							$page = $displaySettings['page'];
							$now = $ex['3'];
							$nex = $now + $page;
							$bef = $now - $page;

							$result = get_category(['inline', 'offset' => $now], $depth);
							$c = $db->count('categories', ['status' => 1, 'category_id' => $depth]);
							edk_user(['price_info', $result, $c, $depth, $now]);
							break;
						case 'back':
							$id = $ex['2'];
							$categoryResult = $db->get('categories', '*', ['id' => $id]);
							if ($categoryResult) {
								if ($categoryResult['category_id'] == null) {

									$displaySettings = json_decode($settings['display_category'], true);
									$depth = null;
									$now = 0;

									$result = get_category(['inline', 'offset' => $now], $depth);
									$c = $db->count('categories', ['status' => 1, 'category_id' => $depth]);
									edk_user(['price_info', $result, $c, $depth, $now]);
								} else {

									$result = get_category(['inline', 'offset' => 0], $categoryResult['category_id']);
									if ($result) {
										$c = $db->count('categories', ['status' => 1]);
										edt_user(['price_info'], ['price_info', $result, $c, $categoryResult['category_id'], 0]);
									} else {
										alert_user(['not_found']);
									}
								}
							} else {
								alert_user(['not_found']);
							}

							break;
						default:
							break;
					}
					break;
				case 'product':
					$type_2 = $ex['1'];
					switch ($type_2) {
						case 'show':
							$code = $ex['2'];
							$result_product = $db->get('products', '*', ['status' => 1, 'id' => $code]);
							if ($result_product) {
								if ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1])) {
									alert_user(['off_product']);
									break;
								}

								$quote = order_price_quote($result_product, $user);
								if ($quote === null) {
									alert_user(['off_product'], true);
									break;
								}
								['price' => $price, 'price_once' => $price_once, 'affordable' => $how_much] = $quote;

								edt_user(['price_info_products', $result_product, $price, $price_once, $how_much], ['product_info', $result_product]);
							} else {
								alert_user(['not_found']);
							}
							break;
						case 'back':
							$category_id = $ex['2'];
							$categoryResult = $db->get('categories', '*', ['id' => $category_id]);
							if ($categoryResult) {
								$result = get_products(['inline', 'offset' => 0], $categoryResult['id']);
								if ($result) {
									$c = get_products_count($categoryResult['id']);
									edt_user(['price_info'], ['price_info_products', $result, $c, $categoryResult['id'], 0]);
								} else {
									alert_user(['not_found']);
								}
							} else {
								alert_user(['not_found']);
							}
							break;
						case 'page':
							$depth = $ex['2'];
							$now = $ex['3'];

							$result = get_products(['inline', 'offset' => $now], $depth);
							$c = get_products_count($depth);
							edt_user(['price_info'], ['price_info_products', $result, $c, $depth, $now]);
							break;
						case 'order':
							if ($section_status['main']['buy']) {
								if (rules_gate()) {
									alert_user(['none']);
									break;
								}
							$name_e = $ex['2'];

							$result_product = $db->get('products', '*', ['status' => 1, 'id' => $name_e]);

							if ($result_product) {
								if ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1])) {
									alert_user(['off_product']);
									break;
								}

								$bot->delete_msg($fid, $message_id);
								
								$userdata = [];
								$userdata['now'] = 0;
								$userdata['category'] = [];
								
								$category_id = $result_product['category_id'];
								$category_path = [];
								
								while ($category_id) {
									$category = $db->get('categories', '*', ['id' => $category_id]);
									if ($category) {
										array_unshift($category_path, [
											'id' => $category['id'],
											'name' => json_decode($category['name']),
											'offset' => 0
										]);
										$category_id = $category['category_id'];
										$userdata['now']++;
									} else {
										break;
									}
								}
								
								$userdata['category'] = $category_path;

								$quote = order_price_quote($result_product, $user);
								if ($quote === null) {
								    user_set_step();
								    sm_user(['off_product'], ['home']);
								    break;
								}
								['price' => $price, 'price_once' => $price_once, 'affordable' => $how_much, 'pricing' => $userdata['pricing']] = $quote;
								$userdata['product'] =  ['product' => $result_product['id'], 'min' => $result_product['min'], 'max' => $result_product['max'], 'price_once' => $price_once];
								
								if ($result_product['type'] == 'custom_comments') {
									user_set_data(['step' => 'buy3', 'data[JSON]' => $userdata, 'type' => $result_product['type']]);
									sm_user(['shop4_comments', $result_product, $price, $price_once, $result_product['min'], $result_product['max']], ['back_to_before']);
								} elseif ($result_product['min'] == 1 && $result_product['max'] == 1) {
									$price_once = order_total(1, $price_once);
									$userdata['product']['price_once'] = $price_once;
									$userdata['price'] = $price_once;
									$userdata['count'] = 1;
									$link_text = product_link_pattern($result_product)['text'];
									user_set_data(['step' => 'buy5', 'data[JSON]' => $userdata, 'type' => $result_product['type']]);
									sm_user(['shop4_direct_link', $result_product, $price, $price_once, $link_text], ['back_to_before']);
								} else {
									user_set_data(['step' => 'buy3', 'data[JSON]' => $userdata, 'type' => $result_product['type']]);
									sm_user(['shop4', $result_product, $price, $price_once, $how_much], ['back_to_before']);
								}
							} else {
								sm_user(['shop_justkey']);
							}
						}else{
							alert_user(['off_buy']);
						}
							break;
					}
					break;
				default:
					break;
			}
			break;
		case text_starts_with($data, "backcoin_"):
			$code = str_replace('backcoin_', '', $data);

			$result = $db->has('payment_gateways', ['status' => 1]);
			if ($result) {
				$getTr = $db->get('transactions', '*', ['id' => $code, 'user_id' => $fid]);
				if (!$getTr) {
					break;
				}
				$code = $getTr['id'];
				$text = $getTr['amount'];

				$decode = json_decode($getTr['data'], true);
				$paymentType = 'IRT';
				if (isset($decode['payment_type'])) {
					$paymentType = $decode['payment_type'];
				}

				$result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => $paymentType]);

				edt_user(['payment_text', $user, $code, $text], ['payment_gateways', $result, $text, $paymentType === 'IRT' ? $dominIR : $domin, $code]);
				user_set_step();
			}
			break;
		case text_starts_with($data, "gift_code_"):
			$id = str_replace('gift_code_', '', $data);
			user_set_data(['step' => 'gift_code', 'link' => $message_id, 'data' => $id]);
			edt_user(['gift_code'], ['back_to_payment', $id]);
			break;
		case text_starts_with($data, "userpayment_"):
			$page = str_replace('userpayment_', '', $data);
			$n = $settings['last_transactions_page'];
			$nex = $page + $n;
			$bef = $page - $n;

			$result = $db->select('transactions', '*', ['user_id' => $fid, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [$page, $n], 'type' => 'payment']);
			if ($result) {
				$c = $db->count('transactions', ['user_id' => $fid, 'type' => 'payment']);
				$tx = transactionslist($result);
				edt_rich_user(['last_payment', $tx], ['last_payment', $c,  $n, $bef, $nex]);
			} else {
				edt_rich_user(['not_payment']);
			}

			break;
		case text_starts_with($data, "userorder_"):
			$page = str_replace('userorder_', '', $data);
			$n = $settings['last_order_page'];
			$nex = $page + $n;
			$bef = $page - $n;

			$result = $db->select('orders', '*', ['user_id' => $fid, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [$page, $n]]);
			if ($result) {
				$c = $db->count('orders', ['user_id' => $fid]);
				$tx = orderlist($result);
				edt_rich_user(['last_order', $tx], ['last_order', $c,  $n, $bef, $nex]);
			} else {
				edt_rich_user(['not_order']);
			}
			break;
		case text_starts_with($data, "send_receipt_"):
			if ($user['step'] !== 'payment_offline_1') {
				alert_user(['none']);
				break;
			}
			[, , $amount, $bank_amount] = array_pad(explode('_', $data, 4), 4, null);
			$amount = parse_amount($amount ?? '');
			$bank_amount = parse_amount($bank_amount ?? '', false);
			if ($amount === null || $amount < $settings['min_deposit'] || $amount > $settings['max_deposit']) {
				alert_user(['amount_deposit_wrong', $settings['min_deposit'], $settings['max_deposit']], true);
				break;
			}
			if (require_payment_card_verification($user, !empty($section_status['payment']['offline_verify']), $amount)) {
				alert_user(['none']);
				break;
			}
			$quote = $bank_amount === null ? $amount : js(['amount' => $amount, 'bank_amount' => $bank_amount]);
			user_set_data(['step' => 'payment_offline_2', 'data' => $quote]);
			alert_user(['none']);
			$bot->delete_msg($fid, $message_id);
			sm_user(['send_receipt_photo', $amount, $bank_amount], ['back']);
			break;
		default:
			break;
	}
}

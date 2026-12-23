<?php

function admin_data_global()
{
    extract($GLOBALS);

    switch ($data) {
        case  'backadmin':
        case  'admin_back':
            $bot->delete_msg($fid, $message_id);
            admin_data(['step' => 'none', 'data' => 'none']);
            user_set_step('admin');
            sm_admin(['start_panel'], ['home', $access]);
            break;
        case 'close_panel':
            $bot->delete_msg($fid, $message_id);
            admin_close_followup();
            break;
        case 'fyk':
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminorderch_'):
            check_allow('ch_order', 'sub');
            if (!preg_match('/^adminorderch_([a-z]+)-(\d+)(?:-(\d+))?$/D', $data, $match)) {
                alert_admin(['none']);
                break;
            }
            [, $action, $id] = $match;
            $order = $db->get('orders', '*', ['id' => $id]);
            if (!$order) {
                alert_admin(['not_found_order', $id]);
                break;
            }
            $manual = $order['api'] === 'noapi';
            $status = $order['status'];
            $needs_review = !$manual && in_array($status, ['send_failed', 'needs_review'], true);
            $changed = null;
            if ($action === 'check') {
                alert_admin(['status_order', $order], true);
                $bot->edit_keyboard($cid, $message_id, order_admin_keyboard($order));
                break;
            }
            $revision = (int) $order['revision'];
            if (isset($match[3]) && (int) $match[3] !== $revision) {
                $bot->edit_keyboard($cid, $message_id, order_admin_keyboard($order));
                alert_admin(['order_action_stale'], true);
                break;
            }
            if ($action === 'link' && $needs_review && (string) $order['code_api'] === '0') {
                user_set_step('admin');
                admin_data(['step' => 'link_provider_order', 'data[JSON]' => ['order' => $id, 'chat' => $cid, 'message' => $message_id, 'revision' => $revision]]);
                sm_admin(['order_link_prompt', $id], ['back_panel_all']);
                alert_admin(['order_link_private']);
                break;
            }
            if ($action === 'retry' && $status === 'needs_review' && !$manual && (string) $order['code_api'] === '0') {
                $bot->edit_keyboard($cid, $message_id, media_admin_instance()->akeys('order_retry_confirmation', $order));
                alert_admin(['order_retry_check'], true);
                break;
            }

            switch ($action) {
                case 'go':
                    if ($manual) {
                        $changed = order_change_status($id, ['pending'], 'in progress', revision: $revision);
                    }
                    break;
                case 'confirm':
                    if (!$manual) {
                        $changed = order_change_status($id, ['waiting'], 'pending', [], null, '0', $revision);
                    }
                    break;
                case 'retry':
                case 'reset':
                    if (!$manual) {
                        $changed = order_change_status($id, [$action === 'retry' ? 'send_failed' : 'needs_review'], 'pending', [
                            'dispatch_attempts' => 0, 'dispatch_next_at' => time(), 'dispatch_claimed_at' => 0, 'provider_result' => null,
                        ], null, '0', $revision);
                    }
                    break;
                case 'recheck':
                    if (!$manual && (string) $order['code_api'] !== '0') {
                        $changed = order_change_status($id, ['needs_review', 'send_failed'], 'pending', [
                            'last_checked_at' => 0, 'provider_result[JSON]' => ['recheck_at' => time()],
                        ], null, (string) $order['code_api'], $revision);
                    }
                    break;
                case 'cancel':
                    $allowed = $manual ? ['pending', 'in progress'] : ['pending', 'waiting', 'send_failed', 'needs_review'];
                    $code = $manual ? null : ($needs_review ? (string) $order['code_api'] : '0');
                    $cancel_click = ['admin' => (string) $fid, 'callback' => (string) $call_back_id,
                        'update_id' => (int) ($update['update_id'] ?? 0)];
                    $changed = order_change_status($id, $allowed, 'canceled', [], $order['price'], $code, $revision, $cancel_click);
                    if (!empty($changed['cancel_confirmation_required'])) {
                        alert_admin(['order_cancel_confirm'], true);
                        break 2;
                    }
                    break;
                case 'completed':
                    if ($manual) {
                        $changed = order_change_status($id, ['in progress'], 'completed', revision: $revision);
                    } elseif ($needs_review) {
                        $changed = order_change_status($id, ['send_failed', 'needs_review'], 'completed', code: (string) $order['code_api'], revision: $revision);
                    }
                    break;
            }

            $current = $db->get('orders', '*', ['id' => $id]);
            $receipts = json_decode($current['receipt_messages'] ?? '', true) ?: [];
            $known_message = false;
            foreach ($receipts as $receipt) {
                if (isset($receipt['chat'], $receipt['message']) && (string) $receipt['chat'] === (string) $cid && (int) $receipt['message'] === (int) $message_id) {
                    $known_message = true;
                    break;
                }
            }
            if (!$known_message || !$changed) {
                $bot->edit_keyboard($cid, $message_id, order_admin_keyboard($current));
            }
            if ($changed) {
                alert_admin([match ($action) {
                    'retry', 'reset' => 'order_retry_queued',
                    'cancel' => 'cancel_order',
                    'completed' => 'order_completed',
                    default => 'none',
                }]);
                order_publish_status($id);
                notify_referral_commission($changed['commission'] ?? null);
            } else {
                alert_admin([$action === 'cancel' ? 'cant_cancel_order' : 'order_action_stale', $current], true);
            }
            break;
        case text_starts_with($data, 'admintiket_'):
            check_allow('support', 'sub');
            $str = str_replace('admintiket_', '', $data);
            $ex = explode('_', $str);
            $type = $ex['0'];
            $user_id = $ex['1'];
            $link = null;
            if ($tc == 'channel' || $tc == 'supergroup' || $tc == 'group') {
                if (isset($message['chat']['username'])) {
                    $link = 'https://t.me/' . $message['chat']['username'] . '/' . $message_id;
                } else {
                    # private chat: t.me/c/<id without -100>/<message>
                    $link = 'https://t.me/c/' . preg_replace('/^-100/', '', (string) $cid) . '/' . $message_id;
                }
            }
            switch ($type) {
                case 'answer':
                    user_set_step('admin');
                    $mm = sm_admin(['send_answer', $link], ['back_panel_all'])['result']['message_id'];
                    admin_data(['step' => 'send_answer_1', 'data[JSON]' => ['id' => $user_id, 'chat' => $cid, 'msgid' => $message_id, 'remsg' => $mm]]);
                    support_release_ticket($user_id);
                    edk_admin(['support', 1, $user_id], $message_id, $cid);
                    break;
                case 'again':
                    user_set_step('admin');
                    $mm = sm_admin(['send_answer', $link], ['back_panel_all'])['result']['message_id'];
                    admin_data(['step' => 'send_answer_1', 'data[JSON]' => ['id' => $user_id, 'chat' => $cid, 'msgid' => $message_id, 'remsg' => $mm]]);
                    break;
                case 'rad':
                    support_release_ticket($user_id);
                    edk_admin(['support', 2, $user_id], $message_id, $cid);
                    break;
                case 'info':
                    $result = $db->get('users_information', '*', ['user_id' => $user_id]);
                    $id = $result['user_id'];
                    $name = $bot->getChatMember($id);
                    sm_rich_admin(['userinfo_2', $result, $name], ['userinfo_data', $id]);
                    break;
                default:
                    break;
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminupuser_'):
            check_allow('userinfo');
            $id = str_replace('adminupuser_', '', $data);
            $res = $db->get('users_information', '*', ['user_id' => $id]);
            if (!$res) {
                alert_admin(['userinfo_4'], true);
                break;
            }
            $name = $bot->getChatMember($id);
            edt_rich_admin(['userinfo_2', $res, $name], ['userinfo_data', $id]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminorder_'):
            $str = str_replace('adminorder_', '', $data);
            $ex = explode('_', $str);
            $id = $ex[1];
            $page = 10;
            $now = $ex[0];
            $nex = $now + $page;
            $bef = $now - $page;
            $result = null;
            $c = 0;
            $result = $db->select('orders', '*', ['user_id' => $id, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [$now, $page]]);
            $c = $db->count('orders', ['user_id' => $id]) ?? 0;
            edt_rich_admin(['userinfo_orders', $result, $id, $nex, $page, $c, $db, $api], ['userinfo_data_page', 'adminorder', $c, $id, $nex, $bef]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminpayment_'):
            $str = str_replace('adminpayment_', '', $data);
            $ex = explode('_', $str);
            $id = $ex[1];
            $page = 10;
            $now = $ex[0];
            $nex = $now + $page;
            $bef = $now - $page;
            $result = null;
            $c = 0;
            $payment_types = ['payment', 'payment_offline'];
            $result = $db->select('transactions', '*', ['user_id' => $id, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [$now, $page], 'type' => $payment_types]);
            $c = $db->count('transactions', ['user_id' => $id, 'type' => $payment_types]) ?? 0;
            edt_rich_admin(['userinfo_payments', $result, $id, $nex, $page, $c], ['userinfo_data_page', 'adminpayment', $c, $id, $nex, $bef]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'admintrans_'):
            $str = str_replace('admintrans_', '', $data);
            $ex = explode('_', $str);
            $id = $ex[1];
            $page = 10;
            $now = $ex[0];
            $nex = $now + $page;
            $bef = $now - $page;
            $result = null;
            $c = 0;
            $balance_log_types = [
                'gift',
                'gift_code',
                'gift_payout',
                'gift_move',
                'managment',
                'send_balance',
                'receive_balance',
                'orders',
                'orders_back'
            ];
            $result = $db->select('transactions', '*', ['user_id' => $id, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [$now, $page], 'type' => $balance_log_types]);
            $c = $db->count('transactions', ['user_id' => $id, 'type' => $balance_log_types]);
            edt_rich_admin(['userinfo_trs', $result, $id, $nex, $page, $c], ['userinfo_data_page', 'admintrans', $c, $id, $nex, $bef]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'verifycard-'):
            check_allow('card', 'sub');
            $str = str_replace('verifycard-', '', $data);
            $ex = explode('-', $str);
            $type = $ex['0'];
            $user_id = $ex['1'];
            $result = $db->get('users_information', '*', ['user_id' => $user_id]);
            if (!$result || ($type !== 'info' && $result['payment_card'] !== 'wait')) {
                alert_admin(['card_already_reviewed']);
                break;
            }
            switch ($type) {
                case 'ok':
                    $link = null;
                    if ($tc == 'channel') {
                        if (isset($message['chat']['username'])) {
                            $uid = $message['chat']['username'];
                        } else {
                            $uid = $cid;
                        }
                        $link = 'https://t.me/' . $uid . '/' . $message_id;
                    }
                    user_set_step('admin');
                    $mm = sm_admin(['set_user_card', $link], ['back_panel_all'])['result']['message_id'];
                    admin_data(['step' => 'set_user_card', 'data[JSON]' => ['id' => $user_id, 'chat' => $cid, 'msgid' => $message_id, 'remsg' => $mm]]);
                    alert_admin(['none']);
                    break;
                case 'nok':
                    $changed = $db->update('users_information', ['payment_card' => '0'], ['user_id' => $user_id, 'payment_card' => 'wait']);
                    if ($changed->rowCount()) {
                        sm_to_user(['reject_card'], null, $user_id);
                        edk_admin(['verify_keys', 2], $message_id, $cid);
                    }
                    alert_admin([$changed->rowCount() ? 'none' : 'card_already_reviewed']);
                    break;
                case 'info':

                    $id = $result['user_id'];
                    $name = $bot->getChatMember($id);
                    sm_rich_admin(['userinfo_2', $result, $name], ['userinfo_data', $id]);
                    alert_admin(['sended']);
                    break;
                default:
                    break;
            }
            break;
        case text_starts_with($data, 'payout_'):
            check_allow('payout', 'sub');
            if (!preg_match('/^payout_(ok|nok)_(\d+)$/D', $data, $action)) {
                alert_admin(['none']);
                break;
            }
            [, $decision, $id] = $action;
            if ($db->get('transactions', 'type', ['id' => $id]) !== 'gift_payout') {
                alert_admin(['checked_transaction']);
                break;
            }
            $approved = $decision === 'ok';
            $payout = settle_gift_payout($id, $approved);
            alert_admin([$payout ? 'none' : 'checked_transaction']);
            transaction_publish_admin_buttons($id, ['chat' => $cid, 'message' => $message_id], $payout !== null);
            if ($payout) {
                sm_to_user([$approved ? 'ok_payout' : 'cancel_payout'], null, $payout['user_id']);
            }
            break;
        case 'stats_summary':
            show_admin_stats_summary(true);
            alert_admin(['none']);
            break;
        case 'statistics':
            $number_user = number_format($db->count('users_information')) ?: 0;
            $today1 = date('Y/m/d');
            $today = strtotime("now");
            $yes = strtotime($today1 . "-1 day");
            $yes2 = strtotime($today1 . "-2 day");
            $today_member = number_format($db->count('users_information', 'user_id', ['join_date[<>]' => [$yes, $today]])) ?: 0;
            $yesterdate_member = number_format($db->count('users_information', 'user_id', ['join_date[<>]' => [$yes2, $yes]])) ?: 0;
            $number_user_block = number_format($db->count('users_information', ['block' => 1])) ?: 0;
            $number_order = number_format($db->count('orders')) ?: 0;
            $order_cheack_api = number_format($db->count('orders', ['api[!]' => 'noapi', 'status' => ['pending', 'in progress']])) ?: 0;
            $order_cheack_no_api = number_format($db->count('orders', ['api' => 'noapi', 'status' => 'pending'])) ?: 0;
            $number_payment = number_format($db->count('transactions', ['status' => [1, 100], 'type' => ['payment', 'payment_offline']])) ?: 0;
            $number_payment_creted = number_format($db->count('transactions', 'id', ['type' => ['payment', 'payment_offline']])) ?: 0;

            $ba1 = max(0, $db->sum('users_information', 'balance') ?? 0);
            $users_balance = nformat($ba1, null, '.', ',');

            $ba2 = max(0, $db->sum('users_information', 'gift') ?? 0);
            $users_gift_balance = nformat($ba2, null, '.', ',');

            $ba3 = max(0, $db->sum('transactions', 'amount', ['status' => 1, 'type' => ['payment', 'payment_offline']]) ?? 0);
            $amount_paid = nformat($ba3, null, '.', ',');

            $usd_rate = nformat(get_option('usd_rate', 0), null, '.', ',');
            $usd_mode = get_option('usd_rate_mode', 'manual');

            edt_rich_admin([
                'more_stats',
                $number_user,
                $today_member,
                $yesterdate_member,
                $number_user_block,
                $number_order,
                $order_cheack_api,
                $order_cheack_no_api,
                $number_payment,
                $number_payment_creted,
                $users_balance,
                $users_gift_balance,
                $amount_paid,
                $usd_rate,
                $usd_mode,
                $settings['version']
            ], ['more_stats', 1]);
            alert_admin(['none']);
            break;

        case 'grp_list':
            check_allow('channels');
            edt_admin(['grp_list', count(group_list())], ['grp_list_kb', group_list()]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'grp_open_'):
            check_allow('channels');
            group_panel(str_replace('grp_open_', '', $data));
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'grp_roles_'):
            check_allow('channels');
            $chat_id = str_replace('grp_roles_', '', $data);
            $row = group_get($chat_id);
            if ($row) {
                edt_admin(['grp_roles', $row['title']], ['grp_roles_kb', ['group' => $row, 'roles' => group_roles($chat_id)]]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'grp_role_'):
            check_allow('channels');
            if (preg_match('/^grp_role_(channel_[a-z_]+)_(-?\d+)$/', $data, $m) && isset(topic_channel_keys()[$m[1]]) && ($row = group_get($m[2]))) {
                # on: the option points to this group, off: back to the default (the owner's private chat)
                if (isset(group_roles($m[2])[$m[1]])) {
                    update_option($m[1], (string) admins[0]);
                } else {
                    update_option($m[1], $m[2]);
                }
                edt_admin(['grp_roles', $row['title']], ['grp_roles_kb', ['group' => $row, 'roles' => group_roles($m[2])]]);
                alert_admin(['ch_saved']);
            } else {
                alert_admin(['none']);
            }
            break;
        case text_starts_with($data, 'grp_topics_'):
            check_allow('channels');
            $chat_id = str_replace('grp_topics_', '', $data);
            $row = group_get($chat_id);
            if ($row && $row['is_forum']) {
                $topics_state = group_topics_state($chat_id, true);
                edt_admin(['grp_topics', $row['title'], $topics_state], ['grp_topics_kb', $chat_id, $topics_state]);
                alert_admin(['none']);
            } else {
                alert_admin(['grp_not_forum'], true);
            }
            break;
        case text_starts_with($data, 'grp_topicrun_'):
        case text_starts_with($data, 'grp_topic_'):
            check_allow('channels');
            $topic_only = null;
            $topic_mode = 'fill';
            if (preg_match('/^grp_topicrun_(all|fill)_(-?\d+)$/', $data, $m)) {
                [$topic_mode, $chat_id] = [$m[1], $m[2]];
            } elseif (preg_match('/^grp_topic_(channel_[a-z_]+)_(-?\d+)$/', $data, $m) && isset(topic_channel_keys()[$m[1]])) {
                [$topic_only, $chat_id] = [$m[1], $m[2]];
            } else {
                alert_admin(['none']);
                break;
            }
            if (group_get($chat_id)) {
                edt_admin(['update_api_wait']);
                $result = group_create_topics($chat_id, $topic_mode, $topic_only);
                edt_admin(['grp_topics_result', $result], ['grp_topics_result_kb', $chat_id]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'grp_del_'):
            check_allow('channels');
            $chat_id = str_replace('grp_del_', '', $data);
            $row = group_get($chat_id);
            if ($row) {
                edt_admin(['grp_del_confirm', ['title' => $row['title'], 'roles' => group_roles($chat_id)]], ['grp_del_kb', $chat_id]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'grp_delok_'):
            check_allow('channels');
            $chat_id = str_replace('grp_delok_', '', $data);
            if (group_get($chat_id)) {
                group_remove($chat_id);
                $bot->bot('leaveChat', ['chat_id' => $chat_id]);
            }
            edt_admin(['grp_list', count(group_list())], ['grp_list_kb', group_list()]);
            alert_admin(['grp_deleted']);
            break;
        case 'ch_supname':
            check_allow('channels');
            update_option('support_show_name', get_option('support_show_name', 0) ? '0' : '1');
            edk_admin(['ch_detail_panel', 'channel_support', true]);
            alert_admin([get_option('support_show_name', 0) ? 'online_status' : 'offline_status']);
            break;
        case text_starts_with($data, 'report_'):
            if (!in_array($fid, admins)) {
                alert_admin(['not_access']);
                break;
            }
            $report_bounds = report_bounds(substr($data, 7));
            if ($report_bounds) {
                $report = report_data($report_bounds);
                edt_rich_admin(['report', $report, $report_bounds], ['report_kb', $report_bounds]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'activity_'):
            if (!in_array($fid, admins)) {
                alert_admin(['not_access']);
                break;
            }
            $activity_days = (int) substr($data, 9);
            $activity_days = in_array($activity_days, [7, 14, 30], true) ? $activity_days : 14;
            edt_rich_admin(['activity', activity_days($activity_days)], ['activity_kb', $activity_days]);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'ordl_'):
            check_allow('userinfo');
            if (preg_match('/^ordl_([a-z]+)_(\d+)$/', $data, $m) && ($m[1] === 's' || isset(orders_list_filters()[$m[1]]))) {
                $search_text = '';
                if ($m[1] === 's') {
                    $search_text = (string) ((json_decode((string) $admin['data'], true) ?: [])['q'] ?? '');
                } elseif ($admin['step'] == 'order_search') {
                    admin_step('none');
                }
                $orders_page = orders_list_page($m[1], (int) $m[2], $search_text);
                edt_rich_admin(['orders_list', $orders_page, $m[1], $search_text], ['orders_list_kb', $m[1], $orders_page['page'], $orders_page['pages'], $orders_page['ids']]);
            }
            alert_admin(['none']);
            break;
        case 'ordsearch':
            check_allow('userinfo');
            admin_data(['step' => 'order_search', 'data[JSON]' => ['q' => '']]);
            edt_admin(['order_search_prompt'], ['order_search_kb']);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'ordv_'):
            check_allow('userinfo');
            $order_row = $db->get('orders', '*', ['id' => (int) substr($data, 5)]);
            if ($order_row) {
                edt_rich_admin(['order_view', $order_row], ['order_view_kb', $order_row['user_id']]);
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'goto_'):
            switch (substr($data, 5)) {
                case 'apis':
                    check_allow('apis');
                    admin_step('apis');
                    sm_admin(['apis_1'], ['api_panel']);
                    break;
                case 'add_api':
                    check_allow('apis');
                    admin_step('add_api');
                    sm_admin(['add_api_1'], ['back_panel']);
                    break;
                case 'products':
                    check_allow('products');
                    admin_step('products');
                    sm_admin(['products_1'], ['products_panel']);
                    break;
                case 'add_product':
                    check_allow('products');
                    admin_step('add_product');
                    sm_admin(['add_product_1'], ['type_add_product']);
                    break;
                case 'payments':
                    check_allow('payments');
                    admin_step('payments');
                    sm_admin(['payments_1'], ['payment_key']);
                    break;
                case 'add_payment':
                    check_allow('payments');
                    admin_step('add_payment');
                    sm_admin(['add_payment_1'], ['back_panel']);
                    break;
            }
            $bot->edit_keyboard($cid, $message_id, ['inline_keyboard' => []]);
            alert_admin(['none']);
            break;
        case 'invoiceround_toggle':
            check_allow('settings');
            $round_on = (int) get_option('invoice_round_on', 1);
            if (!$round_on && num_calc(get_option('invoice_round', 0)) <= 0) {
                alert_admin(['invoice_round_no_step']);
                break;
            }
            update_option('invoice_round_on', (string) ($round_on ? 0 : 1));
            invoice_round_panel((int) $message_id);
            alert_admin([$round_on ? 'offline_status' : 'online_status']);
            break;
        case 'invoiceround_examples':
            check_allow('settings');
            invoice_round_panel((int) $message_id);
            alert_admin(['none']);
            break;
        case 'invoiceround_edit':
            check_allow('settings');
            $prompt = sm_admin(['chround_1', nformat(get_option('invoice_round', 0), 0)], ['invoice_round_cancel_kb']);
            admin_data(['step' => 'chround_input', 'data[JSON]' => ['msgid' => (int) $message_id, 'prompt' => (int) ($prompt['result']['message_id'] ?? 0)]]);
            alert_admin(['none']);
            break;
        case 'invoiceround_cancel':
            check_allow('settings');
            $bot->delete_msg($fid, $message_id);
            admin_data(['step' => 'settings', 'data' => 'none']);
            alert_admin(['none']);
            break;
        case 'my_settings':
            $notifications = admin_allowed_notifications($access, $fid);
            edt_admin(['self_settings', (bool) $notifications], ['self_settings', $notifications]);
            alert_admin(['none']);
            break;
        case 'cron_status':
        case 'cron_status_summary':
            edt_rich_admin([
                'cron_status',
                (int) ($settings['last_cron_send'] ?? 0),
                (int) ($settings['last_cron_orders'] ?? 0),
                (int) get_option('cron_auto_last', 0),
            ], ['cron_status_kb', $data === 'cron_status']);
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminopen_section_'):
            check_allow('status');
            $str = str_replace('adminopen_section_', '', $data);
            if (isset($section_status[$str])) {
                $result = $section_status[$str];
                if ($str == 'free') {
                    edt_rich_admin(['free_status', $result], ['sub_off', $result, $str]);
                } else {
                    edk_admin(['sub_off', $result, $str]);
                }
            }
            alert_admin(['none']);
            break;
        case text_starts_with($data, 'adminsection_status_'):
            check_allow('status');
            $str = str_replace('adminsection_status_', '', $data);
            if ($str === 'main-api') {
                alert_admin(['offline_status']);
                break;
            }
            [$group, $name] = array_pad(explode('-', $str, 2), 2, '');
            $section_status = wallet_transaction(function () use ($db, $group, $name) {
                $stored = $db->query('SELECT option_value FROM <setting_options> WHERE option_key = :key FOR UPDATE', [
                    ':key' => 'section_status',
                ])->fetchColumn();
                $status = json_decode((string) $stored, true);
                if (!isset($status[$group])) {
                    return null;
                }
                if ($group === 'free') {
                    $status[$group] = referral_commission_switches($status[$group]);
                } elseif ($group === 'payment') {
                    $status[$group] += ['offline_verify' => 0];
                } elseif ($group === 'buy') {
                    $status[$group] += ['order_code' => 1];
                }
                if (!isset($status[$group][$name])) {
                    return null;
                }
                $status[$group][$name] = (int) empty($status[$group][$name]);
                $store = &option_store();
                $store['rows']['section_status'] = $stored;
                update_option('section_status', json_encode($status));
                return $status;
            });
            if ($section_status === null) {
                alert_admin(['none']);
                break;
            }
            alert_admin([$section_status[$group][$name] ? 'online_status' : 'offline_status']);
            $res = $section_status[$group];
            if ($group === 'main') {
                edk_admin(['status', $section_status['main'], $section_status]);
            } elseif ($group === 'free') {
                edt_rich_admin(['free_status', $res], ['sub_off', $res, $group]);
            } else {
                edk_admin(['sub_off', $res, $group]);
            }
            break;
        case 'adminupsection_status':
            check_allow('status');
            edt_admin(['status'], ['status', $section_status['main'], $section_status]);
            alert_admin(['update_status']);
            break;
        case text_starts_with($data, 'verifyreceipt-'):
            check_allow('verifyreceipt', 'sub');
            if (!preg_match('/^verifyreceipt-(ok|nok|edit)-(\d+)$/D', $data, $action)) {
                alert_admin(['none']);
                break;
            }
            [, $decision, $id] = $action;
            $invoice = $db->get('transactions', ['type', 'status'], ['id' => $id]);
            $clicked = ['chat' => $cid, 'message' => $message_id];
            if (!$invoice || $invoice['type'] !== 'payment_offline') {
                alert_admin(['checked_transaction']);
                break;
            }
            if ((int) $invoice['status'] !== 2) {
                alert_admin(['checked_transaction']);
                transaction_publish_admin_buttons($id, $clicked, false);
                break;
            }

            switch ($decision) {
                case 'ok':
                    $credit = settle_offline_payment($id, $fid);
                    alert_admin([$credit ? 'none' : 'checked_transaction']);
                    transaction_publish_admin_buttons($id, $clicked, $credit !== null);
                    if ($credit) {
                        notify_referral_commission($credit['commission']);
                        sm_to_user(['receipt_up', $credit['amount'], $credit['balance']], null, $credit['user']['user_id']);
                    }
                    break;
                case 'nok':
                    $rejected = reject_offline_payment($id, $fid);
                    alert_admin([$rejected ? 'none' : 'checked_transaction']);
                    transaction_publish_admin_buttons($id, $clicked, $rejected);
                    if ($rejected) {
                        admin_data(['step' => 'send_reason_receipt', 'data[JSON]' => ['id' => $id]]);
                        sm_admin(['send_reason_receipt'], ['back_panel_all']);
                    }
                    break;
                case 'edit':
                    admin_data(['step' => 'send_up_receipt', 'data[JSON]' => ['invoice' => $id] + $clicked]);
                    sm_admin(['send_up_receipt'], ['back_panel_all']);
                    alert_admin(['none']);
                    break;
            }
            break;
        default:
            break;
    }
}

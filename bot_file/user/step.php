<?php

function user_step()
{
    extract($GLOBALS);

    if (in_array($step, ['oknum', 'sendsms'], true) && get_user_setting((int) $fid, 'phone_verification') === 'exempt') {
        $referral = (string) $user['referral_id'];
        if (str_ends_with($referral, 'off')) {
            $referrer = substr($referral, 0, -3);
            $claimed = $db->update('users_information', ['step' => 'none', 'referral_id' => $referrer], ['user_id' => $fid, 'referral_id' => $referral]);
            if ($claimed->rowCount()) {
                processReferral($referrer, $fid);
            }
        }
        handleStart('start');
        return;
    }

    switch ($step) {
        case 'oknum':
            if ($text == $key['back']) {
                handleStart('back');
            } else {
                if (isset($message['contact'])) {
                    $contact = $message['contact'];
                    $contact_id = $contact['user_id'];
                    $contact_number = $contact['phone_number'];

                    $referral_id = str_replace('off', '', $user['referral_id']);

                    if ($contact_id == $fid) {

                        if (mb_strpos($contact_number, '98') === 0 || mb_strpos($contact_number, '+98') === 0) {
                            $contactuser = '0' . strrev(substr(strrev($contact_number), 0, 10));

                            if (!$db->has('users_information', ['number' => [$contactuser, $contactuser . 'off']])) {
                                if ($section_status['free']['sms']) {
                                    $last_sms = user_sms_state($fid);
                                    $lastmsg = $last_sms['last_sms'];
                                    $code = $last_sms['c'];
                                    $n = $lastmsg + $settings['delay_time_sms'];
                                    if ($n <= time()) {

                                        $sms = sendsms($settings['user_sms'], $settings['pas_sms'], $settings['ptid_ref'], $settings['from_number'], $contact_number);
                                        if ($sms['result'] == 'OK') {
                                            user_sms_set($fid, md5($sms['code']));
                                            user_set_data(['step' => 'sendsms', 'number' => $contactuser . 'off']);

                                            sm_user(['referral_authentication_sms', $fid, $contactuser], ['back']);
                                        } else {

                                            sm_channel('channel_errors', ['sms_error', json_encode($sms['error'])]);
                                            sm_user(['again_referral_authentication']);
                                        }
                                    } else {
                                        user_set_step('sendsms');
                                        sm_user(['delay_time_sms', $n], ['back']);
                                    }
                                } else {

                                    user_set_data(['number' => $contactuser]);
                                    processReferral($referral_id, $fid);
                                    if ($section_status['payment']['authentication']) {
                                        sm_channel('channel_kyc', ['ok_number_2', $contactuser, $fid, $first_name, $referral_id]);
                                    }
                                    handleStart('start');
                                }
                            } else {
                                sm_user(['number_is_db'], ['request_contact']);
                            }
                        } else {
                            sm_user(['not_iran_contact'], ['request_contact']);
                        }
                    } else {
                        sm_user(['only_key_use_contact'], ['request_contact']);
                    }
                } else {
                    sm_user(['only_key_use_contact'], ['request_contact']);
                }
            }
            return;
            break;
        case 'sendsms':
            if (!str_ends_with((string) $user['number'], 'off')) {
                user_set_step('oknum');
                sm_user(['referral_authentication'], ['request_contact']);
                return;
            }
            $text = convertnumber($text);
            if (is_numeric($text)) {
                $text = md5($text);
                $last_sms = user_sms_state($fid);
                $code = $last_sms['c'];
                if (hash_equals((string) $code, (string) $text)) {
                    $contactuser = str_replace('off', '', $user['number']);
                    $referral_id = str_replace('off', '', $user['referral_id']);
                    $changed = $db->update('users_information', ['step' => 'none', 'referral_id' => $referral_id, 'number' => $contactuser], [
                        'user_id' => $fid,
                        'step' => 'sendsms',
                        'number' => $user['number'],
                    ]);
                    if (!$changed->rowCount()) {
                        return;
                    }
                    if ($section_status['payment']['authentication']) {
                        sm_channel('channel_kyc', ['ok_number_2', $contactuser, $fid, $first_name, $referral_id]);
                    }

                    processReferral($referral_id, $fid);
                    handleStart('start');
                } else {
                    sm_user(['wrong_code_referral_authentication']);
                }
            } else {
                sm_user(['int_code_referral_authentication']);
            }
            break;
    }
    switch ($text) {
        case '/start':
        case $key['back']:
            handleStart('back');
            return;
            break;
    }
    if ($tch['status'] == 'joined') {
        switch ($step) {
            case 'support_limit':
                if (in_array($text, $key['faq'])) {
                    faq_show();
                } else {
                    sm_user(['use_bot_keyboards'], ['support_limit']);
                }
                break;
            case 'poshtibani1':
                if (in_array($text, $key['faq'])) {
                    faq_show();
                } elseif (in_array($text, $key['rules'])) {
                    rules_show();
                } elseif (in_array($text, $key['support_panel'])) {
                    user_set_data(['step' => 'poshtibani2', 'data' => $text]);
                    sm_user(['support'], ['back']);
                } else {
                    sm_user(['use_bot_keyboards'], ['support_panel']);
                }
                break;

            case 'poshtibani2':
                if (in_array($text, flattenArray($key))) {
                    break;
                }
                if (empty($section_status['main']['support'])) {
                    sm_user(['off_support'], ['back']);
                    break;
                }

                $ticketLimit = (float) $settings['ticket'];
                if ($ticketLimit <= 0) {
                    sm_user(['pending_support'], ['back']);
                    break;
                }

                // Reserve a slot and consume the current compose step before sending to Telegram.
                $reserved = $db->update('users_information', [
                    'step' => 'none',
                    'data' => null,
                    'ticket' => \Medoo\Medoo::raw('CASE WHEN <ticket> < 0 THEN 1 ELSE <ticket> + 1 END'),
                ], [
                    'user_id' => $fid,
                    'step' => 'poshtibani2',
                    'data' => $user['data'],
                    'ticket[<]' => $ticketLimit,
                ]);

                if (!$reserved) {
                    sm_user(['error_processing'], ['back']);
                    break;
                }
                if (!$reserved->rowCount()) {
                    if ($db->has('users_information', ['user_id' => $fid, 'step' => 'poshtibani2', 'ticket[>=]' => $ticketLimit])) {
                        sm_user(['pending_support'], ['back']);
                    }
                    break;
                }

                $sent = isset($text)
                    ? (bool) sm_channel('channel_support', ['admin_support', $fid, $first_name, $user['data'], $text], ['admin_support', $fid])
                    : handlePoshtibani2($update);
                if ($sent) {
                    sm_user(['ok_support'], ['home']);
                    break;
                }

                support_release_ticket($fid);
                $db->update('users_information', ['step' => 'poshtibani2', 'data' => $user['data']], [
                    'user_id' => $fid,
                    'step' => 'none',
                    'data' => null,
                ]);
                sm_user([isset($text) ? 'error_processing' : 'send_msg'], ['back']);
                break;
            case 'status_menu':
                switch ($text) {
                    case in_array($text, $key['last_order']):
                        $page = $settings['last_order_page'];
                        $result = $db->select('orders', '*', ['user_id' => $fid, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [0, $page]]);
                        if ($result) {
                            $c = $db->count('orders', ['user_id' => $fid]);
                            $tx = orderlist($result);
                            sm_rich_user(['last_order', $tx], ['last_order', $c,  $page, -1, $page]);
                        } else {
                            sm_user(['not_order']);
                        }
                        break;
                    case in_array($text, $key['last_payment']):
                        $page = $settings['last_transactions_page'];
                        $result = $db->select('transactions', '*', ['user_id' => $fid, 'ORDER' => ['id' => 'DESC'], 'LIMIT' => [0, $page], 'type' => 'payment']);
                        if ($result) {
                            $c = $db->count('transactions', ['user_id' => $fid, 'type' => 'payment']);
                            $tx = transactionslist($result);
                            sm_rich_user(['last_payment', $tx], ['last_payment', $c,  $page, -1, $page]);
                        } else {
                            sm_user(['not_payment']);
                        }
                        break;
                    case in_array($text, $key['status_order']):
                        user_set_step('status_order');
                        sm_user(['order_code'], ['back_to_before']);
                        break;
                }
                break;
            case 'status_order':
                if ($text == $key['back_to_before']) {
                    user_set_step('status_menu');
                    sm_user(['status'], ['status']);
                } else {
                    $code = order_reference_number((string) $text);
                    $info_order = $code !== null ? $db->get('orders', '*', ['id' => $code, 'user_id' => $fid]) : null;
                    if ($info_order) {
                        user_set_step('status_menu');
                        sm_user(['info_order_status', $info_order], ['status']);
                    } else {
                        sm_user(['wrong_code']);
                    }
                }
                break;
            case 'payment_selection':
                switch ($text) {
                    case $key['payment_offline']:
                        if ($section_status['main']['payment']  && $section_status['payment']['offline_payment']) {
                            if (require_payment_card_verification($user, !empty($section_status['payment']['offline_verify']))) {
                                break;
                            }
                            if (user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                                user_set_step('contact');
                                sm_user(['payment_authentication'], ['request_contact']);
                            } else {
                                user_set_step('payment_offline_1');
                                sm_user(['payment_offline', $settings['min_deposit'], $settings['max_deposit']], ['back']);
                            }
                        } else {
                            sm_user(['off_payment'], ['payment', $section_status]);
                        }
                        break;
                    case $key['payment_online']:
                        if ($section_status['main']['payment']) {
                            if ($user['payment_card'] == 'wait') {
                                sm_user(['wait_verify_card']);
                            } else {
                                if (user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                                    user_set_step('contact');
                                    sm_user(['payment_authentication'], ['request_contact']);
                                } else {
                                    if ($db->has('payment_gateways', ['status' => 1, 'type' => 'IRT'])) {
                                        user_set_step('up_balance');
                                        sm_user(['payment_amount', $settings['min_deposit'], $settings['max_deposit']], ['back']);
                                    }
                                }
                            }
                        } else {
                            sm_user(['off_payment']);
                        }
                        break;
                    case $key['move_balance']:
                        if ($section_status['payment']['move_balance']) {
                            if ($settings['min_move_balance'] <= $user['balance']) {
                                user_set_step('move_1');
                                sm_user(['move_balance', $settings['min_move_balance'], $user['balance']], ['back']);
                            } else {
                                sm_user(['min_move_balance', $settings['min_move_balance']]);
                            }
                        } else {
                            sm_user(['off_move_balance', $settings['min_move_balance']]);
                        }
                        break;
                    case $key['charge_code']:
                        if ($section_status['payment']['gift_charge']) {
                            user_set_step('charge_1');
                            sm_user(['charge_code_input'], ['back']);
                        } else {
                            sm_user(['off_charge_code']);
                        }
                        break;
                    case $key['crypto_payment']:
                        if ($section_status['main']['payment']) {
                            if ($section_status['payment']['crypto_payment']) {
                                if ($db->has('payment_gateways', ['status' => 1, 'type' => 'crypto'])) {
                                    user_set_step('crypto_payment_1');
                                    $min_crypto = $settings['min_crypto_deposit'] ?? $settings['min_deposit'];
                                    $max_crypto = $settings['max_crypto_deposit'] ?? $settings['max_deposit'];
                                    sm_user(['crypto_payment_amount', $min_crypto, $max_crypto], ['back']);
                                } else {
                                    sm_user(['off_crypto_payment'], ['payment', $section_status]);
                                }
                            } else {
                                sm_user(['off_crypto_payment'], ['payment', $section_status]);
                            }
                        } else {
                            sm_user(['off_payment']);
                        }
                        break;
                    case $key['starz_payment']:
                        if ($section_status['main']['payment']) {
                            if ($section_status['payment']['starz_payment']) {
                                if ((float) get_option('starz_rate', 0) > 0) {
                                    user_set_step('starz_payment_1');
                                    $min_starz = get_option('min_starz_deposit', 1);
                                    $max_starz = get_option('max_starz_deposit', 2500);
                                    sm_user(['starz_payment_amount', $min_starz, $max_starz, (float) get_option('starz_rate', 0)], ['back']);
                                } else {
                                    sm_user(['off_starz_payment'], ['payment', $section_status]);
                                }
                            } else {
                                sm_user(['off_starz_payment'], ['payment', $section_status]);
                            }
                        } else {
                            sm_user(['off_payment']);
                        }
                        break;
                }
                break;
            case 'payment_offline_1':
                if (user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                    user_set_step('contact');
                    sm_user(['payment_authentication'], ['request_contact']);
                    break;
                }
                $text = parse_amount($text);
                if ($text !== null && $text >= $settings['min_deposit'] && $text <= $settings['max_deposit']) {
                    if (require_payment_card_verification($user, !empty($section_status['payment']['offline_verify']), $text)) {
                        break;
                    }
                    sm_user(['card_be_card', $settings['p2p']], ['send_receipt', $text]);
                } else {
                    sm_user(['amount_deposit_wrong', $settings['min_deposit'], $settings['max_deposit']], ['back']);
                }
                break;
            case 'payment_offline_2':
                $quote = json_decode((string) $user['data'], true);
                $amount = parse_amount(is_array($quote) ? ($quote['amount'] ?? '') : $user['data']);
                if ($amount !== null && $amount >= $settings['min_deposit'] && $amount <= $settings['max_deposit']) {
                    if (require_payment_card_verification($user, !empty($section_status['payment']['offline_verify']), $amount)) {
                        break;
                    }
                    if (isset($message['photo'])) {
                        $file_id = '';
                        $photo = $message['photo'];
                        $file_id = end($photo)['file_id'];
                        $caption = isset($message['caption']) ? $message['caption'] : '';
                        if ($file_id != '') {

                            $db->insert('transactions', ['status' => 2, 'user_id' => $fid, 'type' => 'payment_offline', 'amount' => $amount, 'data[JSON]' => ['bank_amount' => $quote['bank_amount'] ?? null], 'date' => time(), 'tracking_code' => 0, 'getway' => 'offline']);
                            $code  = $db->id();
                            if (is_numeric($code)) {
                                user_set_data(['step' => 'none', 'data' => 'none']);
                                $receipt = $media->atext('offline_payment', [$fid, $first_name, $caption, $amount, $code, $quote['bank_amount'] ?? null]);
                                $keyboard = $media->akeys('verify_receipt', $code);
                                $sent = send_channel_notice('channel_payment_offline', fn($target) => $bot->sp($target, $file_id, $receipt, $keyboard));
                                transaction_save_admin_messages($code, $sent);
                                sm_user(['ok_offline_payment', $code], ['home']);
                            } else {
                                sm_user(['error_offline_payment'], ['home']);
                            }
                        } else {
                            sm_user(['send_receipt_photo', $amount, $quote['bank_amount'] ?? null], ['back']);
                        }
                    } else {
                        sm_user(['send_receipt_photo', $amount, $quote['bank_amount'] ?? null], ['back']);
                    }
                } else {
                    sm_user(['error_processing'], ['home']);
                }
                break;
            case 'crypto_payment_1':
                $text = parse_amount($text);
                if ($text !== null) {
                    $min_crypto = $settings['min_crypto_deposit'] ?? $settings['min_deposit'];
                    $max_crypto = $settings['max_crypto_deposit'] ?? $settings['max_deposit'];
                    if ($text >= $min_crypto && $text <= $max_crypto) {
                        $result = $db->has('payment_gateways', ['status' => 1, 'type' => 'crypto']);
                        if ($result) {
                            $ttl = (int) get_option('payment_link_ttl', 3600);
                            $min_remaining = (int) get_option('payment_link_min_remaining', 600);
                            $recent_threshold = time() - $ttl;

                            $reuse = false;
                            if ($db->has('transactions', [
                                'amount' => $text,
                                'status' => 2,
                                'tracking_code' => 0,
                                'type' => 'payment',
                                'user_id' => $fid,
                                'date[>=]' => $recent_threshold
                            ])) {
                                $getTr = $db->get('transactions', ['id', 'data', 'date'], [
                                    'amount' => $text,
                                    'status' => 2,
                                    'tracking_code' => 0,
                                    'type' => 'payment',
                                    'user_id' => $fid,
                                    'date[>=]' => $recent_threshold
                                ]);
                                $code = $getTr['id'];
                                if ($code) {
                                    $remaining = ($getTr['date'] + $ttl) - time();
                                    if ($remaining >= $min_remaining) {
                                        $reuse = true;
                                    }
                                }
                            }

                            if ($reuse) {
                                $result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => 'crypto']);

                                $decode = json_decode($getTr['data'], true);
                                $decode['payment_type'] = 'crypto';
                                $db->update('transactions', ['data[JSON]' => $decode], ['id' => $code, 'status' => 2]);

                                sm_user(['payment_text', $user, $code, $text], ['payment_gateways', $result, $text, $domin, $code]);
                                user_set_step();

                                sm_user(['back_pay', $settings['text_payment_crypto']], ['home']);
                            } else {
                                $code = add_tranaction('payment', $fid, $text, ['payment_type' => 'crypto']);

                                if ($code) {
                                    $result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => 'crypto']);

                                    sm_user(['payment_text', $user, $code, $text], ['payment_gateways', $result, $text, $domin, $code]);
                                    user_set_step();

                                    sm_user(['back_pay', $settings['text_payment_crypto']], ['home']);
                                } else {
                                    user_set_step();
                                    sm_user(['payment_mistake'], ['home']);
                                }
                            }
                        } else {
                            user_set_step();
                            sm_channel('channel_errors', ['off_all_payments']);
                            sm_user(['payment_mistake'], ['home']);
                        }
                    } else {
                        $min_crypto = $settings['min_crypto_deposit'] ?? $settings['min_deposit'];
                        $max_crypto = $settings['max_crypto_deposit'] ?? $settings['max_deposit'];
                        sm_user(['amount_deposit_wrong', $min_crypto, $max_crypto], ['back']);
                    }
                } else {
                    sm_user(['payment_int']);
                }
                break;
            case 'starz_payment_1':
                $text = parse_amount($text, false);
                $min_starz = get_option('min_starz_deposit', 1);
                $max_starz = get_option('max_starz_deposit', 2500);

                if ($text !== null && $text >= $min_starz && $text <= $max_starz) {
                    $amount = (int)$text;
                    $stars_rate = (float) get_option('starz_rate', 0);
                    if ($stars_rate <= 0) {
                        sm_user(['off_starz_payment'], ['payment', $section_status]);
                        break;
                    }
                    $credit_amount = num_calc($amount * num_calc($stars_rate));

                    $da = [
                        'chat_id' => $fid,
                        'title' => $key['starz_payment'],
                        'description' => $media->text('desc_starz', $credit_amount),
                        'payload' => $fid,
                        'provider_token' => '',
                        'currency' => 'XTR',
                        'prices' => json_encode([
                            ['label' => media_text('payment.stars_label'), 'amount' => $amount]
                        ]),
                    ];

                    $re = $bot->bot('sendInvoice', $da);
                    if ($re['ok']) {
                        user_set_step();
                        sm_user(['starz_payment_help'], ['home']);
                    }
                } else {
                    sm_user(['starz_amount_wrong', $min_starz, $max_starz], ['back']);
                }
                break;
            case 'charge_1':
                $result = $db->get('gift_code', '*', ['status' => 1, 'code' => $text, 'type' => 'fix']);
                if ($result) {
                    $amount = wallet_redeem_charge_code($fid, $result);
                    if ($amount !== null) {
                        sm_user(['ok_charge_code', $amount], ['home']);
                    } else {
                        sm_user(['already_charge_code']);
                    }
                } else {
                    sm_user(['wrong_charge_code']);
                }
                break;
            case 'move_1':
                $text = convertnumber($text);
                if (is_numeric($text) && $text != $fid) {
                    $result = $db->get('users_information', '*', ['user_id' => $text]);
                    if ($result) {
                        user_set_data(['step' => 'move_2', 'data[JSON]' => ['id' => $result['user_id'], 'amount' => 0]]);
                        sm_user(['move_balance_1']);
                    } else {
                        sm_user(['move_balance_not_found']);
                    }
                } else {
                    sm_user(['move_balance_int']);
                }
                break;
            case 'move_2':
                $text = parse_amount($text);
                if ($text !== null) {
                    if ($user['balance'] >= $text && $settings['min_move_balance'] <= $text) {
                        $decode = json_decode($user['data'], true);
                        user_set_data(['step' => 'move_3', 'data[JSON]' => ['id' => $decode['id'], 'amount' => $text]]);

                        $name = $bot->getChatMember($decode['id'])['user']['first_name'];

                        sm_user(['move_balance_2', $name, $decode['id'], $text], ['ok_move_balance']);
                    } else {
                        sm_user(['move_balance_not_enough', $settings['min_move_balance'], $user['balance']]);
                    }
                } else {

                    sm_user(['move_balance_int_2']);
                }
                break;
            case 'move_3':
                if ($text == $key['ok_move_balance']) {
                    $decode = json_decode($user['data'], true);
                    $fid2 = $decode['id'];
                    $amount = num_db($decode['amount']);
                    $transfer = wallet_transfer($user, (int) $fid2, $amount);
                    if ($transfer['state'] === 'sent') {
                        sm_user(['receive_balance', $amount, $fid], null, $fid2);
                        sm_channel('channel_transaction', ['ok_move_balance', $amount, $fid, $fid2]);
                        sm_user(['ok_move_balance'], ['home']);
                    } elseif ($transfer['state'] === 'balance') {
                        sm_user(['move_balance_not_enough', $settings['min_move_balance'], $transfer['balance']], ['home']);
                    }
                }
                break;
            case 'free_menu':
                if ($section_status['main']['free']) {
                    switch ($text) {
                        case $key['balance']:
                            $commission_enabled = (bool) referral_commission_sources($section_status);
                            if ($section_status['free']['gift_referral'] || $commission_enabled) {
                                if ($section_status['free']['gift_referral'] && $commission_enabled) {
                                    $tx = ['info_referral', 1, $first_name, $last_name, $user_name, $user, $idbot];
                                } elseif ($section_status['free']['gift_referral']) {
                                    $tx = ['info_referral', 2, $first_name, $last_name, $user_name, $user, $idbot];
                                } else {
                                    $tx = ['info_referral', 3, $first_name, $last_name, $user_name, $user, $idbot];
                                }
                                sm_user($tx);
                            } else {
                                sm_user(['off_referral']);
                            }
                            break;
                        case $key['change_gift_balance']:
                            if ($section_status['free']['change_gift_balance']) {
                                if ($user['gift'] >= $settings['min_move_gift']) {
                                    user_set_step('change_gift_balance_1');
                                    sm_user(['amount_gift_balance', $settings['min_move_gift'], $user['gift']], ['back']);
                                } else {
                                    sm_user(['min_gift_balance', $settings['min_move_gift']]);
                                }
                            } else {
                                sm_user(['off_referral']);
                            }
                            break;
                        case $key['withdraw_balance']:
                            if ($section_status['free']['withdraw_balance']) {
                                if ($user['gift'] >= $settings['min_payment_gift']) {
                                    user_set_step('withdraw_balance_1');
                                    sm_user(['amount_withdraw_balance', $settings['min_payment_gift'], $user['gift']], ['back']);
                                } else {
                                    sm_user(['min_withdraw_balance', $settings['min_payment_gift']]);
                                }
                            } else {
                                sm_user(['off_referral']);
                            }
                            break;
                    }
                } else {
                    sm_user(['off_referral']);
                }
                break;
            case 'withdraw_balance_1':
                $text = parse_amount($text);
                if ($text !== null and $text >= $settings['min_payment_gift'] and $text <= $user['gift']) {
                    user_set_data(['step' => 'withdraw_balance_2', 'data' => $text]);
                    sm_user(['info_withdraw_balance']);
                } else {
                    sm_user(['amount_withdraw_balance_wrong', $settings['min_payment_gift'], $user['gift']]);
                }
                break;
            case 'withdraw_balance_2':
                $req = $user['data'];

                $old_gift = num_db($user['gift']);
                $req = num_db($req);
                $new_gift = num_db($old_gift - $req);

                $deduct = $db->update('users_information', ['step' => 'none', 'data' => 'none', 'gift[-]' => $req], [
                    'user_id' => $fid,
                    'gift[>=]' => $req,
                ]);

                if ($deduct && $deduct->rowCount() > 0) {
                    $db->insert('transactions', ['status' => 2, 'user_id' => $fid, 'type' => 'gift_payout', 'amount' => $req, 'data[JSON]' => ['info' => $text, 'old' => $old_gift, 'new' => $new_gift], 'date' => time(), 'tracking_code' => 0, 'getway' => 'gift']);
                    $code  = $db->id();
                    if (is_numeric($code)) {
                        $sent = sm_channel('channel_gift_transaction', ['ok_gift_out', $code, $fid, $first_name, $req, $text], ['gifts_payouts', $code]);
                        transaction_save_admin_messages($code, $sent);
                        sm_user(['ok_withdraw_balance', $code], ['home']);
                    } else {
                        $db->update('users_information', ['gift[+]' => $req], ['user_id' => $fid]);
                        sm_user(['error_withdraw_balance', $code], ['home']);
                    }
                } else {
                    user_set_data(['step' => 'none', 'data' => 'none']);
                    sm_user(['amount_withdraw_balance_wrong', $settings['min_payment_gift'], $user['gift']]);
                }
                break;
            case 'change_gift_balance_1':
                $text = parse_amount($text);
                if ($text === null) {
                    sm_user(['gift_balance_int']);
                    exit;
                }

                if ($text >= $settings['min_move_gift'] && $text <= $user['gift']) {
                    try {
                        $old_balance = num_db($user['balance']);
                        $new_balance = num_calc($old_balance + $text);

                        $moved = $db->update('users_information', ['step' => 'none', 'data' => 'none', 'gift[-]' => $text, 'balance[+]' => $text], [
                            'user_id' => $fid,
                            'gift[>=]' => $text,
                        ]);

                        if ($moved && $moved->rowCount() > 0) {
                            insertTransaction('gift_move', $fid, $old_balance, $new_balance, $text, 'gift');
                            sm_user(['ok_gift_balance', $text], ['home']);
                        } else {
                            sm_user(['amount_gift_balance_wrong', $settings['min_move_gift'], $user['gift']]);
                        }
                    } catch (Exception $e) {
                        sm_user(['error_processing']);
                    }
                } else {
                    sm_user(['amount_gift_balance_wrong', $settings['min_move_gift'], $user['gift']]);
                }
                break;
            case 'buy1':
                $userdata = json_decode($user['data'], 1);

                if ($text == $key['back_to_before']) {

                    array_pop($userdata['category']);
                    $userdata['now'] -= 1;
                    if ($userdata['now'] < 0) {
                        handleStart('back');
                        return;
                    } elseif ($userdata['now'] == '0') {
                        $last_category['id'] = $idc = null;
                        $userdata['category'][0] ??= ['offset' => 0, 'id' => 0];
                        $offset = $userdata['category']['0']['offset'];
                    } else {
                        $last_category = end($userdata['category']);
                        $idc = $last_category['id'];
                        $offset = $last_category['offset'];
                    }

                    $result = get_category(['offset' => $offset], $idc);

                    if ($result) {

                        $c = $db->count('categories', ['status' => 1, 'category_id' => $last_category['id']]);
                        user_set_data(['step' => 'buy1', 'data[JSON]' => $userdata]);
                        sm_user(['shop1'], ['shop_keyboard', $result, $c, $idc, $offset]);
                    } else {

                        sm_user(['shop_justkey']);
                    }
                } else {
                    if ($text == $key['next_page'] || $text == $key['prev_page']) {

                        $last_category = end($userdata['category']);
                        $offset = $last_category['offset'];
                        if ($userdata['now'] == '0') {
                            $idc = null;
                            $last_category['name'] = '';
                            $displaySettings = json_decode($settings['display_category'], true);
                        } else {
                            $idc = $last_category['id'];
                            $last_category['name'] = '';
                            $displaySettings = json_decode($settings['display_sub_category'], true);
                        }

                        if ($text == $key['next_page']) {
                            $str = $offset + $displaySettings['page'];
                        } else {
                            $str = $offset - $displaySettings['page'];
                        }
                        $last_category['offset'] = $str;

                        $result = get_category(['offset' => $str], $idc);
                        if ($result) {
                            $c = $db->count('categories', ['status' => 1, 'category_id' => $idc]);

                            $userdata['category'][count($userdata['category']) - 1] = $last_category;

                            user_set_data(['step' => 'buy1', 'data[JSON]' => $userdata]);

                            sm_user(['shop1'], ['shop_keyboard', $result, $c, $idc, $str]);
                        } else {
                            sm_user(['not_category']);
                        }
                    } else {
                        if ($userdata['now'] == '0') {
                            $idc = null;
                        } else {
                            $last_category = end($userdata['category']);
                            $idc = $last_category['id'];
                        }

                        $result_categorys = catalog_by_name('categories', $text, ['status' => 1, 'category_id' => $idc]);
                        if ($result_categorys) {

                            $result = get_category(['offset' => 0], $result_categorys['id']);

                            if ($result) {
                                $userdata['now'] += 1;
                                $userdata['category'][] = ["offset" => 0, "id" => $result_categorys['id'], 'name' => $result_categorys['name']];
                                $c = $db->count('categories', ['status' => 1, 'category_id' => $result_categorys['id']]);

                                user_set_data(['step' => 'buy1', 'data[JSON]' => $userdata]);

                                sm_user(['shop2', category_path($result_categorys['id'])], ['shop_keyboard', $result, $c, 'under', -1]);
                            } else {
                                $result = get_products(['offset' => 0], $result_categorys['id']);
                                if ($result) {

                                    $c = get_products_count($result_categorys['id']);

                                    $userdata['now'] += 1;
                                    $userdata['category'][] = ["offset" => 0, "id" => $result_categorys['id'], 'name' => $result_categorys['name']];
                                    $userdata['product_offset'] = 0;

                                    user_set_data(['step' => 'buy2', 'data[JSON]' => $userdata]);

                                    sm_user(['shop3', category_path($result_categorys['id'])], ['shop_keyboard', $result, $c, 'product', -1]);
                                } else {
                                    sm_user(['not_category']);
                                }
                            }
                        } else {
                            sm_user(['shop_justkey']);
                        }
                    }
                }
                break;
            case 'buy2':
                $userdata = json_decode($user['data'], 1);

                if ($text == $key['back_to_before']) {

                    array_pop($userdata['category']);
                    $userdata['now'] -= 1;
                    if ($userdata['now'] == '0') {
                        $idc = null;
                        $userdata['category'][0] ??= ['offset' => 0, 'id' => 0];
                        $offset = $userdata['category'][0]['offset'];
                        $last_category['name'] = '';
                    } else {
                        $last_category = end($userdata['category']);
                        $idc = $last_category['id'];
                        $offset = $last_category['offset'];
                        $last_category['name'] = '';
                    }
                    $result = get_category(['offset' => $offset], $idc);
                    if ($result) {

                        $c = $db->count('categories', ['status' => 1, 'category_id' => $idc]);

                        user_set_data(['step' => 'buy1', 'data[JSON]' => $userdata]);

                        sm_user(['shop2', category_path($last_category['id'] ?? null)], ['shop_keyboard', $result, $c, $idc, $offset]);
                    } else {

                        sm_user(['shop_justkey']);
                    }
                } else {
                    if ($text == $key['next_page'] || $text == $key['prev_page']) {

                        $last_category = end($userdata['category']);
                        $offset = $last_category['offset'];
                        $displaySettings = json_decode($settings['display_products'], true);

                        if ($text == $key['next_page']) {
                            $str = $offset + $displaySettings['page'];
                        } else {
                            $str = $offset - $displaySettings['page'];
                        }

                        $last_category['offset'] = $str;

                        $result = get_products(['offset' => $str], $last_category['id']);
                        if ($result) {

                            $c = get_products_count($last_category['id']);

                            $userdata['category'][count($userdata['category']) - 1] = $last_category;

                            user_set_data(['step' => 'buy2', 'data[JSON]' => $userdata]);

                            sm_user(['shop3', category_path($last_category['id'] ?? null)], ['shop_keyboard', $result, $c, 'product', $str]);
                        } else {
                            sm_user(['not_category']);
                        }
                    } else {

                        $last_category = end($userdata['category']);

                        $result_product = catalog_by_name('products', $text, ['status' => 1, 'category_id' => $last_category['id']]);


                        if ($result_product) {
                            if ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1])) {
                                user_set_step();
                                sm_user(['off_product'], ['home']);
                                break;
                            }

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
                    }
                }
                break;
            case 'buy3':
                $userdata = json_decode($user['data'], 1);
                if ($text == $key['back_to_before']) {
                    if (isset($userdata['category'])) {
                        $last_category = end($userdata['category']);

                        $result = get_products(['offset' => $last_category['offset']], $last_category['id']);
                        if ($result) {

                            $c = get_products_count($last_category['id']);

                            user_set_data(['step' => 'buy2', 'data[JSON]' => $userdata]);

                            sm_user(['shop3', category_path($last_category['id'] ?? null)], ['shop_keyboard', $result, $c, 'product', -1]);
                        } else {
                            sm_user(['not_category']);
                        }
                    } else {
                        $result = get_category(['offset' => 0], null);
                        if ($result) {
                            $c = $db->count('categories', ['status' => 1, 'category_id' => null]);
                            $userdata['now'] = 0;
                            $userdata['category'][] = ["offset" => 0, "id" => 0];

                            user_set_data(['step' => 'buy1', 'data[JSON]' => $userdata]);

                            sm_user(['shop1'], ['shop_keyboard', $result, $c, null, -1]);
                        } else {
                            sm_user(['not_category']);
                        }
                    }
                } else {
                    $result_product = $db->get('products', '*', ['id' => $userdata['product']['product']]);

                    if (!$result_product || ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1]))) {
                        user_set_step();
                        sm_user(['off_product'], ['home']);
                    } elseif ($result_product['type'] == 'custom_comments') {
                        $comments = array_filter(array_map('trim', explode("\n", $text)));

                        if (empty($comments)) {
                            sm_user(['comment_request'], ['back_to_before']);
                            return;
                        }

                        if (count($comments) < $result_product['min']) {
                            sm_user(['comment_min_error', $result_product['min']], ['back_to_before']);
                            return;
                        }

                        if (count($comments) > $result_product['max']) {
                            sm_user(['comment_max_error', $result_product['max']], ['back_to_before']);
                            return;
                        }

                        $userdata['comments'] = $comments;
                        $userdata['count'] = count($comments);

                        $quote = order_price_quote($result_product, $user);
                        if ($quote === null) {
                            user_set_step();
                            sm_user(['off_product'], ['home']);
                            break;
                        }
                        ['price_once' => $price_once, 'pricing' => $userdata['pricing']] = $quote;

                        $userdata['product']['price_once'] = $price_once;
                        $userdata['price'] = order_total(count($comments), $price_once);

                        $link_text = product_link_pattern($result_product)['text'];
                        user_set_data(['step' => 'buy5', 'data[JSON]' => $userdata, 'type' => $result_product['type']]);
                        sm_user(['shop4_comments_simple', count($comments), $price_once, $userdata['price'], $link_text], ['back_to_before']);
                    } else {
                        $single = $result_product['min'] == 1 && $result_product['max'] == 1;
                        $count = $single ? 1 : parse_amount($text, false);
                        if ($count === null || $count < $result_product['min'] || $count > $result_product['max']) {
                            sm_user(['shop_range', $result_product['min'], $result_product['max']]);
                            break;
                        }

                        $link_text = product_link_pattern($result_product)['text'];
                        $userdata['price'] = order_total($count, $userdata['product']['price_once']);
                        $userdata['count'] = $count;
                        user_set_data(['step' => 'buy5', 'data[JSON]' => $userdata]);
                        sm_user(['link_text', $link_text]);
                    }
                }
                break;
            case 'buy5':
                $userdata = json_decode($user['data'], 1);
                if ($text == $key['back_to_before']) {

                    $name_e = $userdata['product']['product'];

                    $last_category = end($userdata['category']);

                    $result_product = $db->get('products', '*', ['status' => 1, 'id' => $name_e]);


                    if ($result_product) {
                        if ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1])) {
                            user_set_step();
                            sm_user(['off_product'], ['home']);
                            break;
                        }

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
                            sm_user(['comment_request'], ['back_to_before']);
                        } elseif ($result_product['min'] == 1 && $result_product['max'] == 1) {
                            if (isset($userdata['category'])) {
                                $last_category = end($userdata['category']);
                                $result = get_products(['offset' => $last_category['offset']], $last_category['id']);
                                if ($result) {
                                    $c = get_products_count($last_category['id']);
                                    user_set_data(['step' => 'buy2', 'data[JSON]' => $userdata]);
                                    sm_user(['shop3', category_path($last_category['id'] ?? null)], ['shop_keyboard', $result, $c, 'product', -1]);
                                } else {
                                    sm_user(['not_category']);
                                }
                            }
                        } else {
                            user_set_data(['step' => 'buy3', 'data[JSON]' => $userdata, 'type' => $result_product['type']]);
                            sm_user(['shop4', $result_product, $price, $price_once, $how_much], ['back_to_before']);
                        }
                    } else {
                        sm_user(['shop_justkey']);
                    }
                } else {
                    $result_product = $db->get('products', '*', ['id' => $userdata['product']['product']]);
                    if (!$result_product || ($result_product['api'] != 'noapi' && !$db->has('apis', ['name' => $result_product['api'], 'status' => 1]))) {
                        user_set_step();
                        sm_user(['off_product'], ['home']);
                        break;
                    }

                    $link_pattern = product_link_pattern($result_product);
                    $pattern = $link_pattern['pattern'];
                    if ($pattern && @preg_match($pattern, (string) $text, $matches)) {
                        user_set_data(['step' => 'sefaresh', 'link' => $matches[0]]);

                        order_preview($userdata, $result_product, $matches[0]);
                    } else {
                        sm_user(['link_pattern_mismatch', $link_pattern['text']]);
                    }
                }
                break;
            case 'order_discount':
                $userdata = json_decode($user['data'], 1);
                $result_product = $db->get('products', '*', ['id' => $userdata['product']['product'] ?? 0, 'status' => 1]);
                if (!$result_product) {
                    user_set_step();
                    sm_user(['off_product'], ['home']);
                    break;
                }
                if ($text == $key['back_to_before'] || !order_code_enabled()) {
                    user_set_step('sefaresh');
                    if ($text != $key['back_to_before']) {
                        sm_user(['order_code_disabled']);
                    }
                    order_preview($userdata, $result_product, $user['link']);
                    break;
                }
                $check = order_code_check($text, $fid, $userdata['price'], $result_product);
                if (!is_array($check)) {
                    sm_user([$check], ['back_to_before']);
                    break;
                }
                $userdata['order_code'] = $check['gift']['code'];
                user_set_data(['step' => 'sefaresh', 'data[JSON]' => $userdata]);
                order_preview($userdata, $result_product, $user['link']);
                break;
            case 'sefaresh':
                $userdata = json_decode($user['data'], 1);
                if ($text == $key['back_to_before']) {
                    user_set_step('buy5');
                    $result_product = $db->get('products', '*', ['id' => $userdata['product']['product'] ?? 0]);
                    if (!$result_product) {
                        user_set_step();
                        sm_user(['off_product'], ['home']);
                        break;
                    }
                    $link_text = product_link_pattern($result_product)['text'];
                    sm_user(['link_text', $link_text], ['back_to_before']);
                } elseif ($text == $key['cancel_order']) {
                    user_set_data(['step' => 'none', 'data' => 'none']);
                    sm_user(['cancel_order'], ['home']);
                } elseif ($text == $key['order_discount'] && order_code_enabled()) {
                    user_set_step('order_discount');
                    sm_user(['order_code_input'], ['back_to_before']);
                } elseif ($text == $key['order_discount_remove'] || $text == $key['order_discount']) {
                    unset($userdata['order_code']);
                    user_set_data(['data[JSON]' => $userdata]);
                    $result_product = $db->get('products', '*', ['id' => $userdata['product']['product'] ?? 0, 'status' => 1]);
                    if ($result_product) {
                        if (!order_code_enabled()) {
                            sm_user(['order_code_disabled']);
                        }
                        order_preview($userdata, $result_product, $user['link']);
                    }
                } elseif ($text == $key['ok_order']) {
                    if (empty($section_status['main']['buy'])) {
                        sm_user(['off_buy']);
                        break;
                    }

                    $product = $db->get('products', '*', ['id' => $userdata['product']['product'], 'status' => 1]);
                    if (!$product) {
                        user_set_step();
                        sm_user(['off_product'], ['home']);
                        break;
                    }

                    try {
                        $placed = place_checkout_order($user, $userdata, $product, (string) $first_name);
                    } catch (Throwable $error) {
                        error_log(media_text('diagnostics.order_checkout_failed', ['error' => $error->getMessage()]));
                        sm_user(['error_order']);
                        break;
                    }
                    switch ($placed['state']) {
                        case 'unavailable':
                            user_set_step();
                            sm_user(['off_product'], ['home']);
                            break;
                        case 'discount':
                            sm_user([$placed['reason']]);
                            order_preview($placed['draft'], $product, $user['link']);
                            break;
                        case 'balance':
                            sm_user(['low_balance', $placed['amount']], ['ok_order_wallet', $placed['discount'] ? 'remove' : 'add']);
                            break;
                        case 'created':
                            order_send_initial_receipts($placed, $product);
                            sm_user(['text_order', $settings['text_order']], ['home']);
                            break;
                    }
                }
                break;
            case 'contact':
                if (!user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                    user_set_step('payment_selection');
                    sm_user(['payment_selection'], ['payment', $section_status]);
                    break;
                }
                if (isset($message['contact'])) {
                    $contact = $message['contact'];
                    $contact_id = $contact['user_id'];
                    $contact_number = $contact['phone_number'];

                    if ($contact_id == $fid) {
                        if (strpos($contact_number, '98') !== false || strpos($contact_number, '+98') !== false) {
                            $contactuser = '0' . strrev(substr(strrev($contact_number), 0, 10));
                            if ($section_status['payment']['sms']) {
                                $decode = user_sms_state($fid);
                                $lastmsg = $decode['last_sms'];
                                $code = $decode['c'];
                                $n = $lastmsg + $settings['delay_time_sms'];
                                if ($n <= time()) {

                                    $sms = sendsms($settings['user_sms'], $settings['pas_sms'], $settings['ptid_payment'], $settings['from_number'], $contact_number);

                                    if ($sms['result'] == 'OK') {
                                        user_sms_set($fid, md5($sms['code']));
                                        user_set_data(['step' => 'send_sms', 'number' => $contactuser . 'off']);
                                        sm_user(['payment_authentication_send_sms'], ['back']);
                                    } else {
                                        sm_channel('channel_errors', ['sms_error', json_encode($sms['error'])]);
                                        sm_user(['payment_authentication_send_sms_again']);
                                    }
                                } else {
                                    user_set_step('send_sms');
                                    sm_user(['delay_time_sms', $n], ['back']);
                                }
                            } else {
                                if ($section_status['payment']['authentication']) {
                                    sm_channel('channel_kyc', ['ok_number', $contactuser, $fid, $first_name]);
                                }
                                if (text_contains($user['referral_id'], 'off') && $user['referral_id']) {
                                    $str = str_replace('off', '', $user['referral_id']);
                                    user_set_data(['step' => 'payment_selection', 'number' => $contactuser, 'referral_id' => $str]);
                                } else {
                                    user_set_data(['step' => 'payment_selection', 'number' => $contactuser]);
                                }

                                sm_user(['payment_selection'], ['payment', $section_status]);
                            }
                        } else {
                            sm_user(['payment_authentication_not_iran']);
                        }
                    } else {
                        sm_user(['payment_authentication_wrong_number']);
                    }
                } else {
                    sm_user(['payment_authentication_just_key']);
                }
                break;
            case 'send_sms':
                if (!user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                    user_set_step('payment_selection');
                    sm_user(['payment_selection'], ['payment', $section_status]);
                    break;
                }
                if (!str_ends_with((string) $user['number'], 'off')) {
                    user_set_step('contact');
                    sm_user(['payment_authentication'], ['request_contact']);
                    break;
                }
                $text = convertnumber($text);
                if (is_numeric($text)) {
                    $decode = user_sms_state($fid);
                    $code = $decode['c'];
                    if (hash_equals((string) $code, md5($text))) {
                        $contactuser = str_replace('off', '', $user['number']);

                        $changes = ['step' => 'payment_selection', 'number' => $contactuser];
                        if (str_ends_with((string) $user['referral_id'], 'off')) {
                            $changes['referral_id'] = substr($user['referral_id'], 0, -3);
                        }
                        $changed = $db->update('users_information', $changes, [
                            'user_id' => $fid,
                            'step' => 'send_sms',
                            'number' => $user['number'],
                        ]);
                        if (!$changed->rowCount()) {
                            break;
                        }

                        if ($section_status['payment']['authentication']) {
                            sm_channel('channel_kyc', ['ok_number', $contactuser, $fid, $first_name]);
                        }

                        sm_user(['payment_selection'], ['payment', $section_status]);
                    } else {
                        sm_user(['payment_authentication_wrong_code']);
                    }
                } else {
                    sm_user(['payment_authentication_int']);
                }
                break;
            case 'up_balance':
                if (user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
                    user_set_step('contact');
                    sm_user(['payment_authentication'], ['request_contact']);
                    break;
                }
                $text = parse_amount($text, false);
                if ($text !== null) {
                    if ($text >= $settings['min_deposit'] && $text <= $settings['max_deposit']) {
                        $has_card = normalize_payment_card($user['payment_card']) !== null;
                        $limit_check = check_daily_payment_limit($fid, $text, $user['payment_card']);

                        if (!$limit_check['allowed']) {
                            $remaining_formatted = nformat($limit_check['remaining']);
                            $daily_total_formatted = nformat($limit_check['daily_total']);
                            $limit_formatted = nformat($limit_check['limit']);

                            if ($section_status['payment']['verify_card'] && !$has_card) {
                                sm_user(['daily_limit_exceeded', $limit_formatted, $daily_total_formatted, $remaining_formatted, 1], ['daily_limit_with_verify']);
                                user_set_step('daily_limit_exceeded');
                            } else {
                                sm_user(['daily_limit_exceeded', $limit_formatted, $daily_total_formatted, $remaining_formatted, 0], ['home']);
                                user_set_step('none');
                            }
                            break;
                        }

                        if (!require_payment_card_verification($user, !empty($section_status['payment']['verify_card']), $text)) {
                            $result = $db->has('payment_gateways', ['status' => 1, 'type' => 'IRT']);
                            if ($result) {
                                $ttl = (int) get_option('payment_link_ttl', 3600);
                                $min_remaining = (int) get_option('payment_link_min_remaining', 600);
                                $recent_threshold = time() - $ttl;

                                $reuse = false;
                                if ($db->has('transactions', [
                                    'amount' => $text,
                                    'status' => 2,
                                    'tracking_code' => 0,
                                    'type' => 'payment',
                                    'user_id' => $fid,
                                    'date[>=]' => $recent_threshold
                                ])) {
                                    $getTr = $db->get('transactions', ['id', 'data', 'date'], [
                                        'amount' => $text,
                                        'status' => 2,
                                        'tracking_code' => 0,
                                        'type' => 'payment',
                                        'user_id' => $fid,
                                        'date[>=]' => $recent_threshold
                                    ]);
                                    $code = $getTr['id'];
                                    if ($code) {
                                        $remaining = ($getTr['date'] + $ttl) - time();
                                        if ($remaining >= $min_remaining) {
                                            $reuse = true;
                                        }
                                    }
                                }

                                if ($reuse) {
                                    $result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => 'IRT']);

                                    $decode = json_decode($getTr['data'], true);
                                    $decode['payment_type'] = 'IRT';
                                    $db->update('transactions', ['data[JSON]' => $decode], ['id' => $code, 'status' => 2]);

                                    sm_user(['payment_text', $user, $code, $text], ['payment_gateways', $result, $text, $dominIR, $code]);
                                    user_set_step();

                                    $cards = user_payment_cards($user);
                                    if ($cards) {
                                        sm_user(['just_card', $cards]);
                                    }

                                    sm_user(['back_pay', $settings['text_payment']], ['home']);
                                } else {
                                    $code = add_tranaction('payment', $fid, $text, ['payment_type' => 'IRT']);

                                    if ($code) {
                                        $result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => 'IRT']);

                                        sm_user(['payment_text', $user, $code, $text], ['payment_gateways', $result, $text, $dominIR, $code]);
                                        user_set_step();

                                        $cards = user_payment_cards($user);
                                        if ($cards) {
                                            sm_user(['just_card', $cards]);
                                        }

                                        sm_user(['back_pay', $settings['text_payment']], ['home']);
                                    } else {
                                        user_set_step();
                                        sm_user(['payment_mistake'], ['home']);
                                    }
                                }
                            } else {
                                user_set_step();
                                sm_channel('channel_errors', ['off_all_payments']);
                                sm_user(['payment_mistake'], ['home']);
                            }
                        }
                    } else {
                        sm_user(['payment_int']);
                    }
                } else {
                    sm_user(['payment_int']);
                }
                break;

            case 'gift_code':
                if ($db->has('gift_code', ['code' => $text, 'count[>=]' => 1, 'status' => 1, 'type' => 'percent'])) {
                    $code = $user['data'];
                    $result = $db->has('payment_gateways', ['status' => 1]);
                    if ($result) {
                        $getTr = $db->get('transactions', '*', ['id' => $code, 'user_id' => $fid, 'type' => 'payment', 'status' => 2]);
                        if (!$getTr) {
                            sm_user(['payment_pending']);
                            user_set_step();
                            break;
                        }

                        $decode = json_decode($getTr['data'], true);

                        $resultcode = $db->get('gift_code', '*', ['code' => $text, 'type' => 'percent']);
                        $decodecode = json_decode($resultcode['amount'], true);

                        $decode['discount'] = $text;
                        $saved = $db->update('transactions', ['data[JSON]' => $decode], ['id' => $getTr['id'], 'status' => 2]);
                        if (!$saved || !$db->has('transactions', ['id' => $getTr['id'], 'status' => 2])) {
                            sm_user(['payment_pending']);
                            user_set_step();
                            break;
                        }

                        $code = $getTr['id'];

                        $paymentType = $decode['payment_type'] ?? 'IRT';
                        if ($paymentType == 'IRT') {
                            $dm = $dominIR;
                        } else {
                            $dm = $domin;
                        }
                        $result = $db->select('payment_gateways', '*', ['status' => 1, 'type' => $paymentType]);

                        $bot->delete_msg($fid, $message_id);
                        edt_user(['payment_text', $user, $code, $getTr['amount'], $text, $decodecode['amount'], $decodecode['max']], ['payment_gateways', $result, $getTr['amount'], $dm, $code], $fid, $user['link']);
                        user_set_step();
                    }
                } else {
                    sm_user(['wrong_gift_code']);
                }
                break;
            case 'verify_card':
                if (normalize_payment_card($user['payment_card']) !== null) {
                    user_set_step();
                    sm_user(['card_already_verified'], ['home']);
                    break;
                }
                if ($user['payment_card'] === 'wait') {
                    user_set_step();
                    sm_user(['wait_verify_card'], ['home']);
                    break;
                }
                $kycMediaPref = $settings['kyc_media'] ?? 'photo';
                $hasPhoto = isset($update['message']['photo']);
                $hasVideo = isset($update['message']['video']);
                if ($kycMediaPref === 'photo' && !$hasPhoto) {
                    sm_user(['vetify_just_photo']);
                    break;
                }
                if ($kycMediaPref === 'video' && !$hasVideo) {
                    sm_user(['verify_just_video']);
                    break;
                }
                if (!$hasPhoto && !$hasVideo) {
                    sm_user(['vetify_just_photo']);
                    break;
                }
                $claim = $db->update('users_information', ['step' => 'none', 'payment_card' => 'wait'], [
                    'user_id' => $fid,
                    'step' => 'verify_card',
                    'payment_card' => $user['payment_card'],
                ]);
                if (!$claim->rowCount()) {
                    break;
                }
                $review_chat = $settings['channel_kyc'] ?: admins[0];
                $caption = $media->atext('payment_verify_caption', [$fid, $first_name, $update['message']['caption'] ?? '']);
                $review_keys = $media->akeys('verify_keys', $fid);
                if ($hasPhoto) {
                    $photo = $update['message']['photo'];
                    $sent = $bot->sp($review_chat, end($photo)['file_id'], $caption, $review_keys);
                } else {
                    $sent = $bot->bot('sendvideo', [
                        'chat_id' => $review_chat,
                        'video' => $update['message']['video']['file_id'],
                        'caption' => $caption,
                        'parse_mode' => 'Html',
                        'reply_markup' => json_encode($review_keys),
                    ]);
                }
                if (!empty($sent['ok'])) {
                    sm_user(['send_verify_ok'], ['home']);
                } else {
                    $db->update('users_information', ['step' => 'verify_card', 'payment_card' => '0'], [
                        'user_id' => $fid,
                        'step' => 'none',
                        'payment_card' => 'wait',
                    ]);
                    sm_user(['verify_send_failed'], ['back']);
                }
                break;
            case 'daily_limit_exceeded':
                if ($text == $key['identity_verification']) {
                    if ($section_status['payment']['verify_card']) {
                        user_set_step('verify_card');
                        sm_user(['verify_msg', $settings['text_kyc']], ['back']);
                    } else {
                        sm_user(['verify_disabled']);
                        user_set_step();
                    }
                } elseif ($text == $key['back']) {
                    handleStart('back');
                } else {
                    sm_user(['daily_limit_exceeded_help']);
                }
                break;

            default:
                break;
        }
    } else {
        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'join_date' => time()]);
            StartGift($fid);
        } else {
            user_set_step();
        }
        sm_user(['lock_channel', $tch['channels']], ['lock_channel', $tch['channels'], '']);
    }
}

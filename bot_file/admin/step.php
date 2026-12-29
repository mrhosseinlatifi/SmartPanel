<?php
function admin_steps()
{
    extract($GLOBALS);
    switch ($text) {
        case $key['panel_admin']:
        case $key_admin['back_admin']:
        case '/panel':
        case '/start':
        case $key['back']:
            admin_data(['step' => 'none', 'data' => 'none']);
            user_set_step('admin');
            sm_admin(['start_panel'], ['home', $access]);
            exit;
            break;
    }

    if (in_array($astep, ['userinfo', 'userinfo_2', 'userinfo_cards', 'userinfo_3', 'userinfo_4'], true)) {
        check_allow('userinfo');
    }
    if (in_array($astep, ['userinfo_2', 'userinfo_cards', 'userinfo_3', 'userinfo_4'], true)) {
        $admin_data = json_decode($admin['data'] ?? '', true);
        $id = filter_var($admin_data['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $profile_user = $id !== false ? get_user($id) : null;
        if (!$profile_user) {
            admin_data(['step' => 'userinfo', 'data' => 'none']);
            sm_admin(['userinfo_4'], ['back_panel_all']);
            return;
        }

        // Telegram can still deliver a button from the profile keyboard while a sub-menu is open.
        if (in_array($text, [
            $key_admin['userinfo'], $key_admin['userinfo_pm'], $key_admin['userinfo_dis'],
            $key_admin['userinfo_up'], $key_admin['userinfo_down'], $key_admin['userinfo_card'],
            $key_admin['userinfo_phone'], $key_admin['userinfo_ref'], $key_admin['userinfo_ban'], $key_admin['userinfo_unban'],
        ], true)) {
            $astep = 'userinfo_2';
            $admin_data = ['user_id' => $id];
        } elseif (in_array($text, [$key_admin['userinfo_card_add'], $key_admin['userinfo_card_remove']], true)
            && in_array($admin_data['type'] ?? '', ['set_card', 'remove_card'], true)) {
            $astep = 'userinfo_cards';
        }
    }

    switch ($astep) {
        case 'sendall_audience':
        case 'sendall_target':
        case 'sendall':
            check_allow('sendall');
            if ($text === $key_admin['sendall_audience_stats']) {
                $draft = $astep === 'sendall_audience' ? json_decode($admin['data'], true) : [];
                show_broadcast_audience_stats($draft['audience'] ?? []);
                break;
            }
            if ($astep === 'sendall_audience') {
                if (!in_array($text, [$key_admin['back_admin_before'], $key_admin['sendall_sendall'], $key_admin['sendall_forall'], $key_admin['sendall_target'], $key_admin['sendall_status'], $key_admin['sendall_edit']], true)) {
                    break;
                }
                $draft = json_decode($admin['data'], true);
                $bot->delete_msg($fid, $draft['msgid']);
                admin_data(['step' => 'sendall', 'data' => 'none']);
            }
            switch ($text) {
                case $key_admin['sendall_target']:
                    admin_step('sendall_target');
                    sm_admin(['sendall_target'], ['send_target_panel']);
                    break;
                case $key_admin['sendall_target_message']:
                case $key_admin['sendall_target_forward']:
                    if ($astep !== 'sendall_target') {
                        break;
                    }
                case $key_admin['sendall_sendall']:
                case $key_admin['sendall_forall']:
                    if ($db->has('jobs', ['step[!]' => 'none'])) {
                        sm_admin(['sendall_6'], ['send_panel']);
                        break;
                    }
                    $draft = [
                        'mode' => in_array($text, [$key_admin['sendall_sendall'], $key_admin['sendall_target_message']], true) ? 'sendall_2' : 'sendall_3',
                        'audience' => [],
                    ];
                    if (in_array($text, [$key_admin['sendall_sendall'], $key_admin['sendall_forall']], true)) {
                        admin_data(['step' => $draft['mode'], 'data[JSON]' => ['audience' => []]]);
                        prompt_broadcast_content($draft);
                        break;
                    }
                    $res = show_broadcast_audience($draft);
                    if (!empty($res['result']['message_id'])) {
                        $draft['msgid'] = $res['result']['message_id'];
                        admin_data(['step' => 'sendall_audience', 'data[JSON]' => $draft]);
                    }
                    break;
                case $key_admin['sendall_edit']:
                    admin_step('sendall_4');
                    sm_admin(['sendall_4', $settings['sall'], $settings['fall']], ['sendall_edit']);
                    break;
                case $key_admin['sendall_status']:
                    render_sendall_status();
                    break;
                default:
                    show_broadcast_panel();
                    break;
            }
            break;
        case 'sendall_2':
            check_allow('sendall');
            $draft = json_decode($admin['data'], true) ?: [];
            $audience = $draft['audience'] ?? [];
            if ($text == $key_admin['back_admin_before']) {
                show_broadcast_panel();
            } else {
                $sendstep = $db->has('jobs', ['step[!]' => "none"]);
                if (!$sendstep) {
                    if (isset($text)) {
                        $content = broadcast_content($message, 'text');
                        $result = queue_broadcast('sendall', ['send' => 'sm', 'content' => $content], $audience);
                        sm_admin([$result], ['send_panel']);
                    } else {
                        $types = ['video', 'photo', 'audio', 'voice', 'document'];
                        $file_id = null;
                        $content = [];

                        $true = false;

                        foreach ($types as $type) {
                            if (isset($update['message'][$type])) {
                                $file = $update['message'][$type];
                                $content = broadcast_content($update['message'], 'caption');
                                $file_id = ($type == 'photo') ? end($file)['file_id'] : $file['file_id'];
                                $true = true;
                                break;
                            }
                        }

                        if ($true) {
                            if ($type === 'photo' && isset($update['message']['media_group_id'])) {
                                $media_group_id = $update['message']['media_group_id'];
                                $files = [['file_id' => $file_id, 'content' => $content]];
                                $caption = $update['message']['caption'] ?? '';
                                $res = sm_admin(['sendall_album_preview', count($files), $caption], ['sendall_album_kb']);
                                $album_msgid = $res['result']['message_id'] ?? null;
                                admin_data([
                                    'step' => 'sendall_album',
                                    'data[JSON]' => [
                                        'media_group_id' => $media_group_id,
                                        'files' => $files,
                                        'caption' => $caption,
                                        'msgid' => $album_msgid,
                                        'audience' => $audience,
                                    ]
                                ]);
                            } else {
                                $send = str_replace($types, ['sendvideo', 'sendphoto', 'sendaudio', 'sendvoice', 'senddocument'], $type);
                                $result = queue_broadcast('sendall', ['send' => $send, 'file_id' => $file_id, 'type_file' => $type, 'content' => $content], $audience);
                                sm_admin([$result], ['send_panel']);
                            }
                        } else {
                            sm_admin(['error_sendall']);
                        }
                    }
                } else {
                    admin_data(['step' => 'sendall', 'data' => 'none']);
                    sm_admin(['sendall_6'], ['send_panel']);
                }
            }
            break;
        case 'sendall_album':
            check_allow('sendall');
            $album_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before'] || $text == $key_admin['back_admin']) {
                show_broadcast_panel();
            } elseif (isset($update['message']['photo'])) {
                $file = $update['message']['photo'];
                $new_file_id = end($file)['file_id'];
                $new_caption = $update['message']['caption'] ?? '';
                $files = $album_data['files'] ?? [];
                $files[] = ['file_id' => $new_file_id, 'content' => broadcast_content($update['message'], 'caption')];
                $main_caption = $album_data['caption'] ?: $new_caption;
                $msgid = $album_data['msgid'] ?? null;
                admin_data([
                    'data[JSON]' => [
                        'media_group_id' => $album_data['media_group_id'] ?? '',
                        'files' => $files,
                        'caption' => $main_caption,
                        'msgid' => $msgid,
                        'audience' => $album_data['audience'] ?? [],
                    ]
                ]);
                if ($msgid) {
                    $count = count($files);
                    edt_admin(['sendall_album_preview', $count, $main_caption], ['sendall_album_kb'], $msgid);
                }
            }
            break;
        case 'sendall_3':
            check_allow('sendall');
            $draft = json_decode($admin['data'], true) ?: [];
            $audience = $draft['audience'] ?? [];
            if ($text == $key_admin['back_admin_before']) {
                show_broadcast_panel();
            } else {
                $sendstep = $db->has('jobs', ['step[!]' => "none"]);
                if (!$sendstep) {
                    if (isset($update['message']['media_group_id'])) {
                        $media_group_id = $update['message']['media_group_id'];
                        $message_ids = [$message_id];
                        $res = sm_admin(['sendall_fwd_album_preview', count($message_ids)], ['sendall_fwd_album_kb']);
                        $album_msgid = $res['result']['message_id'] ?? null;
                        admin_data([
                            'step' => 'sendall_fwd_album',
                            'data[JSON]' => [
                                'media_group_id' => $media_group_id,
                                'from_chat' => $fid,
                                'message_ids' => $message_ids,
                                'msgid' => $album_msgid,
                                'audience' => $audience,
                            ]
                        ]);
                    } else {
                        $result = queue_broadcast('fwd', ['msgid' => $message_id, 'from_chat' => $fid], $audience);
                        sm_admin([$result], ['send_panel']);
                    }
                } else {
                    admin_data(['step' => 'sendall', 'data' => 'none']);
                    sm_admin(['sendall_6'], ['send_panel']);
                }
            }
            break;
        case 'sendall_fwd_album':
            check_allow('sendall');
            $album_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before'] || $text == $key_admin['back_admin']) {
                show_broadcast_panel();
            } elseif (isset($update['message']['media_group_id'])) {
                $message_ids = $album_data['message_ids'] ?? [];
                $message_ids[] = $message_id;
                $msgid = $album_data['msgid'] ?? null;
                admin_data([
                    'data[JSON]' => [
                        'media_group_id' => $album_data['media_group_id'] ?? '',
                        'from_chat' => $album_data['from_chat'] ?? $fid,
                        'message_ids' => $message_ids,
                        'msgid' => $msgid,
                        'audience' => $album_data['audience'] ?? [],
                    ]
                ]);
                if ($msgid) {
                    edt_admin(['sendall_fwd_album_preview', count($message_ids)], ['sendall_fwd_album_kb'], $msgid);
                }
            }
            break;
        case 'sendall_4':
        case 'sendall_5':
            $batch_limits = ['sall' => 300, 'fall' => 100];
            if ($astep === 'sendall_4') {
                if ($text == $key_admin['back_admin_before']) {
                    check_allow('sendall');
                    admin_step('sendall');
                    $sendstep = $db->has('jobs', ['step[!]' => "none"]);
                    ($sendstep) ? sm_admin(['sendall_1', 1], ['send_panel']) : sm_admin(['sendall_1', 0], ['send_panel']);
                } elseif ($text == $key_admin['sendall_edit_sendall']) {
                    admin_data(['step' => 'sendall_5', 'data' => 'sall']);
                    sm_admin(['sendall_7', $settings['sall'], $batch_limits['sall']], ['back_panel']);
                } elseif ($text == $key_admin['sendall_edit_forall']) {
                    admin_data(['step' => 'sendall_5', 'data' => 'fall']);
                    sm_admin(['sendall_8', $settings['fall'], $batch_limits['fall']], ['back_panel']);
                }
                break;
            }
            if ($text == $key_admin['back_admin_before']) {
                admin_step('sendall_4');
                sm_admin(['sendall_4', $settings['sall'], $settings['fall']], ['sendall_edit']);
                break;
            }
            $text = convertnumber($text);
            $option = $admin['data'];
            $limit = $batch_limits[$option] ?? null;
            if ($limit === null || !is_numeric($text)) {
                break;
            }
            if ($text > $limit) {
                sm_admin(['sendall_batch_limit', $limit], ['back_panel']);
                break;
            }
            update_option($option, $text);
            admin_step('sendall_4');
            sm_admin(['sendall_9', $text], ['sendall_edit']);
            break;
        case 'userinfo':
            $lookup = trim(convertnumber((string) $text, true));
            if (preg_match('/^\+98(9[0-9]{9})$/D', $lookup, $match)) {
                $lookup = '0' . $match[1];
            }
            if (!preg_match('/^(?:[0-9]{1,19}|\+[1-9][0-9]{6,14})$/D', $lookup) || $lookup === '0') {
                sm_admin(['userinfo_search_invalid'], ['back_panel_all']);
                break;
            }
            $where = ['number' => [$lookup, $lookup . 'off']];
            if (ctype_digit($lookup) && $lookup[0] !== '0') {
                $where['user_id'] = $lookup;
            }
            $result = $db->get('users_information', '*', ['OR' => $where]);
            if (!$result) {
                sm_admin(['userinfo_4'], ['back_panel_all']);
                break;
            }
            $id = $result['user_id'];
            admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
            sm_rich_admin(['userinfo_2', $result, $bot->getChatMember($id)], ['userinfo_data', $id]);
            sm_admin(['userinfo_3'], ['userinfo_panel']);
            break;
        case 'userinfo_2':
            switch ($text) {
                case $key_admin['userinfo_pm']:
                    $admin_data['type'] = 'pm';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_5'], ['back_panel']);
                    break;
                case $key_admin['userinfo_dis']:
                    $admin_data['type'] = 'discount';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_6'], ['back_panel']);
                    break;
                case $key_admin['userinfo_up']:
                    $admin_data['type'] = 'up_coin';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_7'], ['back_panel']);
                    break;
                case $key_admin['userinfo_down']:
                    $admin_data['type'] = 'down_coin';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_8'], ['back_panel']);
                    break;
                case $key_admin['userinfo_card']:
                    show_user_card_panel((int) $id);
                    break;
                case $key_admin['userinfo_phone']:
                    $admin_data['type'] = 'set_number';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_10', get_user_setting((int) $id, 'phone_verification')], ['userinfo_phone']);
                    break;
                case $key_admin['userinfo_ref']:
                    $admin_data['type'] = 'set_ref';
                    admin_data(['step' => 'userinfo_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_11'], ['back_panel']);
                    break;
                case $key_admin['userinfo_ban']:
                case $key_admin['userinfo_unban']:
                    $block = $text === $key_admin['userinfo_ban'];
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    if (user_set_data(['block' => (int) $block], $id) === false) {
                        sm_admin(['userinfo_save_failed'], ['userinfo_panel']);
                        break;
                    }
                    sm_admin([$block ? 'userinfo_12' : 'userinfo_13'], ['userinfo_panel']);
                    if ((bool) $profile_user['block'] !== $block) {
                        sm_to_user([$block ? 'block' : 'unblock'], null, $id);
                    }
                    break;
                case $key_admin['back_admin_before']:
                    admin_data(['step' => 'userinfo', 'data' => 'none']);
                    sm_admin(['userinfo_1'], ['back_panel_all']);
                    break;
                case $key_admin['userinfo']:
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    sm_rich_admin(['userinfo_2', $profile_user, $bot->getChatMember($id)], ['userinfo_data', $id]);
                    sm_admin(['userinfo_3'], ['userinfo_panel']);
                    break;
                default:
                    sm_admin(['userinfo_choose_action'], ['userinfo_panel']);
                    break;
            }
            break;
        case 'userinfo_cards':
            if ($text === $key_admin['back_admin_before']) {
                admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                sm_admin(['userinfo_3'], ['userinfo_panel']);
            } elseif (in_array($text, [$key_admin['userinfo_card_add'], $key_admin['userinfo_card_remove']], true)) {
                $remove = $text === $key_admin['userinfo_card_remove'];
                if ($remove && !user_payment_cards($profile_user)) {
                    sm_admin(['userinfo_card_missing'], ['userinfo_cards']);
                    break;
                }
                admin_data(['step' => 'userinfo_3', 'data[JSON]' => ['user_id' => $id, 'type' => $remove ? 'remove_card' : 'set_card']]);
                sm_admin([$remove ? 'userinfo_card_remove' : 'userinfo_9'], ['back_panel']);
            } else {
                sm_admin(['userinfo_choose_action'], ['userinfo_cards']);
            }
            break;
        case 'userinfo_3':
            $type = $admin_data['type'] ?? '';
            if ($text == $key_admin['back_admin_before']) {
                if (in_array($type, ['set_card', 'remove_card'], true)) {
                    show_user_card_panel((int) $id);
                    return;
                }
                admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                sm_admin(['userinfo_3'], ['userinfo_panel']);
                return;
            }
            if ($text === $key_admin['ok_admin']) {
                sm_admin(['userinfo_action_expired'], [$type === 'set_number' ? 'userinfo_phone' : 'back_panel']);
                break;
            }
            switch ($type) {
                case 'pm':
                    if (is_string($text) && trim($text) !== '') {
                        $sent = !empty(sm_to_user(['support_pm2', $text], ['fast_support'], $id)['ok']);
                    } elseif (support_message_attachment($message ?? []) !== null) {
                        $sent = support_send_media($id, $message);
                    } else {
                        sm_admin(['userinfo_message_invalid'], ['back_panel']);
                        break;
                    }
                    if (!$sent) {
                        sm_admin(['userinfo_message_failed'], ['back_panel']);
                        break;
                    }
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    sm_admin(['userinfo_14'], ['userinfo_panel']);
                    break;
                case 'discount':
                    $discount = parse_amount($text, false);
                    if ($discount === null || $discount > 100) {
                        sm_admin(['userinfo_16'], ['back_panel']);
                        break;
                    }
                    if (user_set_data(['discount' => $discount], $id) === false) {
                        sm_admin(['userinfo_save_failed'], ['back_panel']);
                        break;
                    }
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    sm_admin(['userinfo_15', $discount], ['userinfo_panel']);
                    break;
                case 'up_coin':
                case 'down_coin':
                    $decrease = $type === 'down_coin';
                    $amount = parse_amount($decrease ? preg_replace('/^-/', '', trim((string) $text)) : $text);
                    if ($amount === null || $amount === '0') {
                        sm_admin(['userinfo_invalid_balance_amount'], ['back_panel']);
                        break;
                    }
                    $admin_data['q'] = $amount;
                    admin_data(['step' => 'userinfo_4', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_21', $amount, $decrease], ['ok_cancel_admin_panel']);
                    break;
                case 'set_card':
                case 'remove_card':
                    $card = normalize_payment_card($text ?? '');
                    if ($card === null) {
                        sm_admin(['userinfo_card_invalid'], ['back_panel']);
                        break;
                    }
                    $exists = in_array($card, user_payment_cards($profile_user), true);
                    if (($type === 'remove_card') !== $exists) {
                        sm_admin([$exists ? 'userinfo_card_duplicate' : 'userinfo_card_missing'], ['back_panel']);
                        break;
                    }
                    $admin_data['q'] = $card;
                    admin_data(['step' => 'userinfo_4', 'data[JSON]' => $admin_data]);
                    sm_admin(['userinfo_22', $card, $type === 'remove_card'], ['ok_cancel_admin_panel']);
                    break;
                case 'set_number':
                    $number = trim(convertnumber((string) $text, true));
                    if (preg_match('/^\+98(9[0-9]{9})$/D', $number, $match)) {
                        $number = '0' . $match[1];
                    }
                    if ($text === $key_admin['userinfo_phone_exempt']) {
                        try {
                            set_user_setting($id, 'phone_verification', 'exempt');
                        } catch (Exception $error) {
                            sm_admin(['userinfo_save_failed'], ['userinfo_phone']);
                            break;
                        }
                        sm_admin(['userinfo_phone_exempt'], ['userinfo_phone']);
                    } elseif ($text === $key_admin['userinfo_phone_require'] || $number === '0') {
                        try {
                            wallet_transaction(function () use ($db, $id) {
                                $db->update('users_information', ['number' => '0'], ['user_id' => $id]);
                                set_user_setting($id, 'phone_verification', 'required');
                                delete_user_settings($id, 'sms_code');
                                delete_user_settings($id, 'sms_last');
                            });
                        } catch (Exception $error) {
                            sm_admin(['userinfo_save_failed'], ['userinfo_phone']);
                            break;
                        }
                        sm_admin(['userinfo_phone_required'], ['userinfo_phone']);
                    } elseif (!preg_match('/^(?:09[0-9]{9}|\+[1-9][0-9]{6,14})$/D', $number)) {
                        sm_admin(['userinfo_phone_invalid'], ['userinfo_phone']);
                    } elseif ($db->has('users_information', ['number' => [$number, $number . 'off'], 'user_id[!]' => $id])) {
                        sm_admin(['userinfo_phone_duplicate'], ['userinfo_phone']);
                    } elseif (user_set_data(['number' => $number], $id) === false) {
                        sm_admin(['userinfo_save_failed'], ['userinfo_phone']);
                    } else {
                        admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                        sm_admin(['userinfo_20'], ['userinfo_panel']);
                    }
                    break;
                case 'set_ref':
                    $referrer = trim(convertnumber((string) $text, true));
                    if (!preg_match('/^(?:0|[1-9][0-9]{0,18})$/D', $referrer) || $referrer === (string) $id) {
                        sm_admin(['userinfo_ref_invalid'], ['back_panel']);
                        break;
                    }
                    if ($referrer !== '0' && !$db->has('users_information', ['user_id' => $referrer])) {
                        sm_admin(['userinfo_ref_missing'], ['back_panel']);
                        break;
                    }
                    if (user_set_data(['referral_id' => $referrer], $id) === false) {
                        sm_admin(['userinfo_save_failed'], ['back_panel']);
                        break;
                    }
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    sm_admin(['userinfo_20'], ['userinfo_panel']);
                    break;
                default:
                    admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                    sm_admin(['userinfo_action_expired'], ['userinfo_panel']);
                    break;
            }
            break;
        case 'userinfo_4':
            $type = $admin_data['type'] ?? '';
            if ($text == $key_admin['back_admin_before']) {
                if (in_array($type, ['set_card', 'remove_card'], true)) {
                    show_user_card_panel((int) $id);
                    return;
                }

                admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                sm_admin(['userinfo_3'], ['userinfo_panel']);

                return;
            }

            $card_action = in_array($type, ['set_card', 'remove_card'], true);
            $q = $admin_data['q'] ?? null;
            $value = $card_action ? normalize_payment_card($q) : parse_amount($q);
            if ($value === null || $value === '0' || !in_array($type, ['set_card', 'remove_card', 'up_coin', 'down_coin'], true)) {
                admin_data(['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $id]]);
                sm_admin(['userinfo_action_expired'], ['userinfo_panel']);
                break;
            }
            if ($text !== $key_admin['ok_admin']) {
                sm_admin(['userinfo_confirmation_required'], ['ok_cancel_admin_panel']);
                break;
            }
            if ($card_action) {
                $remove = $type === 'remove_card';
                try {
                    $changed = update_user_payment_card($id, $value, $remove);
                } catch (Exception $error) {
                    sm_admin(['userinfo_save_failed'], ['ok_cancel_admin_panel']);
                    break;
                }
                show_user_card_panel($id, $changed
                    ? ($remove ? 'userinfo_card_removed' : 'userinfo_card_added')
                    : ($remove ? 'userinfo_card_missing' : 'userinfo_card_duplicate'));
                if ($changed && !$remove) {
                    sm_to_user(['ok_verify', $value], null, $id);
                }
                break;
            }

            $decrease = $type === 'down_coin';
            try {
                $balance = confirm_admin_wallet_change((int) $fid, $id, $admin['data'], $value, $decrease);
            } catch (Exception $error) {
                sm_admin(['userinfo_save_failed'], ['ok_cancel_admin_panel']);
                break;
            }
            if ($balance === null) {
                sm_admin(['userinfo_action_expired']);
                break;
            }
            sm_admin([$decrease ? 'userinfo_23' : 'userinfo_24', $id, $value], ['userinfo_panel']);
            sm_to_user([$type, $value, $balance], null, $id);
            break;
        case 'settings':
            switch ($text) {
                case $key_admin['view_admins']:
                    $result = $db->select('admins', 'user_id');
                    $ids = [];
                    foreach ($result as $row) {
                        $name = $bot->getChatMember($row)['user']['first_name'];
                        $ids[$row] = $name;
                    }
                    $has_admin = in_array($fid, admins);
                    sm_admin(['list_admin', $ids, $has_admin], null);
                    break;
                case $key_admin['sms']:
                    admin_data(['step' => 'settings_edit', 'data' => 'sms_panel']);
                    sm_admin(['sms_panel_1'], ['sms_panel']);
                    break;
                case $key_admin['tikket']:
                    admin_data(['step' => 'settings_edit', 'data' => 'chtiket']);
                    sm_admin(['chtiket_1', $settings['ticket']], ['back_panel']);
                    break;
                case $key_admin['float_number']:
                    admin_data(['step' => 'settings_edit', 'data' => 'chnumber']);
                    sm_admin(['chnumber_1', $settings['number_float']], ['back_panel']);
                    break;
                case $key_admin['invoice_round']:
                    invoice_round_panel();
                    break;
                case $key_admin['edit_spam']:
                    admin_data(['step' => 'settings_edit', 'data' => 'chspam']);
                    sm_admin(['chspam_1'], ['spam_panel']);
                    break;
                case $key_admin['add_admin']:
                    if (in_array($fid, admins)) {
                        admin_data(['step' => 'settings_edit', 'data' => 'addadmin']);
                        sm_admin(['admin_1'], ['back_panel']);
                    }
                    break;
                case $key_admin['del_admin']:
                    if (in_array($fid, admins)) {
                        admin_data(['step' => 'settings_edit', 'data' => 'deladmin']);
                        sm_admin(['admin_1'], ['back_panel']);
                    }
                    break;
                case text_starts_with($text, '/ac_'):
                    $str = str_replace('/ac_', '', $text);
                    if ($str != $fid and $str != admins[0] and in_array($fid, admins)) {
                        $user_status = json_decode($db->get('admins', 'access', ['user_id' => $str]), 1);

                        sm_admin(['access_admin'], ['show_access_admin', $user_status, $str]);
                    } else {
                        sm_admin(['not_access']);
                    }
                    break;
                case $key_admin['DIFF_TIME']:
                    admin_data(['step' => 'settings_edit', 'data' => 'DIFF_TIME']);
                    sm_admin(['DIFF_TIME_1', $settings['DIFF_TIME']], ['back_panel']);
                    break;
                case $key_admin['settings']:
                    check_allow('settings');
                    admin_step('settings');
                    sm_admin(['settings_1'], ['settings', in_array($fid, admins)]);
                    break;
            }
            break;
        case 'settings_edit':
            if ($text == $key_admin['back_admin_before']) {
                check_allow('settings');
                admin_step('settings');
                sm_admin(['settings_1'], ['settings', in_array($fid, admins)]);
            } else {
                switch ($admin['data']) {
                    case 'sms_panel':
                        switch ($text) {
                            case $key_admin['sms_panel_1']:
                                $value_data = get_option('from_number');
                                admin_data(['step' => 'settings_edit_1', 'data' => 'from_number']);
                                sm_admin(['from_number', $value_data], ['back_panel']);
                                break;
                            case $key_admin['sms_panel_2']:
                                $value_data = get_option('pas_sms');
                                admin_data(['step' => 'settings_edit_1', 'data' => 'pas_sms']);
                                sm_admin(['pas_sms', $value_data], ['back_panel']);
                                break;
                            case $key_admin['sms_panel_3']:
                                $value_data = get_option('user_sms');
                                admin_data(['step' => 'settings_edit_1', 'data' => 'user_sms']);
                                sm_admin(['user_sms', $value_data], ['back_panel']);
                                break;
                            case $key_admin['sms_panel_4']:
                                $value_data = get_option('ptid_ref');
                                admin_data(['step' => 'settings_edit_1', 'data' => 'ptid_ref']);
                                sm_admin(['ptid_ref', $value_data], ['back_panel']);
                                break;
                            case $key_admin['sms_panel_5']:
                                $value_data = get_option('ptid_payment');
                                admin_data(['step' => 'settings_edit_1', 'data' => 'ptid_payment']);
                                sm_admin(['ptid_payment', $value_data], ['back_panel']);
                                break;
                            case $key_admin['sms_panel_6']:
                                $credit = sms_credit(get_option('user_sms'), get_option('pas_sms'));
                                if ($credit['result'] == 'OK') {
                                    sm_admin(['sms_credit', $credit['credit']], ['sms_panel']);
                                } else {
                                    sm_admin(['sms_credit_error', $credit['error']], ['sms_panel']);
                                }
                                break;
                        }
                        break;
                    case 'chspam':
                        switch ($text) {
                            case $key_admin['time_slow_spam']:
                                $value_data = get_option('s_spam');
                                admin_data(['step' => 'settings_edit_1', 'data' => 's_spam']);
                                sm_admin(['s_spam', $value_data], ['back_panel']);
                                break;
                            case $key_admin['time_spam']:
                                $value_data = get_option('s_block');
                                admin_data(['step' => 'settings_edit_1', 'data' => 's_block']);
                                sm_admin(['s_block', $value_data], ['back_panel']);
                                break;
                        }
                        break;
                    case 'chnumber':
                        $text = parse_amount($text, false);
                        if ($text !== null && $text <= 10) {
                            admin_step('settings');
                            update_option('number_float', $text);
                            sm_admin(['ok_settings_edit', $text], ['settings', in_array($fid, admins)]);
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                    case 'chround':
                        $text = parse_amount($text);
                        if ($text !== null) {
                            admin_step('settings');
                            update_option('invoice_round', $text);
                            update_option('invoice_round_on', $text > 0 ? '1' : '0');
                            sm_admin(['ok_settings_edit', nformat($text)], ['settings', in_array($fid, admins)]);
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                    case 'DIFF_TIME':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            admin_step('settings');
                            update_option('DIFF_TIME', $text);
                            sm_admin(['ok_settings_edit', $text], ['settings', in_array($fid, admins)]);
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                    case 'chtiket':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            admin_step('settings');
                            update_option('ticket', $text);
                            sm_admin(['ok_settings_edit', $text], ['settings', in_array($fid, admins)]);
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                    case 'addadmin':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            if (!$db->has('admins', ['user_id' => $text])) {
                                $user_status = [
                                    "main" => [
                                        "status" => 1,
                                        "sendall" => 0,
                                        "userinfo" => 0,
                                        "settings" => 0,
                                        "apis" => 0,
                                        "products" => 0,
                                        "payments" => 0,
                                        "channels" => 0,
                                        "referral" => 0,
                                        "text" => 0
                                    ],
                                    "sub" => [
                                        "ch_order" => 0,
                                        "support" => 0,
                                        "card" => 0,
                                        "payout" => 0,
                                        "verifyreceipt" => 0,
                                    ],
                                    "notifications" => array_fill_keys(array_keys(admin_self_defaults()), 0),
                                    "self" => admin_self_defaults()
                                ];

                                $db->insert('admins', [
                                    'user_id' => $text,
                                    'access[JSON]' => $user_status

                                ]);

                                admin_step('settings');
                                sm_admin(['add_admin', $text], ['settings', in_array($fid, admins)]);
                                sm_admin(['access_admin'], ['show_access_admin', $user_status, $text]);
                                sm_admin(['add_admin_ok'], null, $text);
                            } else {
                                sm_admin(['has_admin']);
                            }
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                    case 'deladmin':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            if ($db->has('admins', ['user_id' => $text])) {
                                $db->delete('admins', ['user_id' => $text]);
                                admin_step('settings');
                                sm_admin(['delete_admin', $text], ['settings', in_array($fid, admins)]);
                                sm_admin(['delete_admin_ok'], null, $text);
                            } else {
                                sm_admin(['hasn_admin']);
                            }
                        }
                        break;
                }
            }
            break;
        case 'settings_edit_1':
            if ($text == $key_admin['back_admin_before']) {
                switch ($admin['data']) {
                    case 'ptid_ref':
                    case 'ptid_payment':
                    case 'user_sms':
                    case 'pas_sms':
                    case 'from_number':
                        admin_data(['step' => 'settings_edit', 'data' => 'sms_panel']);
                        sm_admin(['sms_panel_1'], ['sms_panel']);
                        break;
                    case 's_spam':
                    case 's_block':

                        admin_data(['step' => 'settings_edit', 'data' => 'chspam']);
                        sm_admin(['chspam_1'], ['spam_panel']);

                        break;
                    default:
                        check_allow('settings');
                        admin_step('settings');
                        sm_admin(['settings_1'], ['settings', in_array($fid, admins)]);
                        break;
                }
            } else {
                switch ($admin['data']) {
                    case 'ptid_ref':
                    case 'ptid_payment':
                    case 'user_sms':
                    case 'pas_sms':
                    case 'from_number':
                        admin_step('settings');
                        update_option($admin['data'], $text);
                        sm_admin(['ok_settings_edit', $text], ['settings', in_array($fid, admins)]);
                        break;
                    case 's_spam':
                    case 's_block':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            admin_step('settings');
                            update_option($admin['data'], $text);
                            sm_admin(['ok_settings_edit', $text], ['settings', in_array($fid, admins)]);
                        }
                }
            }
            break;
        case 'apis':
            switch ($text) {
                case $key_admin['edit_api_setting']:
                    admin_step('edit_api_setting');
                    sm_admin(['edit_api_setting_1', $settings['limit'], $settings['limit_multi'], get_option('order_unknown_days', 15)], ['edit_api_setting']);
                    break;
                case $key_admin['edit_api']:
                    $result = $db->select('apis', 'name');
                    if ($result) {
                        admin_step('edit_api');
                        sm_admin(['edit_api'], ['edit_api', $result]);
                    } else {
                        sm_admin(['not_found_api']);
                    }
                    break;
                case $key_admin['add_api']:
                    admin_step('add_api');
                    sm_admin(['add_api_1'], ['back_panel']);
                    break;
                case $key_admin['status_api']:
                    $result = $db->select('apis', '*', ['LIMIT' => 95]);
                    if ($result) {
                        sm_admin(['status_api'], ['status_api', $result]);
                    } else {
                        sm_admin(['not_found_api']);
                    }
                    break;
                case $key_admin['balance_api']:
                    $result = $db->select('apis', '*');
                    if ($result) {
                        sm_admin(['balance_api'], ['balance_api', $result]);
                    } else {
                        sm_admin(['not_found_api']);
                    }
                    break;
            }
            break;
        case 'add_api':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('apis');
                sm_admin(['apis_1'], ['api_panel']);
            } else {
                if (preg_match("/^[a-zA-Z0-9$-\/:-?@{-~!\"^_`\[\]]+$/", $text)) {
                    if (!$db->has('apis', ['name' => js($text)])) {
                        if ($text !== 'noapi') {
                            if (strlen($text) <= 130) {
                                $admin_data['name'] = $text;
                                admin_data(['step' => "add_api_1", 'data[JSON]' => $admin_data]);
                                sm_admin(['add_api_2'], ['type_api_panel']);
                            } else {
                                sm_admin(['add_api_error_1']);
                            }
                        } else {
                            sm_admin(['add_api_error_2']);
                        }
                    } else {
                        sm_admin(['add_api_error_3']);
                    }
                } else {
                    sm_admin(['add_api_error_4']);
                }
            }
            break;
        case 'add_api_1':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('add_api');
                sm_admin(['add_api_1'], ['back_panel']);
            } elseif ($text != $key_admin['api_type_yes'] && $text != $key_admin['api_type_no']) {
                sm_admin(['add_api_2'], ['type_api_panel']);
            } else {
                $admin_data = json_decode($admin['data'], 1);
                $smart = ($text == $key_admin['api_type_yes']) ? 1 : 0;
                $admin_data['smart'] = $smart;
                unset($admin_data['api_url']);
                admin_data(['step' => 'add_api_currency', 'data[JSON]' => $admin_data]);
                sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
            }
            break;
        case 'add_api_currency':
            check_allow('apis');
            $admin_data = json_decode($admin['data'], true);
            if ($text === $key_admin['back_admin_before']) {
                admin_step('add_api_1');
                sm_admin(['add_api_2'], ['type_api_panel']);
                break;
            }
            $currency = array_search($text, product_cost_currencies(), true);
            if ($currency === false) {
                sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
                break;
            }
            $admin_data['currency'] = $currency;
            if (isset($admin_data['api_url'])) {
                admin_data(['step' => 'add_api_3', 'data[JSON]' => $admin_data]);
                sm_admin(['add_api_4'], ['back_panel']);
            } else {
                admin_data(['step' => 'add_api_2', 'data[JSON]' => $admin_data]);
                sm_admin(['add_api_3'], ['back_panel']);
            }
            break;
        case 'add_api_2':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                unset($admin_data['api_url']);
                admin_data(['step' => 'add_api_currency', 'data[JSON]' => $admin_data]);
                sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
            } else {
                $admin_data['api_url'] = $text;
                admin_data(['step' => "add_api_3", 'data[JSON]' => $admin_data]);
                sm_admin(['add_api_4'], ['back_panel']);
            }
            break;
        case 'add_api_3':
            if ($text == $key_admin['back_admin_before']) {
                admin_data(['step' => "add_api_2"]);
                sm_admin(['add_api_3'], ['back_panel']);
            } else {
                $admin_data = json_decode($admin['data'], true);
                if (!isset($admin_data['currency'])) {
                    admin_step('add_api_currency');
                    sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
                    break;
                }
                $supplier = ['smart_panel' => $admin_data['smart'], 'name' => $admin_data['name'], 'api_url' => $admin_data['api_url'], 'api_key' => $text];
                $balance = $api->balance($supplier);
                $added = false;
                if (!empty($balance['result'])) {
                    $supplier['name'] = js($supplier['name']);
                    $added = wallet_transaction(function () use ($db, $supplier, $admin_data) {
                        $db->insert('apis', $supplier);
                        $api_id = (int) $db->id();
                        if (!$api_id) {
                            return false;
                        }
                        update_option('supplier_currency_' . $api_id, $admin_data['currency']);
                        return true;
                    });
                }
                admin_step('apis');
                sm_admin([$added ? 'ok_add_api' : 'error_add_api'], ['api_panel']);
            }
            break;
        case 'edit_api':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('apis');
                sm_admin(['apis_1'], ['api_panel']);
            } else {
                $text_en = js($text);
                $info_api = $db->get('apis', '*', ['name' => $text_en]);
                if ($info_api) {

                    admin_data(['step' => "edit_api_2", 'data[JSON]' => ['id' => $info_api['id']]]);
                    sm_admin(['edit_api_info', $info_api, 0], ['edit_api_update', $info_api['id']]);
                    sm_admin(['edit_api_1'], ['edit_api_panel']);
                } else {
                    sm_admin(['not_found_api']);
                }
            }
            break;
        case 'edit_api_2':
            $admin_data = json_decode($admin['data'], 1);
            switch ($text) {
                case $key_admin['back_admin_before']:
                    $result = $db->select('apis', 'name');
                    if ($result) {
                        admin_step('edit_api');
                        sm_admin(['edit_api'], ['edit_api', $result]);
                    } else {
                        sm_admin(['not_found_api']);
                    }
                    break;
                case $key_admin['api_name']:
                    $admin_data['type'] = 'name';
                    admin_data(['step' => "edit_api_3", 'data[JSON]' => $admin_data]);
                    sm_admin(['new_name_api_name'], ['back_panel']);
                    break;
                case $key_admin['api_url']:
                    $admin_data['type'] = 'url';
                    admin_data(['step' => "edit_api_3", 'data[JSON]' => $admin_data]);
                    sm_admin(['new_url_api_name'], ['back_panel']);

                    break;
                case $key_admin['api_key']:
                    $admin_data['type'] = 'key';
                    admin_data(['step' => "edit_api_3", 'data[JSON]' => $admin_data]);
                    sm_admin(['new_key_api_name'], ['back_panel']);

                    break;
                case $key_admin['button_labels']['supplier_price_currency']:
                    $admin_data['type'] = 'currency';
                    admin_data(['step' => 'edit_api_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
                    break;
                case $key_admin['api_delete']:
                    $admin_data['type'] = 'delete';
                    admin_data(['step' => "edit_api_3", 'data[JSON]' => $admin_data]);
                    sm_admin(['delete_api_1'], ['ok_admin_panel']);

                    break;
            }
            break;
        case 'edit_api_3':
            $admin_data = json_decode($admin['data'], 1);
            if ($text == $key_admin['back_admin_before']) {
                $info_api = $db->get('apis', '*', ['id' => $admin_data['id']]);
                admin_data(['step' => "edit_api_2", 'data[JSON]' => ['id' => $info_api['id']]]);
                sm_admin(['edit_api_1'], ['edit_api_panel']);
            } else {
                $type = $admin_data['type'];
                switch ($type) {
                    case 'currency':
                        check_allow('apis');
                        $currency = array_search($text, product_cost_currencies(), true);
                        if ($currency === false) {
                            sm_admin(['supplier_price_currency_prompt'], ['product_cost_unit', true]);
                            break;
                        }
                        $api_id = (int) $admin_data['id'];
                        if (!save_supplier_price_currency($api_id, $currency)) {
                            admin_step('apis');
                            sm_admin(['not_found_api'], ['api_panel']);
                            break;
                        }
                        admin_data(['step' => 'edit_api_2', 'data[JSON]' => ['id' => $api_id]]);
                        sm_admin(['edit_api_ok'], ['edit_api_panel']);
                        break;
                    case 'name':
                        if (preg_match("/^[a-zA-Z0-9$-\/:-?@{-~!\"^_`\[\] ]+$/", $text)) {
                            $text_en = js($text);
                            if (!$db->has('apis', ['name' => $text_en])) {
                                if ($text !== 'noapi') {
                                    if (strlen($text) <= 130) {
                                        $info_api = $db->get('apis', '*', ['id' => $admin_data['id']]);
                                        $db->update('products', ['api' => $text_en], ['api' => $info_api['name']]);
                                        $db->update('orders', ['api' => $text_en], ['api' => $info_api['name']]);
                                        $db->update('apis', ['name' => $text_en], ['id' => $admin_data['id']]);
                                        admin_data(['step' => "edit_api_2", 'data[JSON]' => ['id' => $info_api['id']]]);
                                        sm_admin(['edit_api_ok'], ['edit_api_panel']);
                                    } else {
                                        sm_admin(['add_api_error_1']);
                                    }
                                } else {
                                    sm_admin(['add_api_error_2']);
                                }
                            } else {
                                sm_admin(['add_api_error_3']);
                            }
                        } else {
                            sm_admin(['add_api_error_4']);
                        }
                        break;
                    case 'url':
                        if (preg_match("/^[a-zA-Z0-9$-\/:-?@{-~!\"^_`\[\] ]+$/", $text)) {

                            $info_api = $db->get('apis', '*', ['id' => $admin_data['id']]);
                            if ($text != $info_api['api_url']) {
                                $info_api['api_url'] = $text;
                                $m = $api->balance($info_api);
                                if ($m['result']) {
                                    $db->update('apis', ['api_url' => $text], ['id' => $admin_data['id']]);
                                    admin_data(['step' => "edit_api_2", 'data[JSON]' => ['id' => $info_api['id']]]);
                                    sm_admin(['edit_api_ok'], ['edit_api_panel']);
                                } else {
                                    sm_admin(['edit_api_error_1']);
                                }
                            } else {
                                sm_admin(['edit_api_error_2']);
                            }
                        } else {
                            sm_admin(['add_api_error_4']);
                        }
                        break;
                    case 'key':
                        if (preg_match("/^[a-zA-Z0-9$-\/:-?@{-~!\"^_`\[\] ]+$/", $text)) {

                            $info_api = $db->get('apis', '*', ['id' => $admin_data['id']]);
                            if ($text != $info_api['api_key']) {
                                $info_api['api_key'] = $text;
                                $m = $api->balance($info_api);
                                if ($m['result']) {
                                    $db->update('apis', ['api_key' => $text], ['id' => $admin_data['id']]);
                                    admin_data(['step' => "edit_api_2", 'data[JSON]' => ['id' => $info_api['id']]]);
                                    sm_admin(['edit_api_ok'], ['edit_api_panel']);
                                } else {
                                    sm_admin(['edit_api_error_3']);
                                }
                            } else {
                                sm_admin(['edit_api_error_4']);
                            }
                        } else {
                            sm_admin(['add_api_error_4']);
                        }
                        break;
                    case 'delete':
                        if ($text === $key_admin['ok_admin']) {
                            admin_finish_supplier_delete($admin_data);
                        }
                        break;
                }
            }
            break;
        case 'edit_api_4':
            $draft = json_decode($admin['data'], true) ?: [];
            if (($draft['type'] ?? '') !== 'delete') {
                break;
            }
            if ($text === $key_admin['back_admin_before']) {
                admin_data(['step' => 'edit_api_2', 'data[JSON]' => ['id' => $draft['id']]]);
                sm_admin(['edit_api_1'], ['edit_api_panel']);
                break;
            }

            if (($draft['type_del'] ?? '') === 'orders') {
                $choice = array_search($text, $key_admin['api_delete_order_option'], true);
                if ($choice !== false) {
                    $draft['order_choice'] = $choice;
                    admin_finish_supplier_delete($draft);
                }
            } elseif (($draft['type_del'] ?? '') === 'product') {
                $choice = array_search($text, $key_admin['api_delete_product_option'], true);
                if ($choice !== false) {
                    $draft['product_choice'] = $choice;
                    admin_finish_supplier_delete($draft);
                }
            }
            break;
        case 'edit_api_setting':
            switch ($text) {
                case $key_admin['back_admin_before']:
                    admin_step('apis');
                    sm_admin(['apis_1'], ['api_panel']);
                    break;
                case $key_admin['limit']:
                    admin_data(['step' => 'edit_api_setting_2', 'data' => 'limit']);
                    sm_admin(['edit_api_setting_2', $text], ['back_panel']);
                    break;
                case $key_admin['limit_multi']:
                    admin_data(['step' => 'edit_api_setting_2', 'data' => 'limit_multi']);
                    sm_admin(['edit_api_setting_2', $text], ['back_panel']);
                    break;
                case $key_admin['order_unknown_days']:
                    admin_data(['step' => 'edit_api_setting_2', 'data' => 'order_unknown_days']);
                    sm_admin(['edit_api_setting_unknown', get_option('order_unknown_days', 15)], ['back_panel']);
                    break;
            }
            break;
        case 'edit_api_setting_2':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('edit_api_setting');
                sm_admin(['edit_api_setting_1', $settings['limit'], $settings['limit_multi'], get_option('order_unknown_days', 15)], ['edit_api_setting']);
            } else {
                $text = convertnumber($text);
                if (is_numeric($text) and $text > 0) {
                    if ($admin['data'] == 'limit') {
                        if ($text <= 300) {
                            $settings['limit'] = $text;
                            update_option('limit', $text);
                        }
                    } elseif ($admin['data'] == 'limit_multi') {
                        if ($text <= 100) {
                            $settings['limit_multi'] = $text;
                            update_option('limit_multi', $text);
                        }
                    } elseif ($admin['data'] == 'order_unknown_days') {
                        if ($text <= 365) {
                            update_option('order_unknown_days', (int) $text);
                        }
                    }
                    admin_step('edit_api_setting');
                    sm_admin(['edit_api_setting_ok', $settings['limit'], $settings['limit_multi'], get_option('order_unknown_days', 15)], ['edit_api_setting']);
                }
            }

            break;
        case 'payments':
            switch ($text) {
                case $key_admin['payment_status']:
                    $result = $db->select('payment_gateways', '*');
                    if ($result) {
                        sm_admin(['payment_status'], ['payments_status', $result]);
                    } else {
                        sm_admin(['not_payment']);
                    }
                    break;
                case $key_admin['payment_edit']:
                    $result = $db->select('payment_gateways', 'name');
                    if ($result) {
                        admin_step('edit_payment');
                        sm_admin(['edit_payment'], ['edit_payment', $result]);
                    } else {
                        sm_admin(['not_payment']);
                    }
                    break;
                case $key_admin['payment_add']:
                    admin_step('add_payment');
                    sm_admin(['add_payment_1'], ['back_panel']);
                    break;
                case $key_admin['payment_discount']:
                    admin_step('payment_discount');
                    sm_admin(['payment_discount'], ['payment_discount']);
                    break;
                case $key_admin['payment_edit_setting']:
                    admin_step('payment_edit_setting');
                    sm_admin(['payment_edit_setting'], ['payment_option']);
                    break;
                case $key_admin['rate_settings']:
                    render_rate_panel();
                    break;
            }
            break;
        case 'rate_input':
            $rd    = json_decode($admin['data'], true);
            $field = $rd['field'] ?? '';
            $pmsg  = $rd['msgid'] ?? null;
            $val   = parse_amount($text);

            $ok = false;
            switch ($field) {
                case 'usd':
                    if (is_numeric($val) && $val > 0) {
                        apply_usd_rate_update($val, false);
                        $ok = true;
                    }
                    break;
                case 'starz':
                    if (is_numeric($val) && $val > 0) {
                        update_option('starz_rate', $val);
                        $ok = true;
                    }
                    break;
                case 'starz_usd':
                    if (is_numeric($val) && $val >= 0) {
                        update_option('starz_rate_usd', $val);
                        if ($val > 0 && (int) get_option('auto_starz_rate', 0)) {
                            $usd_rate = (float) get_option('usd_rate', 0);
                            if ($usd_rate > 0) {
                                update_option('starz_rate', round($val * $usd_rate));
                            }
                        }
                        $ok = true;
                    }
                    break;
                case 'interval':
                    if (is_numeric($val) && $val >= 5 && $val <= 1440) {
                        update_option('usd_rate_interval', (int) $val);
                        $ok = true;
                    }
                    break;
            }

            if ($ok) {
                $bot->delete_msg($fid, $message_id);
                admin_step('payments');
                render_rate_panel($pmsg);
            } elseif ($field === 'interval') {
                sm_admin(['usd_rate_interval_error', [5, 1440]]);
            } else {
                sm_admin(['send_int']);
            }
            break;
        case 'add_payment':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payments');
                sm_admin(['payments_1'], ['payment_key']);
            } else {
                if (!$db->has('payment_gateways', ['name' => $text])) {
                    if (strlen($text) <= 130) {
                        admin_data(['step' => 'add_payment_2', 'data[JSON]' => ['name' => $text]]);
                        $result = array_diff(scandir(ROOTPATH . '/payment'), ['.', '..', 'index.php', 'error_log', '.htaccess', 'show.php']);
                        sm_admin(['add_payment_2'], ['payment_file', $result, $db]);
                    } else {
                        sm_admin(['error_add_payment_1']);
                    }
                } else {
                    sm_admin(['error_add_payment_2', $text]);
                }
            }
            break;
        case 'add_payment_2':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_step('add_payment');
                sm_admin(['add_payment_1'], ['back_panel']);
            } else {
                $payment_files = array_diff(scandir(ROOTPATH . '/payment'), ['.', '..', 'index.php', 'error_log', '.htaccess', 'show.php']);
                if (!in_array($text . '.php', $payment_files, true)) {
                    $result = $payment_files;
                    sm_admin(['add_payment_2'], ['payment_file', $result, $db]);
                } elseif (!$db->has('payment_gateways', ['file' => $text])) {
                    $admin_data['file'] = $text;
                    admin_data(['step' => 'add_payment_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['add_payment_3'], ['back_panel']);
                } else {
                    sm_admin(['error_add_payment_3', $text]);
                }
            }
            break;
        case 'add_payment_3':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_step('add_payment_2');
                $result = array_diff(scandir(ROOTPATH . '/payment'), ['.', '..', 'index.php', 'error_log', '.htaccess', 'show.php']);
                sm_admin(['add_payment_2'], ['payment_file', $result, $db]);
            } else {
                $admin_data['code'] = $text;
                admin_data(['step' => 'add_payment_4', 'data[JSON]' => $admin_data]);
                sm_admin(['type_payment'], ['type_payment']);
            }
            break;
        case 'add_payment_4':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_data(['step' => 'add_payment_3']);
                sm_admin(['add_payment_3'], ['back_panel']);
            } else {
                if (in_array($text, array_values($key_admin['payment_type']))) {
                    $str = array_search($text, $key_admin['payment_type']);
                    $insert_data = ['name' => $admin_data['name'], 'file' => $admin_data['file'], 'code' => $admin_data['code'], 'data[JSON]' => ['percent_fee' => 0, 'max_fee' => 0], 'type' => $str];
                    $db->insert('payment_gateways', $insert_data);
                    $result = $db->id();
                    if ($result) {
                        admin_step('payments');
                        sm_admin(['add_payment_ok'], ['payment_key']);
                    } else {
                        sm_admin(['error_add_payment_4']);
                    }
                }
            }
            break;
        case 'edit_payment':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payments');
                sm_admin(['payments_1'], ['payment_key']);
            } else {
                $info_payment = $db->get('payment_gateways', '*', ['name' => $text]);
                if ($info_payment) {
                    admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $info_payment['id']]]);
                    sm_admin(['edit_payment_1', $info_payment], ['payment_edit_key']);
                } else {
                    sm_admin(['error_edit_payment_1', $text]);
                }
            }
            break;
        case 'edit_payment_2':
            if ($text == $key_admin['back_admin_before']) {
                $result = $db->select('payment_gateways', 'name');
                if ($result) {
                    admin_step('edit_payment');
                    sm_admin(['edit_payment'], ['edit_payment', $result]);
                } else {
                    sm_admin(['not_payment']);
                }
            } else {
                $admin_data = json_decode($admin['data'], true);
                switch ($text) {
                    case $key_admin['payment_edit_1']:
                        $admin_data['type'] = 'name';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_payment_2'], ['back_panel']);
                        break;
                    case $key_admin['payment_edit_2']:
                        $admin_data['type'] = 'code';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_payment_3'], ['back_panel']);
                        break;
                    case $key_admin['payment_edit_3']:
                        $admin_data['type'] = 'delete';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_payment_4'], ['ok_cancel_admin_panel']);
                        break;
                    case $key_admin['payment_edit_4']:
                        $admin_data['type'] = 'type';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['type_payment'], ['type_payment']);
                        break;
                    case $key_admin['payment_edit_5']:
                        $admin_data['type'] = 'percent_fee';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['percent_fee_payment'], ['back_panel']);
                        break;
                    case $key_admin['payment_edit_6']:
                        $admin_data['type'] = 'max_fee';
                        admin_data(['step' => "edit_payment_3", 'data[JSON]' => $admin_data]);
                        sm_admin(['max_fee_payment'], ['back_panel']);
                        break;
                }
            }
            break;
        case 'edit_payment_3':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                $info_payment = $db->get('payment_gateways', '*', ['id' => $admin_data['id']]);
                if ($info_payment) {
                    admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $info_payment['id']]]);
                    sm_admin(['edit_payment_1', $info_payment], ['payment_edit_key']);
                }
            } else {
                switch ($admin_data['type']) {
                    case 'name':
                        if (!$db->has('payment_gateways', ['name' => $text])) {
                            if (strlen($text) <= 130) {
                                $db->update('payment_gateways', ['name' => $text], ['id' => $admin_data['id']]);
                                admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $admin_data['id']]]);
                                sm_admin(['ok_payment_edit'], ['payment_edit_key']);
                            } else {
                                sm_admin(['error_edit_payment_2']);
                            }
                        } else {
                            sm_admin(['error_edit_payment_3']);
                        }
                        break;
                    case 'code':
                        $db->update('payment_gateways', ['code' => $text], ['id' => $admin_data['id']]);
                        admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $admin_data['id']]]);
                        sm_admin(['ok_payment_edit'], ['payment_edit_key']);
                        break;
                    case 'delete':
                        if ($text == $key_admin['ok_admin']) {
                            $db->delete('payment_gateways', ['id' => $admin_data['id']]);
                            admin_step('payments');
                            sm_admin(['ok_payment_delete'], ['payment_key']);
                        }
                        break;
                    case 'type':
                        if (in_array($text, array_values($key_admin['payment_type']))) {
                            $str = array_search($text, $key_admin['payment_type']);
                            $db->update('payment_gateways', ['type' => $str], ['id' => $admin_data['id']]);
                            admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $admin_data['id']]]);
                            sm_admin(['ok_payment_edit'], ['payment_edit_key']);
                        }
                        break;
                    case 'percent_fee':
                        $text = parse_amount($text);
                        if ($text !== null) {
                            $payment_gateways = $db->get('payment_gateways', '*', ['id' => $admin_data['id']]);
                            $decode = json_decode($payment_gateways['data'], true);
                            $decode['percent_fee'] = $text;
                            $db->update('payment_gateways', ['data[JSON]' => $decode], ['id' => $admin_data['id']]);
                            admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $admin_data['id']]]);
                            sm_admin(['ok_payment_edit'], ['payment_edit_key']);
                        } else {
                            sm_admin(['error_edit_payment_4']);
                        }
                        break;
                    case 'max_fee':
                        $text = parse_amount($text);
                        if ($text !== null) {
                            $payment_gateways = $db->get('payment_gateways', '*', ['id' => $admin_data['id']]);
                            $decode = json_decode($payment_gateways['data'], true);
                            $decode['max_fee'] = $text;
                            $db->update('payment_gateways', ['data[JSON]' => $decode], ['id' => $admin_data['id']]);
                            admin_data(['step' => "edit_payment_2", 'data[JSON]' => ['id' => $admin_data['id']]]);
                            sm_admin(['ok_payment_edit'], ['payment_edit_key']);
                        } else {
                            sm_admin(['error_edit_payment_4']);
                        }
                        break;
                }
            }
            break;
        case 'payment_edit_setting':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payments');
                sm_admin(['payments_1'], ['payment_key']);
            } else {
                if (in_array($text, array_values($key_admin['payment_option']))) {
                    $str = array_search($text, $key_admin['payment_option']);
                    if ($str === 'kyc_media') {
                        admin_data(['step' => 'payment_edit_kyc_media']);
                        sm_admin(['kyc_media'], ['kyc_media_type']);
                    } else {
                        admin_data(['step' => 'payment_edit_setting_2', 'data[JSON]' => ['type' => $str]]);
                        sm_admin(['payment_edit_setting_2', get_option($str), $str], ['back_panel']);
                    }
                }
            }
            break;
        case 'payment_edit_kyc_media':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payment_edit_setting');
                sm_admin(['payment_edit_setting'], ['payment_option']);
            } else {
                if (in_array($text, array_values($key_admin['kyc_media_type']))) {
                    $str = array_search($text, $key_admin['kyc_media_type']);
                    update_option('kyc_media', $str);
                    admin_step('payment_edit_setting');
                    sm_admin(['ok_payment_edit_setting'], ['payment_option']);
                }
            }
            break;
        case 'payment_discount':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payments');
                sm_admin(['payments_1'], ['payment_key']);
            } else {
                switch ($text) {
                    case $key_admin['add_code_discount']:
                        admin_data(['step' => 'cr_code', 'data' => 'none']);
                        sm_admin(['cr_code_1'], ['choose_discount_code']);
                        break;
                    case $key_admin['edit_code_discount']:
                        $result = $db->select('gift_code', 'code', ['LIMIT' => 90, 'ORDER' => ['id' => 'ASC'], 'status' => 1]);
                        if ($result) {
                            admin_step('edit_code');
                            sm_admin(['edit_code_1'], ['edit_code', $result]);
                        } else {
                            sm_admin(['edit_code_error_1']);
                        }
                        break;
                }
            }
            break;
        case 'cr_code':
            if ($text == $key_admin['back_admin_before']) {
                admin_data(['step' => 'payment_discount', 'data' => 'none']);
                sm_admin(['payment_discount'], ['payment_discount']);
                break;
            }

            $random = $text === $key_admin['random_discount_code'];
            if ($random) {
                $code = null;
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $candidate = random_code(12);
                    if (!$db->has('gift_code', ['code' => $candidate])) {
                        $code = $candidate;
                        break;
                    }
                }
                if ($code === null) {
                    sm_admin(['random_discount_code_failed'], ['choose_discount_code']);
                    break;
                }
            } else {
                $code = trim((string) $text);
                if (strlen($code) > 200 || !preg_match("/^[a-zA-Z0-9$-\/:-?@{-~!\"^_`\[\]]+$/D", $code)) {
                    sm_admin(['edit_code_error_3'], ['choose_discount_code']);
                    break;
                }
                if ($db->has('gift_code', ['code' => $code, 'status' => 1])) {
                    sm_admin(['edit_code_error_2'], ['choose_discount_code']);
                    break;
                }
            }

            admin_data(['step' => 'cr_code_2', 'data[JSON]' => ['code' => $code, 'random' => $random]]);
            sm_admin(['cr_code_2', $code], ['select_type_code']);
            break;
        case 'cr_code_2':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('cr_code');
                sm_admin(['cr_code_1'], ['choose_discount_code']);
                break;
            }
            $admin_data = json_decode($admin['data'], 1);
            switch ($text) {
                case $key_admin['percent_code']:
                    $admin_data['type'] = 'percent';
                    admin_data(['step' => 'cr_code_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['cr_code_3'], ['back_panel']);
                    break;
                case $key_admin['once_code']:
                    $admin_data['type'] = 'fix';
                    admin_data(['step' => 'cr_code_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['cr_code_4'], ['back_panel']);
                    break;
                case $key_admin['order_code']:
                    $admin_data['type'] = 'order';
                    $admin_data['field'] = 'scope';
                    admin_data(['step' => 'cr_order', 'data[JSON]' => $admin_data]);
                    sm_admin(['cr_order', 'scope'], ['order_code_step', 'scope']);
                    break;
            }
            break;
        # Purchase code setup and validity changes use the same steps.
        case 'cr_order':
            $admin_data = json_decode($admin['data'], true) ?: [];
            $edit_id = (int) ($admin_data['edit_id'] ?? 0);
            if ($text == $key_admin['back_admin_before']) {
                $result = $edit_id ? $db->get('gift_code', '*', ['id' => $edit_id, 'type' => 'order', 'status' => 1]) : null;
                if ($result) {
                    admin_data(['step' => 'edit_code_2', 'data[JSON]' => ['id' => $edit_id]]);
                    sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                } else {
                    admin_step('payment_discount');
                    sm_admin(['payment_discount'], ['payment_discount']);
                }
                return;
            }
            $field = $admin_data['field'] ?? 'mode';
            $next = null;
            $complete = false;
            switch ($field) {
                case 'scope':
                    $type = array_search($text, $key_admin['order_code_scopes'], true);
                    if ($type === 'all') {
                        $admin_data['scope'] = ['type' => 'all'];
                        $next = 'mode';
                    } elseif ($type !== false) {
                        $targets = order_code_targets($type);
                        if (!$targets[1]) {
                            sm_admin(['order_code_no_targets', $type]);
                            break;
                        }
                        $admin_data['field'] = 'scope_item';
                        $admin_data['scope'] = ['type' => $type];
                        admin_data(['data[JSON]' => $admin_data]);
                        sm_admin(['order_code_targets', $type], ['order_code_targets', $targets]);
                    }
                    break;
                case 'mode':
                    if ($text == $key_admin['order_code_percent']) {
                        $admin_data['mode'] = 'percent';
                    } elseif ($text == $key_admin['order_code_fix']) {
                        $admin_data['mode'] = 'fix';
                        $admin_data['max'] = 0;
                    } else {
                        break;
                    }
                    $next = 'amount';
                    break;
                case 'amount':
                    $value = parse_amount($text);
                    if ($value === null || $value <= 0 || ($admin_data['mode'] == 'percent' && $value > 100)) {
                        sm_admin(['order_code_error', 'amount_' . $admin_data['mode']]);
                        break;
                    }
                    $admin_data['amount'] = $value;
                    $next = $admin_data['mode'] == 'percent' ? 'max' : 'once';
                    break;
                case 'max':
                    $value = parse_amount($text);
                    if ($value === null) {
                        sm_admin(['edit_code_error_4']);
                        break;
                    }
                    $admin_data['max'] = $value;
                    $next = 'once';
                    break;
                case 'validity':
                    $validity = array_search($text, $key_admin['order_code_validities'], true);
                    if ($validity === false) {
                        break;
                    }
                    $admin_data['validity'] = $validity;
                    $admin_data['count'] = -1;
                    $admin_data['start'] = 0;
                    $admin_data['end'] = 0;
                    if ($validity === 'count' || $validity === 'count_time') {
                        $next = $edit_id ? 'count_remaining' : 'count_limited';
                    } elseif ($validity === 'time') {
                        $next = 'start';
                    } else {
                        $complete = true;
                    }
                    break;
                case 'count_limited':
                case 'count_remaining':
                    $value = parse_amount($text, false);
                    if ($value === null || $value < 1 || $value > 2147483647) {
                        sm_admin(['order_code_error', 'count']);
                        break;
                    }
                    $admin_data['count'] = (int) $value;
                    if ($admin_data['validity'] === 'count_time') {
                        $next = 'start';
                    } else {
                        $complete = true;
                    }
                    break;
                case 'count':
                    # Drafts opened before the validity selector still use the original sequence.
                    $value = parse_amount($text, false);
                    if ($value === null) {
                        sm_admin(['edit_code_error_4']);
                        break;
                    }
                    $admin_data['count'] = $value > 0 ? (int)$value : -1;
                    $next = 'once';
                    break;
                case 'once':
                    if ($text == $key_admin['order_code_once']) {
                        $admin_data['once'] = 1;
                    } elseif ($text == $key_admin['order_code_many']) {
                        $admin_data['once'] = 0;
                    } else {
                        break;
                    }
                    $next = isset($admin_data['count']) ? 'start' : 'validity';
                    break;
                case 'start':
                    $value = $text == $key_admin['order_code_now'] ? 0 : parse_jdatetime($text);
                    if ($value === null) {
                        sm_admin(['order_code_error', 'date']);
                        break;
                    }
                    $admin_data['start'] = $value;
                    $next = isset($admin_data['validity']) ? 'end_required' : 'end';
                    break;
                case 'end':
                case 'end_required':
                    $value = $field === 'end' && $text == $key_admin['order_code_no_end'] ? 0 : parse_jdatetime($text, true);
                    if ($value === null) {
                        sm_admin(['order_code_error', 'date']);
                        break;
                    }
                    if (($field === 'end_required' || $value !== 0) && $value <= max($admin_data['start'], time())) {
                        sm_admin(['order_code_error', 'end']);
                        break;
                    }
                    $admin_data['end'] = $value;
                    $complete = true;
                    break;
            }
            if ($next !== null) {
                $admin_data['field'] = $next;
                admin_data(['data[JSON]' => $admin_data]);
                sm_admin(['cr_order', $next, $admin_data['mode'] ?? null], ['order_code_step', $next]);
            }
            if (!$complete) {
                break;
            }

            $limits = [
                'count' => $admin_data['count'],
                'start_date' => $admin_data['start'],
                'end_date' => $admin_data['end'],
            ];
            if (!$edit_id) {
                admin_gift_code_preview($limits + [
                    'code' => $admin_data['code'],
                    'type' => 'order',
                    'once' => $admin_data['once'],
                    'amount[JSON]' => [
                        'mode' => $admin_data['mode'],
                        'amount' => $admin_data['amount'],
                        'max' => $admin_data['max'],
                        'scope' => $admin_data['scope'] ?? ['type' => 'all'],
                    ],
                    'status' => 1,
                ], $admin_data);
                break;
            }

            $where = ['id' => $edit_id, 'type' => 'order', 'status' => 1];
            $saved = $db->update('gift_code', $limits, $where);
            $result = $saved ? $db->get('gift_code', '*', $where) : null;
            if ($result) {
                admin_data(['step' => 'edit_code_2', 'data[JSON]' => ['id' => $result['id']]]);
                sm_admin(['ok_edit_code']);
                sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
            } else {
                sm_admin(['order_code_error', 'save']);
            }
            break;
        case 'cr_code_3':
            $admin_data = json_decode($admin['data'], true) ?: [];
            if ($text == $key_admin['back_admin_before']) {
                admin_step('cr_code_2');
                sm_admin(['cr_code_2', $admin_data['code']], ['select_type_code']);
                break;
            }

            $type = $admin_data['type'] ?? '';
            if ($type !== 'percent' && $type !== 'fix') {
                break;
            }
            $percent = $type === 'percent';
            $lines = explode("\n", trim((string) $text));
            if (count($lines) !== ($percent ? 3 : 2)) {
                sm_admin([$percent ? 'edit_code_error_6' : 'edit_code_error_9']);
                break;
            }

            $amount = parse_amount($lines[0]);
            $max = $percent ? parse_amount($lines[1]) : $amount;
            $count = parse_amount($lines[$percent ? 2 : 1], false);
            if ($amount === null || $max === null || $count === null) {
                sm_admin([$percent ? 'edit_code_error_5' : 'edit_code_error_8']);
                break;
            }
            if ($amount <= 0 || $max <= 0 || $count <= 0 || $count > 2147483647) {
                sm_admin([$percent ? 'edit_code_error_4' : 'edit_code_error_7']);
                break;
            }

            admin_gift_code_preview([
                'code' => $admin_data['code'],
                'type' => $type,
                'count' => (int) $count,
                'amount[JSON]' => ['amount' => $amount, 'max' => $max],
                'status' => 1,
            ], $admin_data);
            break;
        case 'cr_code_confirm':
            check_allow('payments');
            $draft = json_decode($admin['data'], true) ?: [];
            $gift = $draft['gift'] ?? null;
            $source = $draft['source'] ?? null;
            if (!is_array($gift) || !is_array($source)) {
                admin_data(['step' => 'payment_discount', 'data' => 'none']);
                sm_admin(['payment_discount'], ['payment_discount']);
                break;
            }

            if ($text == $key_admin['back_admin_before']) {
                if ($gift['type'] === 'order') {
                    $field = $source['field'];
                    admin_data(['step' => 'cr_order', 'data[JSON]' => $source]);
                    sm_admin(['cr_order', $field, $source['mode']], ['order_code_step', $field]);
                } else {
                    admin_data(['step' => 'cr_code_3', 'data[JSON]' => $source]);
                    sm_admin([$gift['type'] === 'percent' ? 'cr_code_3' : 'cr_code_4'], ['back_panel']);
                }
                break;
            }
            if ($text !== $key_admin['confirm_discount_code']) {
                break;
            }

            if (($gift['end_date'] ?? 0) > 0 && $gift['end_date'] <= time()) {
                sm_admin(['order_code_error', 'end'], ['confirm_discount_code']);
                break;
            }

            $result = save_gift_code($gift, !empty($source['random']));
            if (!is_array($result)) {
                if ($result === 'edit_code_error_2') {
                    admin_data(['step' => 'cr_code', 'data' => 'none']);
                    sm_admin([$result]);
                    sm_admin(['cr_code_1'], ['choose_discount_code']);
                } else {
                    sm_admin([$result], ['confirm_discount_code']);
                }
                break;
            }

            admin_data(['step' => 'edit_code_2', 'data[JSON]' => ['id' => $result['id']]]);
            sm_admin(['ok_add_discount_code']);
            sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
            break;
        case 'edit_code':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payment_discount');
                sm_admin(['payment_discount'], ['payment_discount']);
            } else {
                $result = $db->get('gift_code', '*', ['code' => $text, 'status' => 1]);
                if ($result) {
                    admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                    sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                } else {
                    sm_admin(['edit_code_error_10']);
                }
            }
            break;
        case 'edit_code_2':
            $admin_data = json_decode($admin['data'], 1);
            if ($text == $key_admin['back_admin_before']) {
                $result = $db->select('gift_code', 'code', ['LIMIT' => 90, 'ORDER' => ['id' => 'ASC'], 'status' => 1]);
                if ($result) {
                    admin_step('edit_code');
                    sm_admin(['edit_code_1'], ['edit_code', $result]);
                } else {
                    sm_admin(['edit_code_error_1']);
                }
            } else {
                if (in_array($text, array_values($key_admin['edit_discount_panel']))) {
                    $str = array_search($text, $key_admin['edit_discount_panel']);
                    $result = $db->get('gift_code', '*', ['id' => $admin_data['id']]);
                    switch ($str) {
                        case 'delete_code':
                            $admin_data['type'] = $str;
                            admin_data(['step' => "edit_code_3", 'data[JSON]' => $admin_data]);
                            sm_admin(['edit_code_3'], ['ok_admin_panel']);
                            break;
                        case 'max_discount':
                            $mode = json_decode($result['amount'], true)['mode'] ?? null;
                            if ($result['type'] == 'percent' || ($result['type'] == 'order' && $mode == 'percent')) {
                                $admin_data['type'] = $str;
                                admin_data(['step' => "edit_code_3", 'data[JSON]' => $admin_data]);
                                if ($result['type'] == 'order') {
                                    sm_admin(['cr_order', 'max', $mode], ['back_panel']);
                                } else {
                                    sm_admin(['edit_code_4'], ['back_panel']);
                                }
                            } else {
                                sm_admin(['cant_edit_code']);
                            }
                            break;
                        case 'amount_code':
                        case 'count_code':
                            $admin_data['type'] = $str;
                            admin_data(['step' => "edit_code_3", 'data[JSON]' => $admin_data]);
                            if ($result['type'] == 'order') {
                                $mode = json_decode($result['amount'], true)['mode'] ?? 'percent';
                                sm_admin(['cr_order', $str == 'amount_code' ? 'amount' : 'count', $mode], ['back_panel']);
                            } else {
                                sm_admin(['edit_code_4'], ['back_panel']);
                            }
                            break;
                        case 'validity_code':
                            if ($result && $result['type'] === 'order') {
                                admin_data(['step' => 'cr_order', 'data[JSON]' => ['edit_id' => $result['id'], 'field' => 'validity']]);
                                sm_admin(['cr_order', 'validity'], ['order_code_step', 'validity']);
                            }
                            break;
                        case 'per_user_code':
                            if ($result['type'] == 'order') {
                                $result['once'] = $result['once'] ? 0 : 1;
                                $db->update('gift_code', ['once' => $result['once']], ['id' => $result['id']]);
                                sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                            }
                            break;
                        case 'start_code':
                        case 'end_code':
                            if ($result['type'] == 'order') {
                                $field = $str == 'start_code' ? 'start' : 'end';
                                $admin_data['type'] = $str;
                                admin_data(['step' => "edit_code_3", 'data[JSON]' => $admin_data]);
                                sm_admin(['cr_order', $field], ['order_code_step', $field]);
                            }
                            break;
                    }
                }
            }
            break;
        case 'edit_code_3':
            $admin_data = json_decode($admin['data'], 1);
            $result = $db->get('gift_code', '*', ['id' => $admin_data['id'], 'status' => 1]);
            if ($text == $key_admin['back_admin_before']) {
                if ($result) {
                    admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                    sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                } else {
                    sm_admin(['edit_code_error_10']);
                }
            } elseif (!$result) {
                sm_admin(['edit_code_error_10']);
            } else {
                $type = $admin_data['type'];
                $is_order = $result['type'] == 'order';
                switch ($type) {
                    case 'delete_code':
                        if ($text == $key_admin['ok_admin']) {
                            $db->delete('gift_code', ['id' => $admin_data['id']]);
                            $db->delete('gift_code_users', ['gift_id' => $admin_data['id']]);
                            admin_step('payments');
                            sm_admin(['ok_edit_code'], ['payment_key']);
                        }
                        break;
                    case 'max_discount':
                        $text = parse_amount($text);
                        # purchase codes: 0 = no cap
                        if ($text !== null && ($text > 0 || $is_order)) {
                            $amount_data = json_decode($result['amount'], true) ?: [];
                            $amount_data['max'] = $text;
                            $db->update('gift_code', ['amount[JSON]' => $amount_data], ['id' => $admin_data['id']]);
                            $result['amount'] = json_encode($amount_data);
                            admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                            sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                        } else {
                            sm_admin(['edit_code_error_4']);
                        }
                        break;
                    case 'amount_code':
                        $amount_data = json_decode($result['amount'], true) ?: [];
                        $text = parse_amount($text);
                        if ($is_order && $text !== null && ($text <= 0 || ($amount_data['mode'] == 'percent' && $text > 100))) {
                            sm_admin(['order_code_error', 'amount_' . $amount_data['mode']]);
                        } elseif ($text !== null && $text > 0) {
                            $amount_data['amount'] = $text;
                            $db->update('gift_code', ['amount[JSON]' => $amount_data], ['id' => $admin_data['id']]);
                            $result['amount'] = json_encode($amount_data);
                            admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                            sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                        } else {
                            sm_admin(['edit_code_error_4']);
                        }
                        break;
                    case 'count_code':
                        $text = parse_amount($text, false);
                        # purchase codes: 0 = no limit (saved as -1)
                        if ($text === null || ($text <= 0 && !$is_order)) {
                            sm_admin(['edit_code_error_4']);
                            break;
                        }
                        $result['count'] = $text > 0 ? (int)$text : -1;
                        $db->update('gift_code', ['count' => $result['count']], ['id' => $admin_data['id']]);
                        admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                        sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                        break;
                    case 'start_code':
                    case 'end_code':
                        $is_start = $type == 'start_code';
                        if ($text == $key_admin[$is_start ? 'order_code_now' : 'order_code_no_end']) {
                            $value = 0;
                        } else {
                            $value = parse_jdatetime($text, !$is_start);
                            if ($value === null) {
                                sm_admin(['order_code_error', 'date']);
                                break;
                            }
                        }
                        $start = $is_start ? $value : (int)$result['start_date'];
                        $end = $is_start ? (int)$result['end_date'] : $value;
                        if ($end > 0 && $end <= $start) {
                            sm_admin(['order_code_error', 'end']);
                            break;
                        }
                        $result[$is_start ? 'start_date' : 'end_date'] = $value;
                        $db->update('gift_code', [$is_start ? 'start_date' : 'end_date' => $value], ['id' => $admin_data['id']]);
                        admin_data(['step' => "edit_code_2", 'data[JSON]' => ['id' => $result['id']]]);
                        sm_admin(['edit_code_2', $result], ['edit_code_panel', $result]);
                        break;
                }
            }
            break;
        case 'payment_edit_setting_2':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('payment_edit_setting');
                sm_admin(['payment_edit_setting'], ['payment_option']);
            } else {
                $admin_data = json_decode($admin['data'], true);
                $type = $admin_data['type'];
                $text = in_array($type, ['min_starz_deposit', 'max_starz_deposit'], true) ? parse_amount($text, false) : parse_amount($text);

                if ($type == 'min_starz_deposit') {
                    if ($text !== null && $text >= 1) {
                        $max_starz = get_option('max_starz_deposit', 2500);
                        if ($text <= $max_starz) {
                            update_option($type, $text);
                            admin_step('payment_edit_setting');
                            sm_admin(['ok_payment_edit_setting'], ['payment_option']);
                        } else {
                            sm_admin(['min_more_than_max', $max_starz]);
                        }
                    } else {
                        sm_admin(['send_int_min_one']);
                    }
                } elseif ($type == 'max_starz_deposit') {
                    if ($text !== null && $text >= 1) {
                        $min_starz = get_option('min_starz_deposit', 1);
                        if ($text >= $min_starz) {
                            update_option($type, $text);
                            admin_step('payment_edit_setting');
                            sm_admin(['ok_payment_edit_setting'], ['payment_option']);
                        } else {
                            sm_admin(['max_less_than_min', $min_starz]);
                        }
                    } else {
                        sm_admin(['send_int_min_one']);
                    }
                } else {
                    if ($text !== null && $text > 0) {
                        update_option($type, $text);
                        admin_step('payment_edit_setting');
                        sm_admin(['ok_payment_edit_setting'], ['payment_option']);
                    } else {
                        sm_admin(['send_int']);
                    }
                }
            }
            break;
        case 'ch_set':
            $admin_data = json_decode($admin['data'], true);
            $ch_key = $admin_data['key'];
            $msgid  = $admin_data['msgid'];

            $ch_saved = false;
            $ch_saved_val = null;

            if ($ch_key === 'channel_main') {
                if (isset($forward_from_chat) && $for_type === 'channel') {
                    update_option('channel_main', $for_user_name);
                    $ch_saved = true;
                    $ch_saved_val = $for_user_name;
                } elseif ($text && str_starts_with(trim($text), '@')) {
                    $uname = ltrim(trim($text), '@');
                    $g = $bot->bot('GetChat', ['chat_id' => '@' . $uname]);
                    if (($g['result']['type'] ?? '') === 'channel') {
                        update_option('channel_main', $uname);
                        $ch_saved = true;
                        $ch_saved_val = $uname;
                    } else {
                        sm_admin(['error_channel_main']);
                    }
                } else {
                    sm_admin(['error_channel_main']);
                }
            } else {
                $text = convertnumber($text);
                if (isset($forward_from_chat) && $for_type === 'channel') {
                    @$check = $bot->check_join($numberId, $for_id);
                    if ($check === 'administrator') {
                        update_option($ch_key, $for_id);
                        $ch_saved = true;
                        $ch_saved_val = $for_id;
                    } else {
                        sm_admin(['error_channel_3']);
                    }
                } elseif (is_numeric($text)) {
                    # a group must be in the whitelist (the bot was added to it by an admin)
                    $guard = ($text[0] === '-') ? $bot->bot('GetChat', ['chat_id' => $text]) : null;
                    if ($guard && in_array($guard['result']['type'] ?? '', ['group', 'supergroup'], true) && !group_get($text)) {
                        sm_admin(['error_group_not_listed']);
                    } else {
                        update_option($ch_key, $text);
                        $ch_saved = true;
                        $ch_saved_val = $text;
                    }
                } else {
                    sm_admin(['error_channel_4']);
                }
            }
            if ($ch_saved) {

                $name = null;

                if ($ch_key == 'channel_main') {

                    $g = $bot->bot('GetChat', [
                        'chat_id' => '@' . $ch_saved_val
                    ]);

                    if (($g['result']['type'] ?? '') == 'channel') {
                        $name = $g['result']['title'];
                    }
                } else {

                    $g = $bot->bot('GetChat', [
                        'chat_id' => $ch_saved_val
                    ]);

                    $name = $g['result']['title'] ?? $g['result']['first_name'] ?? media_text('admin.unknown_chat_name');
                }

                admin_step('ch_idle');
                edk_admin(['remove'], $msgid);

                sm_admin(
                    ['ch_detail_text', $ch_key, $ch_saved_val, $name],
                    ['ch_detail_panel', $ch_key, true]
                );
            }
            break;

        case 'order_search':
            if (empty($access['main']['userinfo'])) {
                admin_step('none');
                break;
            }
            $main_buttons = [$key_admin['stats'], $key_admin['status'], $key_admin['sendall'], $key_admin['userinfo'], $key_admin['settings'], $key_admin['apis'], $key_admin['products'], $key_admin['payments'], $key_admin['channels'], $key_admin['referral'], $key_admin['text'], $key_admin['back_admin'], $key_admin['back_user'], $key['panel_admin'], '/panel', '/start'];
            if (in_array($text, $main_buttons, true)) {
                admin_step('none');
                admin_data(['data' => 'none']);
                require_once ROOTPATH . '/bot_file/admin/text.php';
                admin_text();
                break;
            }
            $search_text = trim((string) $text);
            if ($search_text === '') {
                break;
            }
            admin_data(['data[JSON]' => ['q' => $search_text]]);
            $orders_page = orders_list_page('s', 0, $search_text);
            sm_rich_admin(['orders_list', $orders_page, 's', $search_text], ['orders_list_kb', 's', $orders_page['page'], $orders_page['pages'], $orders_page['ids']]);
            break;
        case 'chround_input':
            $admin_data = json_decode($admin['data'], true) ?: [];
            $settings_menu = $media_admin->akeys('settings', in_array($fid, admins));
            $menu_labels = [];
            array_walk_recursive($settings_menu, function ($value, $name) use (&$menu_labels) {
                if ($name === 'text') {
                    $menu_labels[] = $value;
                }
            });
            if (in_array($text, $menu_labels, true)) {
                if (!empty($admin_data['prompt'])) {
                    $bot->delete_msg($fid, $admin_data['prompt']);
                }
                admin_data(['step' => 'settings', 'data' => 'none']);
                $GLOBALS['astep'] = 'settings';
                admin_steps();
                break;
            }
            $round = parse_amount($text, false);
            if ($round === null || $round > 1000000000) {
                sm_admin(['send_int']);
                break;
            }
            update_option('invoice_round', $round);
            update_option('invoice_round_on', $round > 0 ? '1' : '0');
            $bot->delete_msg($fid, $message_id);
            if (!empty($admin_data['prompt'])) {
                $bot->delete_msg($fid, $admin_data['prompt']);
            }
            admin_data(['step' => 'settings', 'data' => 'none']);
            invoice_round_panel(!empty($admin_data['msgid']) ? (int) $admin_data['msgid'] : null);
            break;
        case 'ch_lock_set':
            $admin_data = json_decode($admin['data'], true);
            $msgid = $admin_data['msgid'];

            # a forwarded post, @username, t.me/username or the numeric id of a channel or group
            $ref = null;
            if (isset($forward_from_chat) && in_array($for_type, ['channel', 'supergroup'], true)) {
                $ref = $for_id;
            } elseif ($text !== null) {
                $input = trim($text);
                if (preg_match('~^(?:https?://)?t\.me/([A-Za-z][A-Za-z0-9_]{3,})/?$~i', $input, $m) || preg_match('~^@([A-Za-z][A-Za-z0-9_]{3,})$~', $input, $m)) {
                    $ref = '@' . $m[1];
                } elseif (preg_match('~^-\d+$~', convertnumber($input))) {
                    $ref = convertnumber($input);
                }
            }

            if ($ref === null) {
                sm_admin(['error_lock_input']);
                break;
            }
            $candidate = lock_candidate($ref);
            if (!$candidate['ok']) {
                sm_admin([$candidate['error']]);
                break;
            }
            lock_continue($candidate, $msgid);
            break;
        case 'ch_lock_link':
            # the invite link of a private chat sent by hand (the bot can also make one with the button)
            $admin_data = json_decode($admin['data'], true);
            $link = trim((string) $text);
            if (!empty($admin_data['chat']['id']) && preg_match('~^https://t\.me/(\+[A-Za-z0-9_-]{10,}|joinchat/[A-Za-z0-9_-]{10,})$~', $link)) {
                $admin_data['link'] = $link;
                admin_data(['data[JSON]' => $admin_data]);
                sm_admin(['ch_lock_link_confirm', $admin_data['chat']['title'], $link], ['ch_lock_link_confirm_kb']);
            } else {
                sm_admin(['error_lock_link']);
            }
            break;
        case 'ch_idle':
            if ($text == $key_admin['back_admin_before'] || $text == $key_admin['back_admin']) {
                admin_data(['step' => 'none', 'data' => 'none']);
                user_set_step('admin');
                sm_admin(['start_panel'], ['home', $access]);
            }
            break;
        case 'text':
            if (in_array($text, array_values($key_admin['text_key']))) {
                $str = array_search($text, $key_admin['text_key']);
                admin_data(['step' => 'edit_text', 'data[JSON]' => ['en' => $str, 'fa' => $text]]);
                admin_show_current(get_option($str, ''));
                if (in_array($str, ['faq_text', 'rules_text'], true)) {
                    # optional texts: the button shows in the user menu only while a text is set; 0 deletes it
                    sm_admin(['edit_text_opt', $text, $str], ['back_panel']);
                } else {
                    sm_admin(['edit_text_1', $text], ['back_panel']);
                }
            } else {
                sm_admin(['error_text_1']);
            }
            break;
        case 'edit_text':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('text');
                sm_admin(['text_1'], ['text_key']);
            } else {
                $admin_data = json_decode($admin['data'], 1);
                $value = admin_html_input();
                if (in_array($admin_data['en'], ['faq_text', 'rules_text'], true)) {
                    if ($value === '') {
                        sm_admin(['send_int']);
                        break;
                    }
                    if (mb_strlen($value) > 3800) {
                        sm_admin(['edit_text_opt_long']);
                        break;
                    }
                    if ($value !== '0' && !admin_html_preview($value)) {
                        break;
                    }
                    update_option($admin_data['en'], $value === '0' ? '' : $value);
                    admin_step('text');
                    sm_admin([$value === '0' ? 'edit_text_opt_deleted' : 'edit_text_opt_ok', $admin_data['fa']], ['text_key']);
                    break;
                }
                if (!admin_html_preview($value)) {
                    break;
                }
                update_option($admin_data['en'], $value);
                admin_step('text');
                sm_admin(['ok_edit_text', $admin_data['fa']], ['text_key']);
            }
            break;
        case 'referral':
            $str = $text === 'پورسانت شارژ 💰' ? 'gift_payment_charge_percent' : array_search($text, $key_admin['referral_key'], true);
            if ($str !== false) {
                admin_data(['step' => 'edit_referral', 'data[JSON]' => ['en' => $str, 'fa' => $text]]);

                switch ($str) {
                    case 'baner_tx':
                        admin_show_current(get_option($str, ''));
                        sm_admin(['edit_gift_1'], ['back_panel']);
                        break;
                    case 'baner_photo':
                        $bot->bot('sendphoto', [
                            'chat_id' => $fid,
                            'photo' => new CURLFile(ROOTPATH . "/baner.jpg"),
                        ]);
                        sm_admin(['edit_gift_2'], ['back_panel']);
                        break;
                    case 'gift_payment_charge_percent':
                    case 'gift_order_percent':
                        sm_admin(['edit_gift_3', nformat(referral_commission_option($str), 10) . '٪'], ['back_panel']);
                        break;
                    case 'gift_payment_charge_max':
                    case 'gift_order_max':
                        sm_admin(['edit_gift_max', $text, referral_commission_option($str)], ['back_panel']);
                        break;
                    case 'gift_referral':
                    case 'gift_start':
                    case 'min_payment_gift':
                    case 'min_move_gift':
                        sm_admin(['edit_gift_3', nformat(get_option($str, 0)) . ' تومان'], ['back_panel']);
                        break;
                }
            } else {
                sm_admin(['error_referral_1']);
            }
            break;
        case 'edit_referral':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('referral');
                sm_admin(['referral_1'], ['referral_key']);
            } else {
                $admin_data = json_decode($admin['data'], 1);
                $type = $admin_data['en'];
                switch ($type) {
                    case 'baner_tx':
                        # caption of the banner photo (Telegram: 1024 characters, the invite link is added after it)
                        $value = admin_html_input();
                        if (mb_strlen(strip_tags($value)) > 950) {
                            sm_admin(['baner_tx_long']);
                            break;
                        }
                        if (!admin_html_preview($value)) {
                            break;
                        }
                        update_option($admin_data['en'], $value);
                        admin_step('referral');
                        sm_admin(['ok_edit_gift'], ['referral_key']);
                        break;
                    case 'baner_photo':
                        if (isset($update['message']['photo'])) {
                            $photo = $update['message']['photo'];
                            $file = end($photo)['file_id'];
                            $get = $bot->bot('getfile', ['file_id' => $file]);
                            if ($get['ok']) {
                                $patch = $get['result']['file_path'];
                                @unlink('baner.jpg');
                                file_put_contents(ROOTPATH . '/baner.jpg', curl_get('https://api.telegram.org/file/bot' . Token . '/' . $patch));
                                admin_step('referral');
                                sm_admin(['ok_edit_gift'], ['referral_key']);
                            }
                        }
                        break;
                    case 'gift_payment':
                    case 'gift_payment_max':
                        admin_step('referral');
                        sm_admin(['referral_1'], ['referral_key']);
                        break;
                    case 'gift_referral':
                    case 'gift_payment_charge_percent':
                    case 'gift_payment_charge_max':
                    case 'gift_order_percent':
                    case 'gift_order_max':
                    case 'gift_start':
                    case 'min_payment_gift':
                    case 'min_move_gift':
                        $text = parse_amount($text);
                        if ($text !== null and $text >= 0) {
                            update_option($admin_data['en'], $text);
                            admin_step('referral');
                            sm_admin(['ok_edit_gift'], ['referral_key']);
                        } else {
                            sm_admin(['send_int']);
                        }
                        break;
                }
            }
            break;
        case 'products':
            switch ($text) {
                case $key_admin['add_product']:
                    admin_step('add_product');
                    sm_admin(['add_product_1'], ['type_add_product']);
                    break;
                case $key_admin['edit_product']:
                    $result = get_category(['offset' => 0, 'status' => 1], null);
                    if ($result) {
                        $c = $db->count('categories', ['category_id' => null]);
                        $admin_data = ['offset_main' => 0];
                        admin_data(['step' => 'edit_1', 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_shop_1'], ['category_select_panel', $result, $c, null, 0]);
                    } else {
                        sm_admin(['edit_shop_error_1']);
                    }

                    break;
                case $key_admin['delete_product']:
                    admin_step('delete_all');
                    sm_admin(['type_of_delete'], ['type_of_delete']);
                    break;
                case $key_admin['update_product']:
                    admin_show_update_suppliers();
                    break;
                case $key_admin['status_product']:
                    $result = get_category(['inline', 'offset' => 0, 'status' => 1, 'limit' => status_panel_page_size('category')], null);
                    if ($result) {
                        $c = $db->count('categories', ['category_id' => null]);
                        sm_admin(['product_status'], ['category_status', $result, $c, 0, 0]);
                    } else {
                        sm_admin(['product_status_error_1']);
                    }

                    break;
                case $key_admin['display_product']:
                    sm_admin(['display_product'], ['display_products']);
                    break;
                case $key_admin['patterns']:
                    admin_step('patterns');
                    sm_admin(['patterns_1'], ['patterns_panel']);
                    break;
            }
            break;
        case 'display_product_1':
            $admin_data = json_decode($admin['data'], true);
            $type = $admin_data['type'];
            $option = ['product' => 'display_products', 'under' => 'display_sub_category', 'category' => 'display_category'][substr($type, strpos($type, '_') + 1)] ?? null;
            if ($option === null) {
                break;
            }
            $display = json_decode($settings[$option], true);
            if (str_starts_with($type, 'row_')) {
                # buttons per row: 1-8 each, at most 20 rows
                $rows = parse_rows($text);
                if (!$rows) {
                    sm_admin(['error_display_rows']);
                    break;
                }
                $display['row'] = $rows;
            } else {
                $max = $option === 'display_products' ? PRODUCT_PAGE_MAX : STATUS_PAGE_MAX;
                $page = parse_page_size($text, $max);
                if ($page === null) {
                    sm_admin(['error_display_page', $max]);
                    break;
                }
                $display['page'] = $page;
            }
            update_option($option, js($display));
            admin_step('products');
            $bot->delete_msg($fid, $message_id);
            edt_admin(['display_product'], ['display_products', true], $admin_data['msgid']);
            break;


        case 'custom_sort_row':
            $admin_data = json_decode($admin['data'], true) ?: [];
            $csort = $admin_data['csort'] ?? null;
            if (!$csort) {
                admin_step('products');
                sm_admin(['products_1'], ['products_panel']);
                break;
            }

            $text = convertnumber($text);
            if ($text != $key_admin['back_admin_before']) {
                if (trim($text) === '0') {
                    set_category_setting($csort['id'], 'row', null);
                } else {
                    $rows = parse_rows($text);
                    if (!$rows) {
                        sm_admin(['custom_sort_row_error']);
                        break;
                    }
                    set_category_setting($csort['id'], 'row', js($rows));
                }

                $panel = custom_sort_panel($csort['id']);
                if ($panel) {
                    edt_admin($panel['text'], $panel['keyboard'], $csort['msgid']);
                }
                $bot->delete_msg($fid, $message_id);
            }

            if ($csort['prompt']) {
                $bot->delete_msg($fid, $csort['prompt']);
            }
            unset($admin_data['csort']);
            admin_data(['step' => $csort['step'], 'data[JSON]' => $admin_data]);
            break;

        case 'add_product':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('products');
                sm_admin(['products_1'], ['products_panel']);
            } else {
                if (in_array($text, array_values($key_admin['product_type']))) {
                    $str = array_search($text, $key_admin['product_type']);
                    switch ($str) {
                        case 'category':
                            $admin_data = ['type' => $str];
                            admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                            sm_admin(['category_add_1'], ['back_panel']);
                            break;
                        case 'sub_category':
                            $result = get_category(['offset' => 0, 'status' => 1], 0);
                            if ($result) {
                                $admin_data = ['offset' => 0, 'type' => $str];
                                $c = $db->count('categories', 'id', ['category_id' => null]);
                                admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                                sm_admin(['sub_category_add_1'], ['category_select_panel', $result, $c, null, 0]);
                            } else {

                                sm_admin(['edit_shop_error_2']);
                            }
                            break;
                        case 'product':
                            $result = get_category(['offset' => 0, 'status' => 1], 0);
                            if ($result) {
                                $admin_data = ['offset_main' => 0, 'type' => $str];
                                $c = $db->count('categories', 'id', ['category_id' => null]);
                                admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                                sm_admin(['product_add_1'], ['category_select_panel', $result, $c, null, 0]);
                            } else {
                                sm_admin(['edit_shop_error_2']);
                            }
                            break;
                    }
                }
            }
            break;
        case 'add_product_2':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_step('add_product');
                sm_admin(['add_product_1'], ['type_add_product']);
            } else {
                $text = trim_catalog_name($text);
                switch ($admin_data['type']) {
                    case 'category':
                        $name = catalog_name($text);
                        if ($name === '') {
                            sm_admin(['catalog_name_required']);
                            break;
                        }
                        $text_en = js($name);

                        if (!catalog_by_name('categories', $name, [], 'id')) {
                            $ordering = (int) $db->max('categories', 'ordering', ['category_id' => null]);
                            $ordering += 1;
                            $in_data = [
                                'name' => $text_en,
                                'category_id' => null,
                                'status' => 1,
                                'ordering' => $ordering,
                            ];
                            $db->insert('categories', $in_data);
                            admin_data(['step' => 'add_product_2', 'data[JSON]' => ['type' => $admin_data['type']]]);
                            sm_admin(['category_add_2'], ['back_panel']);
                        } else {
                            sm_admin(['category_add_error_1']);
                        }
                        break;
                    case 'sub_category':
                        if ($text == $key_admin['next_page'] or $text == $key_admin['prev_page']) {

                            $displaySettings = json_decode($settings['display_category'], true);
                            $now = $admin_data['offset'];

                            if ($text == $key_admin['next_page']) {
                                $str = $now + $displaySettings['page'];
                            } else {
                                $str = $now - $displaySettings['page'];
                            }

                            $result = get_category(['offset' => $str, 'status' => 1], 0);
                            if ($result) {
                                $c = $db->count('categories', 'id', ['category_id' => null]);
                                $admin_data['offset'] = $str;
                                admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                                sm_admin(['sub_category_add_1'], ['category_select_panel', $result, $c, null, $str]);
                            } else {
                                sm_admin(['category_add_error_2']);
                            }
                        } else {
                            $get = catalog_by_name('categories', $text, ['category_id' => null], 'id');
                            if ($get) {
                                if ($db->has('products', ['category_id' => $get])) {
                                    sm_admin(['category_add_error_3']);
                                } else {
                                    $admin_data['category_id'] = $get;
                                    admin_data(['step' => 'add_product_3', 'data[JSON]' => $admin_data]);
                                    sm_admin(['sub_category_add_2'], ['back_panel']);
                                }
                            } else {
                                sm_admin(['category_add_error_4']);
                            }
                        }
                        break;
                    case 'product':
                        if ($text == $key_admin['next_page'] or $text == $key_admin['prev_page']) {

                            $displaySettings = json_decode($settings['display_category'], true);
                            $now = $admin_data['offset_main'];

                            if ($text == $key_admin['next_page']) {
                                $str = $now + $displaySettings['page'];
                            } else {
                                $str = $now - $displaySettings['page'];
                            }

                            $result = get_category(['offset' => $str, 'status' => 1], 0);
                            if ($result) {
                                $c = $db->count('categories', 'id', ['category_id' => null]);
                                $admin_data['offset_main'] = $str;
                                admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                                sm_admin(['product_add_1'], ['category_select_panel', $result, $c, null, $str]);
                            } else {
                                sm_admin(['category_add_error_5']);
                            }
                        } else {
                            $get = catalog_by_name('categories', $text, ['category_id' => null], 'id');
                            if ($get) {
                                $result = get_category(['offset' => 0, 'status' => 1], $get);
                                if ($result) {
                                    $c = $db->count('categories', 'id', ['category_id' => $get]);
                                    $admin_data['category_id'] = $get;
                                    $admin_data['offset_under'] = 0;
                                    admin_data(['step' => 'add_product_3', 'data[JSON]' => $admin_data]);
                                    sm_admin(['product_add_2'], ['category_select_panel', $result, $c, $get, 0]);
                                } else {
                                    $admin_data['category_id'] = $get;
                                    $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                                    sm_admin(['product_add_3'], ['product_add_api', $result]);
                                    admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);
                                }
                            } else {
                                sm_admin(['category_add_error_4']);
                            }
                        }
                        break;
                }
            }
            break;
        case 'add_product_3':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                switch ($admin_data['type']) {
                    case 'sub_category':
                        $str = $admin_data['offset'];
                        $result = get_category(['offset' => $str, 'status' => 1], 0);
                        if ($result) {
                            $c = $db->count('categories', 'id', ['category_id' => null]);
                            $admin_data['offset'] = $str;
                            admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                            sm_admin(['sub_category_add_1'], ['category_select_panel', $result, $c, null, $str]);
                        } else {
                            sm_admin(['category_add_error_2']);
                        }
                        break;
                    case 'product':
                        $current_category = $db->get('categories', ['category_id'], ['id' => $admin_data['category_id']]);

                        if ($current_category && $current_category['category_id'] !== null) {
                            $result = get_category(['offset' => 0, 'status' => 1], $current_category['category_id']);

                            $c = $db->count('categories', 'id', ['category_id' => $current_category['category_id']]);
                            admin_data(['step' => 'add_product_3', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_2'], ['category_select_panel', $result, $c, $current_category['category_id'], 0]);
                        } else {
                            $result = get_category(['offset' => 0, 'status' => 1], 0);
                            $c = $db->count('categories', 'id', ['category_id' => null]);
                            admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_1'], ['category_select_panel', $result, $c, null, 0]);
                        }
                        break;
                }
            } else {
                $text = trim_catalog_name($text);
                switch ($admin_data['type']) {
                    case 'sub_category':
                        $name = catalog_name($text);
                        if ($name === '') {
                            sm_admin(['catalog_name_required']);
                            break;
                        }
                        $text_en = js($name);
                        if (!catalog_by_name('categories', $name, ['category_id' => $admin_data['category_id']], 'id')) {
                            $ordering = (int) $db->max('categories', 'ordering', ['category_id' => $admin_data['category_id']]);
                            $ordering += 1;
                            $in_data = [
                                'name' => $text_en,
                                'category_id' => $admin_data['category_id'],
                                'status' => 1,
                                'ordering' => $ordering,
                            ];
                            $db->insert('categories', $in_data);
                            admin_data(['step' => 'add_product_3']);
                            sm_admin(['sub_category_add_3'], ['back_panel']);
                        } else {
                            sm_admin(['category_add_error_1']);
                        }
                        break;
                    case 'product':
                        $get = catalog_by_name('categories', $text, ['category_id' => $admin_data['category_id']], 'id');
                        if ($get) {

                            $admin_data['category_id'] = $get;

                            $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                            admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_3'], ['product_add_api', $result]);
                        } else {
                            sm_admin(['category_add_error_4']);
                        }
                        break;
                }
            }
            break;
        case 'add_product_4':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                $category_id = $admin_data['category_id'];

                $current_category = $db->get('categories', ['category_id'], ['id' => $category_id]);

                if ($current_category && $current_category['category_id'] !== null) {
                    $result = get_category(['offset' => 0, 'status' => 1], $current_category['category_id']);
                    $c = $db->count('categories', 'id', ['category_id' => $current_category['category_id']]);
                    admin_data(['step' => 'add_product_3', 'data[JSON]' => $admin_data]);
                    sm_admin(['product_add_2'], ['category_select_panel', $result, $c, $current_category['category_id'], 0]);
                } else {
                    $result = get_category(['offset' => 0, 'status' => 1], 0);
                    $c = $db->count('categories', 'id', ['category_id' => null]);
                    admin_data(['step' => 'add_product_2', 'data[JSON]' => $admin_data]);
                    sm_admin(['product_add_1'], ['category_select_panel', $result, $c, null, 0]);
                }
            } else {
                switch ($admin_data['type']) {
                    case 'product':
                        if ($text == $key_admin['no_api']) {
                            $admin_data['api'] = 0;
                            admin_data(['step' => 'add_product_5', 'data[JSON]' => $admin_data]);
                            sm_admin(['product_add_4', 0], ['back_panel']);
                        } else {
                            $result_api = $db->get('apis', '*', ['name' => js($text)]);
                            if ($result_api) {
                                if ($result_api['smart_panel']) {
                                    $admin_data['api'] = $result_api['id'];
                                    admin_data(['step' => 'add_product_5', 'data[JSON]' => $admin_data]);
                                    sm_admin(['product_add_4', 1], ['back_panel']);
                                } else {
                                    $admin_data['api'] = $result_api['id'];
                                    admin_data(['step' => 'add_product_5', 'data[JSON]' => $admin_data]);
                                    sm_admin(['product_add_4', 2], ['back_panel']);
                                }
                            } else {
                                sm_admin(['product_add_bot_key']);
                            }
                        }
                        break;
                }
            }
            break;
        case 'add_product_5':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {

                $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);
                sm_admin(['product_add_3'], ['product_add_api', $result]);
            } else {
                $text = convertnumber($text);
                $explode = explode("\n", $text);
                if ($admin_data['api'] == 0) {
                    if (count($explode) == 4 || count($explode) == 5) {
                        $name_product = catalog_name($explode[0]);
                        $name_en = json_encode($name_product);
                        $price = parse_amount(trim($explode[1]));
                        $min = trim($explode[2]);
                        $max = trim($explode[3]);
                        $price_usd = isset($explode[4]) ? trim($explode[4]) : null;
                        $usd_ok = ($price_usd === null) || (parse_amount($price_usd) !== null);

                        if ($name_product === '') {
                            sm_admin(['catalog_name_required']);
                            break;
                        }
                        if (mb_strlen($name_product) <= 130) {
                            if (is_numeric($price) and is_numeric($min) and is_numeric($max) and $min > 0 and $max > 0 and $usd_ok) {
                                $btn = $db->get('categories', '*', ['id' => $admin_data['category_id']]);
                                if (!catalog_by_name('products', $name_product, ['category_id' => $btn['id']], 'id')) {
                                    $pending = [
                                        'name' => $name_en,
                                        'price' => $price,
                                        'price_usd' => $price_usd !== null ? (float) $price_usd : 0,
                                        'is_usd' => $price_usd !== null ? 1 : 0,
                                        'min' => $min,
                                        'max' => $max,
                                        'info' => null,
                                        'api' => 'noapi',
                                        'service' => 0,
                                        'category_id' => $btn['id'],
                                        'type' => 'default',
                                        'next' => 'type',
                                        'next_variant' => 0,
                                    ];
                                    $admin_data['pending'] = $pending;
                                    unset($admin_data['supplier_rate']);
                                    ask_product_cost($admin_data, false);
                                } else {
                                    sm_admin(['product_add_error_2']);
                                }
                            } else {
                                sm_admin(['product_add_error_3']);
                            }
                        } else {
                            sm_admin(['product_add_error_4']);
                        }
                    } else {
                        sm_admin(['product_add_error_5']);
                    }
                } else {
                    $result_api = $db->get('apis', '*', ['id' => $admin_data['api']]);
                    if ($result_api) {
                        if ($result_api['smart_panel']) {
                            if (count($explode) >= 2 and count($explode) <= 6) {
                                $id = trim($explode['0']);
                                $price = parse_amount(trim($explode['1']));

                                $result_service = $api->services($result_api);
                                if ($result_service['result']) {
                                    $info_product = null;
                                    foreach ($result_service['data'] as $service) {
                                        if ($service['service'] == $id) {
                                            $info_product = $service;
                                            break;
                                        }
                                    }
                                    if ($info_product === null) {
                                        sm_admin(['product_supplier_service_missing']);
                                        break;
                                    }
                                    if (isset($explode['2'])) {
                                        $name_product = catalog_name($explode['2']);
                                    } else {
                                        $name_product = catalog_name($info_product['name']);
                                    }
                                    if ($name_product === '') {
                                        sm_admin(['catalog_name_required']);
                                        break;
                                    }
                                    if (mb_strlen($name_product) <= 130) {

                                        if (isset($explode['3']) && isset($explode['4'])) {
                                            $min = $explode['3'];
                                            $max = $explode['4'];
                                        } else {
                                            $min = $info_product['min'];
                                            $max = $info_product['max'];
                                        }
                                        $price_usd = isset($explode['5']) ? trim($explode['5']) : null;
                                        $usd_ok = ($price_usd === null) || (parse_amount($price_usd) !== null);

                                        if ($min && $max) {
                                            if (is_numeric($price) and $min > 0 and $max > 0 and $usd_ok) {
                                                $btn = $db->get('categories', '*', ['id' => $admin_data['category_id']]);
                                                $name_en = js($name_product);
                                                if (!catalog_by_name('products', $name_product, ['category_id' => $btn['id']], 'id')) {
                                                    $pending = [
                                                        'name' => $name_en,
                                                        'price' => $price,
                                                        'price_usd' => $price_usd !== null ? (float) $price_usd : 0,
                                                        'is_usd' => $price_usd !== null ? 1 : 0,
                                                        'min' => $min,
                                                        'max' => $max,
                                                        'info' => null,
                                                        'api' => $result_api['name'],
                                                        'service' => $id,
                                                        'category_id' => $btn['id'],
                                                        'type' => supplier_product_type($info_product),
                                                        'next' => 'desc',
                                                        'next_variant' => 1,
                                                    ];
                                                    $admin_data['pending'] = $pending;
                                                    $admin_data['supplier_rate'] = $info_product['rate'] ?? null;
                                                    ask_product_cost($admin_data, true);
                                                } else {
                                                    sm_admin(['product_add_error_2']);
                                                }
                                            } else {
                                                sm_admin(['product_add_error_3']);
                                            }
                                        } else {
                                            sm_admin(['product_add_error_6']);
                                        }
                                    } else {
                                        sm_admin(['product_add_error_4']);
                                    }
                                } else {
                                    sm_admin(['product_add_error_7']);
                                }
                            } else {
                                sm_admin(['product_add_error_8']);
                            }
                        } else {
                            if (count($explode) == 5 || count($explode) == 6) {
                                $name_product = catalog_name($explode[0]);
                                $name_en = js($name_product);
                                $price = parse_amount(trim($explode[2]));
                                $id = trim($explode[1]);
                                $min = trim($explode[3]);
                                $max = trim($explode[4]);
                                $price_usd = isset($explode[5]) ? trim($explode[5]) : null;
                                $usd_ok = ($price_usd === null) || (parse_amount($price_usd) !== null);

                                if ($name_product === '') {
                                    sm_admin(['catalog_name_required']);
                                    break;
                                }
                                if (mb_strlen($name_product) <= 130) {
                                    $btn = $db->get('categories', '*', ['id' => $admin_data['category_id']]);
                                    if (!catalog_by_name('products', $name_product, ['category_id' => $btn['id']], 'id')) {

                                        if (is_numeric($price) and is_numeric($min) and is_numeric($max) and $min > 0 and $max > 0 and $usd_ok) {

                                            $pending = [
                                                'name' => $name_en,
                                                'price' => $price,
                                                'price_usd' => $price_usd !== null ? (float) $price_usd : 0,
                                                'is_usd' => $price_usd !== null ? 1 : 0,
                                                'min' => $min,
                                                'max' => $max,
                                                'info' => null,
                                                'api' => $result_api['name'],
                                                'service' => $id,
                                                'category_id' => $btn['id'],
                                                'next' => 'desc',
                                                'next_variant' => 0,
                                            ];
                                            $admin_data['pending'] = $pending;
                                            unset($admin_data['supplier_rate']);
                                            ask_product_cost($admin_data, true);
                                        } else {
                                            sm_admin(['product_add_error_3']);
                                        }
                                    } else {
                                        sm_admin(['product_add_error_2']);
                                    }
                                } else {
                                    sm_admin(['product_add_error_4']);
                                }
                            } else {
                                sm_admin(['product_add_error_8']);
                            }
                        }
                    } else {
                        sm_admin(['product_add_error_9']);
                    }
                }
            }
            break;
        case 'add_product_cost_unit':
        case 'add_product_cost_amount':
            check_allow('products');
            $draft = json_decode($admin['data'], true);
            $supplier = ($draft['pending']['api'] ?? 'noapi') !== 'noapi';
            if ($text === $key_admin['back_admin_before']) {
                if ($astep === 'add_product_cost_amount' && (!$supplier || supplier_price_currency((int) $draft['api']) === null)) {
                    ask_product_cost($draft, $supplier);
                } else {
                    unset($draft['pending'], $draft['supplier_rate'], $draft['purchase_unit']);
                    admin_data(['step' => 'add_product_5', 'data[JSON]' => $draft]);
                    $variant = $supplier ? (!empty($db->get('apis', 'smart_panel', ['id' => $draft['api']])) ? 1 : 2) : 0;
                    sm_admin(['product_add_4', $variant], ['back_panel']);
                }
                break;
            }
            if ($supplier && supplier_price_currency((int) $draft['api']) === 'usd') {
                ask_product_cost($draft, true);
                break;
            }
            if (!$supplier && $text === $key_admin['product_skip_cost']) {
                show_product_purchase_preview($draft);
                break;
            }

            $usd_rate = get_option('usd_rate', 0);
            if ($astep === 'add_product_cost_unit') {
                $unit = array_search($text, product_cost_currencies($supplier), true);
                if ($unit === false) {
                    sm_admin([$supplier ? 'product_supplier_cost_unit' : 'product_manual_cost_unit'], ['product_cost_unit', $supplier]);
                    break;
                }
                if ($unit === 'usd' && $usd_rate <= 0) {
                    sm_admin(['product_cost_missing_usd']);
                    break;
                }
                $cost = product_cost_values($draft['supplier_rate'] ?? null, $unit, $usd_rate);
                if ($cost === null) {
                    $draft['purchase_unit'] = $unit;
                    admin_data(['step' => 'add_product_cost_amount', 'data[JSON]' => $draft]);
                    sm_admin(['product_cost_amount', product_cost_currencies()[$unit]], ['back_panel']);
                    break;
                }
            } else {
                $unit = $draft['purchase_unit'];
                if ($unit === 'usd' && $usd_rate <= 0) {
                    sm_admin(['product_cost_missing_usd']);
                    break;
                }
                $cost = product_cost_values(parse_amount($text), $unit, $usd_rate);
                if ($cost === null) {
                    sm_admin(['product_cost_invalid']);
                    break;
                }
            }
            $draft['pending'] += $cost;
            unset($draft['supplier_rate'], $draft['purchase_unit']);
            show_product_purchase_preview($draft);
            break;
        case 'add_product_type':
            $admin_data = json_decode($admin['data'], 1);
            if ($text == $key_admin['back_admin_before']) {
                admin_step('add_product_5');
                $btn = $db->get('categories', '*', ['id' => $admin_data['category_id']]);
                $product = $db->get('products', '*', ['id' => $admin_data['id']]);
                sm_admin(['product_add_5', $btn['id'], json_decode($product['name'], true), $product['price'], $product['min'], $product['max']], ['skip_back_panel', 0]);
            } elseif (in_array($text, array_values($key_admin['product_service_type']))) {
                $service_type = array_search($text, $key_admin['product_service_type']);
                $db->update('products', ['type' => $service_type], ['id' => $admin_data['id']]);

                admin_data(['step' => 'add_product_6', 'data[JSON]' => $admin_data]);
                $btn = $db->get('categories', '*', ['id' => $admin_data['category_id']]);
                $product = $db->get('products', '*', ['id' => $admin_data['id']]);
                sm_admin(['product_add_5', $btn['id'], json_decode($product['name'], true), $product['price'], $product['min'], $product['max']], ['skip_back_panel', 0]);
            } else {
                sm_admin(['product_add_error_type']);
            }
            break;
        case 'add_product_6':
            $admin_data = json_decode($admin['data'], true);

            if ($text == $key_admin['skip_add_info']) {

                $result = $db->select('apis', 'name', ['LIMIT' => 95]);

                admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);
                sm_admin(['product_add_repeat'], ['product_add_api', $result]);
            } elseif ($text == $key_admin['api_add_info']) {

                $result_api = $db->get('apis', '*', ['id' => $admin_data['api']]);
                if ($result_api) {
                    if ($result_api['smart_panel']) {
                        $result_service = $api->services($result_api);
                        if ($result_service['result']) {
                            $id = $db->get('products', 'service', ['id' => $admin_data['id']]);
                            foreach ($result_service['data'] as $service) {
                                if ($service['service'] == $id) {
                                    $info_product = $service;
                                    break;
                                }
                            }
                            $desc = telegram_html(removeWhiteSpace($info_product['desc'] ?? ''));
                            $db->update('products', ['info' => $desc], ['id' => $admin_data['id']]);

                            $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                            admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);

                            sm_admin(['product_add_repeat_2', $desc], ['product_add_api', $result]);
                        } else {
                            sm_admin(['product_add_error_7']);
                        }
                    } else {
                        sm_admin(['product_add_error_10']);
                    }
                } else {
                    sm_admin(['product_add_error_9']);
                }
            } else {

                $info = admin_html_input();
                if (!admin_html_preview($info)) {
                    break;
                }
                $db->update('products', ['info' => $info], ['id' => $admin_data['id']]);

                $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                admin_data(['step' => 'add_product_4', 'data[JSON]' => $admin_data]);

                sm_admin(['product_add_repeat_2', null], ['product_add_api', $result]);
            }
            break;
        case 'edit_1':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_step('products');
                sm_admin(['products_1'], ['products_panel']);
            } else {
                if ($text == $key_admin['next_page'] or $text == $key_admin['prev_page']) {

                    $displaySettings = json_decode($settings['display_category'], true);
                    $now = $admin_data['offset_main'];

                    if ($text == $key_admin['next_page']) {
                        $str = $now + $displaySettings['page'];
                    } else {
                        $str = $now - $displaySettings['page'];
                    }

                    $result = get_category(['offset' => $str, 'status' => 1], null);
                    if ($result) {
                        $c = $db->count('categories', 'id', ['category_id' => null]);
                        $admin_data['offset_main'] = $str;
                        admin_data(['step' => 'edit_1', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_shop_1'], ['category_select_panel', $result, $c, null, $str]);
                    } else {
                        sm_admin(['edit_shop_error_2']);
                    }
                } else {
                    $result_categorys = catalog_by_name('categories', $text, ['category_id' => null]);
                    if ($result_categorys) {
                        sm_admin(['edit_category', getCategoryHierarchy($result_categorys['id'], true)], ['edit_category', 0, $result_categorys['id']]);

                        if ($db->has('categories', ['category_id' => $result_categorys['id']])) {
                            $result = get_category(['offset' => 0, 'status' => 1], $result_categorys['id']);
                            if ($result) {
                                $admin_data['offset_under'] = 0;
                                $admin_data['main_id'] = $result_categorys['id'];
                                $c = $db->count('categories', ['category_id' => $result_categorys['id']]);
                                admin_data(['step' => 'edit_2', 'data[JSON]' => $admin_data]);
                                sm_admin(['edit_shop_2'], ['category_select_panel', $result, $c, $result_categorys['id'], 0]);
                            } else {
                                sm_admin(['edit_shop_error_1']);
                            }
                        } else {
                            $result = get_products(['offset' => 0, 'status' => 1], $result_categorys['id']);
                            if ($result) {
                                $admin_data['offset_product'] = 0;
                                $admin_data['category'] = $result_categorys['id'];
                                $c = $db->count('products', ['category_id' => $result_categorys['id']]);

                                admin_data(['step' => 'edit_3', 'data[JSON]' => $admin_data]);

                                sm_admin(['edit_shop_3'], ['product_select_panel', $result, $c, $result_categorys['id'], 0]);
                            } else {
                                sm_admin(['edit_shop_error_0']);
                            }
                        }
                    } else {
                        sm_admin(['product_add_bot_key']);
                    }
                }
            }
            break;
        case 'edit_2':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                $result = get_category(['offset' => $admin_data['offset_main'], 'status' => 1], null);
                if ($result) {
                    $c = $db->count('categories', 'id', ['category_id' => null]);
                    admin_data(['step' => 'edit_1']);

                    sm_admin(['edit_shop_1'], ['category_select_panel', $result, $c, null, $admin_data['offset_main']]);
                } else {
                    sm_admin(['edit_shop_error_2']);
                }
            } else {
                if ($text == $key_admin['next_page'] or $text == $key_admin['prev_page']) {

                    $displaySettings = json_decode($settings['display_sub_category'], true);
                    $now = $admin_data['offset_under'];

                    if ($text == $key_admin['next_page']) {
                        $str = $now + $displaySettings['page'];
                    } else {
                        $str = $now - $displaySettings['page'];
                    }

                    $result = get_category(['offset' => $str, 'status' => 1], $admin_data['main_id']);
                    if ($result) {
                        $c = $db->count('categories', 'id', ['category_id' => $admin_data['main_id']]);
                        $admin_data['offset_under'] = $str;
                        admin_data(['step' => 'edit_2', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_shop_2'], ['category_select_panel', $result, $c, $admin_data['main_id'], $str]);
                    } else {
                        sm_admin(['edit_shop_error_2']);
                    }
                } else {
                    $result_categorys = catalog_by_name('categories', $text, ['category_id' => $admin_data['main_id']]);
                    if ($result_categorys) {
                        sm_admin(['edit_category', getCategoryHierarchy($result_categorys['id'], true)], ['edit_category', 0, $result_categorys['id']]);

                        $result = get_products(['offset' => 0, 'status' => 1], $result_categorys['id']);
                        if ($result) {
                            $admin_data['offset_product'] = 0;
                            $admin_data['category'] = $result_categorys['id'];
                            $c = $db->count('products', ['category_id' => $result_categorys['id']]);
                            admin_data(['step' => 'edit_3', 'data[JSON]' => $admin_data]);

                            sm_admin(['edit_shop_3'], ['product_select_panel', $result, $c, $result_categorys['id'], 0]);
                        } else {
                            sm_admin(['edit_shop_error_3']);
                        }
                    } else {
                        sm_admin(['product_add_bot_key']);
                    }
                }
            }
            break;
        case 'edit_3':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                $result_categorys = $db->get('categories', '*', ['id' => $admin_data['category']]);
                if ($result_categorys) {
                    if ($result_categorys['category_id'] == null) {

                        $result = get_category(['offset' => $admin_data['offset_main'], 'status' => 1], null);
                        if ($result) {
                            $c = $db->count('categories', 'id', ['category_id' => null]);
                            admin_data(['step' => 'edit_1']);

                            sm_admin(['edit_shop_1'], ['category_select_panel', $result, $c, null, $admin_data['offset_main']]);
                        } else {
                            sm_admin(['edit_shop_error_2']);
                        }
                    } else {
                        $result = get_category(['offset' => $admin_data['offset_under'], 'status' => 1], $result_categorys['category_id']);
                        if ($result) {
                            $c = $db->count('categories', 'id', ['category_id' => $result_categorys['category_id']]);
                            admin_data(['step' => 'edit_2']);

                            sm_admin(['edit_shop_2'], ['category_select_panel', $result, $c, $result_categorys['category_id'], $admin_data['offset_under']]);
                        } else {
                            sm_admin(['edit_shop_error_2']);
                        }
                    }
                } else {
                    sm_admin(['product_add_bot_key']);
                }
            } else {
                if ($text == $key_admin['next_page'] or $text == $key_admin['prev_page']) {

                    $displaySettings = json_decode($settings['display_products'], true);
                    $now = $admin_data['offset_product'];

                    if ($text == $key_admin['next_page']) {
                        $str = $now + $displaySettings['page'];
                    } else {
                        $str = $now - $displaySettings['page'];
                    }

                    $result = get_products(['offset' => $str, 'status' => 1], $admin_data['category']);
                    if ($result) {
                        $admin_data['offset_product'] = $str;
                        $c = $db->count('products', ['category_id' => $admin_data['category']]);
                        admin_data(['step' => 'edit_3', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_shop_3'], ['product_select_panel', $result, $c, $admin_data['category'], $str]);
                    } else {
                        sm_admin(['edit_shop_error_3']);
                    }
                } else {

                    $result_product = catalog_by_name('products', $text, ['category_id' => $admin_data['category']]);

                    if ($result_product) {
                        sm_admin(['edit_product', $text, getCategoryHierarchy($result_product['category_id'], true)], ['edit_category', 1, $result_product['id']]);
                    } else {
                        sm_admin(['product_add_bot_key']);
                    }
                }
            }
            break;
        case 'edit_info':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                if ($admin_data['type'] == 'product' && isset($admin_data['category'])) {
                    $result = get_products(['offset' => $admin_data['offset_product'] ?? 0, 'status' => 1], $admin_data['category']);
                    if ($result) {
                        $c = $db->count('products', ['category_id' => $admin_data['category']]);
                        admin_data(['step' => 'edit_3', 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_shop_3'], ['product_select_panel', $result, $c, $admin_data['category'], $admin_data['offset_product'] ?? 0]);
                    } else {
                        sm_admin(['edit_shop_error_3']);
                    }
                    break;
                }

                $result = get_category(['offset' => 0, 'status' => 1], null);
                if ($result) {
                    $c = $db->count('categories', ['category_id' => null]);
                    $admin_data = ['offset_main' => 0];
                    admin_data(['step' => 'edit_1', 'data[JSON]' => $admin_data]);
                    sm_admin(['edit_shop_1'], ['category_select_panel', $result, $c, null, 0]);
                } else {
                    sm_admin(['edit_shop_error_1']);
                }
            } else {
                $type = $admin_data['type'];

                switch ($text) {
                    case $key_admin['product_edit_option']['name']:
                        $admin_data['type_edit'] = 'name';
                        admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                        $current = $db->get($type == 'product' ? 'products' : 'categories', 'name', ['id' => $admin_data['id']]);
                        sm_admin(['edit_info', 'name', json_decode((string) $current, true), $type], ['back_panel']);
                        break;

                    case $key_admin['product_edit_option']['ordering']:
                        if ($type == 'product') {
                            $r  = $db->get('products', '*', ['id' => $admin_data['id']]);
                            $m  = (int) $db->min('products', 'ordering', ['category_id' => $r['category_id']]);
                            $m2 = (int) $db->max('products', 'ordering', ['category_id' => $r['category_id']]);
                        } else {
                            $r = $db->get('categories', '*', ['id' => $admin_data['id']]);
                            if ($r['category_id'] == null) {
                                $m = (int) $db->min('categories', 'ordering', ['category_id' => null]);
                                $m2 = (int) $db->max('categories', 'ordering', ['category_id' => null]);
                            } else {
                                $m  = (int) $db->min('categories', 'ordering', ['category_id' => $r['category_id']]);
                                $m2 = (int) $db->max('categories', 'ordering', ['category_id' => $r['category_id']]);
                            }
                        }

                        $admin_data['type_edit'] = 'ordering';
                        admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_info', 'ordering', $m, $m2, $r['ordering'], $type], ['back_panel']);
                        break;

                    case $key_admin['product_edit_option']['delete']:
                        $admin_data['type_edit'] = 'delete';
                        admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                        sm_admin(['edit_info', 'delete', $type, 0], ['ok_admin_panel']);
                        break;

                    case $key_admin['product_edit_option']['sort']:
                        if ($type != 'product') {
                            $panel = custom_sort_panel($admin_data['id']);
                            if ($panel) {
                                sm_admin($panel['text'], $panel['keyboard']);
                            } else {
                                sm_admin(['edit_shop_error_2']);
                            }
                        }
                        break;

                    case $key_admin['product_edit_option']['pattern']:
                        check_allow('products');
                        $is_product = $type === 'product';
                        $target = $db->get($is_product ? 'products' : 'categories', '*', ['id' => $admin_data['id']]);
                        if (!$target) {
                            sm_admin(['pattern_missing']);
                            break;
                        }
                        $inherited = category_link_pattern($target['category_id']);
                        if ($inherited) {
                            sm_admin(['pattern_inherited', link_pattern_label($inherited)]);
                            break;
                        }
                        $patterns = link_pattern_names();
                        $admin_data['type_edit'] = 'pattern';
                        admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                        if ($is_product) {
                            $current = link_pattern_label(product_link_pattern($target));
                            sm_admin(['pattern_select_product', $current], ['pattern_select_panel', $patterns]);
                        } else {
                            $current = category_link_pattern($target['id']);
                            $patterns[] = $key_admin['pattern_clear_category'];
                            sm_admin(['pattern_select_category', $current ? link_pattern_label($current) : null], ['pattern_select_panel', $patterns]);
                        }
                        break;

                    default:
                        if ($type == 'product') {
                            $r_prod = $db->get('products', '*', ['id' => $admin_data['id']]);
                            switch ($text) {
                                case $key_admin['product_edit_option']['price']:
                                    $admin_data['type_edit'] = 'price';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'price', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['price_usd']:
                                    $admin_data['type_edit'] = 'price_usd';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'price_usd', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['cost']:
                                    $admin_data['type_edit'] = 'cost_unit';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'cost_unit', $r_prod], ['product_cost_unit', true]);
                                    break;
                                case $key_admin['product_edit_option']['min']:
                                    $admin_data['type_edit'] = 'min';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'min', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['info']:
                                    $admin_data['type_edit'] = 'info';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    admin_show_current($r_prod['info'] ?? '');
                                    sm_admin(['edit_info', 'info', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['api']:
                                    $admin_data['type_edit'] = 'api';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);

                                    $result = $db->select('apis', 'name', ['LIMIT' => 95]);
                                    sm_admin(['edit_info', 'api', $r_prod], ['api_select_panel', $result, $r_prod['api'] !== 'noapi']);
                                    break;
                                case $key_admin['product_edit_option']['discount']:
                                    $admin_data['type_edit'] = 'discount';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'discount', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['confirm']:
                                    if ($r_prod['api'] === 'noapi') {
                                        break;
                                    }
                                    $admin_data['type_edit'] = 'confirm';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'confirm', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['service']:
                                    if ($r_prod['api'] === 'noapi') {
                                        break;
                                    }
                                    $admin_data['type_edit'] = 'service';
                                    $admin_data['service_api'] = $r_prod['api'];
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'service', $r_prod], ['back_panel']);
                                    break;
                                case $key_admin['product_edit_option']['type']:
                                    $admin_data['type_edit'] = 'type';
                                    admin_data(['step' => 'edit_info_2', 'data[JSON]' => $admin_data]);
                                    sm_admin(['edit_info', 'type', $r_prod], ['product_service_type_panel']);
                                    break;
                            }
                        }
                        break;
                }
            }
            break;
        case 'edit_info_2':
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                $type = $admin_data['type'];
                $id = $admin_data['id'];
                if ($admin_data['type_edit'] === 'cost_amount') {
                    $product = $db->get('products', '*', ['id' => $id]);
                    unset($admin_data['cost_unit']);
                    $admin_data['type_edit'] = 'cost_unit';
                    admin_data(['data[JSON]' => $admin_data]);
                    sm_admin(['edit_info', 'cost_unit', $product], ['product_cost_unit', true]);
                    break;
                }
                if ($admin_data['type_edit'] === 'api_service') {
                    $product = $db->get('products', '*', ['id' => $id]);
                    unset($admin_data['pending_api_id']);
                    $admin_data['type_edit'] = 'api';
                    admin_data(['data[JSON]' => $admin_data]);
                    $apis = $db->select('apis', 'name', ['LIMIT' => 95]);
                    sm_admin(['edit_info', 'api', $product], ['api_select_panel', $apis, $product['api'] !== 'noapi']);
                    break;
                }
                switch ($type) {
                    case 'category':
                    case 'under':
                        $result = $db->get('categories', '*', ['id' => $id]);
                        if ($result['category_id'] == null) {
                            admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'category', 'id' => $id]]);

                            $un = $db->has('categories', ['category_id' => $result['id']]);

                            sm_admin(['edit_category_info', $result, $un, false], ['update_info', 'category', $result['id']]);

                            sm_admin(['edit_products_panel'], ['edit_products_panel', 'category']);
                        } else {
                            admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'under', 'id' => $id]]);

                            sm_admin(['edit_under_info', $result, false], ['update_info', 'under', $result['id']]);

                            sm_admin(['edit_products_panel'], ['edit_products_panel', 'under']);
                        }
                        break;
                    case 'product':
                        $result = $db->get('products', '*', ['id' => $id]);

                        unset($admin_data['type_edit'], $admin_data['service_api']);
                        admin_data(['step' => 'edit_info', 'data[JSON]' => $admin_data]);

                        sm_admin(['edit_product_info', $result, false], ['update_info', 'product', $result['id'], $result['is_usd'] ?? 0, $result['is_pin'] ?? 0]);

                        sm_admin(['edit_products_panel'], ['edit_products_panel', 'product', $result['api']]);

                        break;
                }
            } else {
                $type_edit = $admin_data['type_edit'];
                $type = $admin_data['type'];
                $id = $admin_data['id'];
                $true = false;
                switch ($type_edit) {
                    case 'name':
                        $name_product = catalog_name($text);
                        if ($name_product === '') {
                            sm_admin(['catalog_name_required']);
                            break;
                        }
                        $name_en = js($name_product);
                        if ($type == 'product') {
                            if (strlen($name_product) <= 130) {
                                $product = $db->get('products', '*', ['id' => $id]);
                                if (!catalog_by_name('products', $name_product, ['category_id' => $product['category_id'], 'id[!]' => $id], 'id')) {

                                    $db->update('products', ['name' => $name_en], ['id' => $id]);
                                    $true = true;
                                } else {
                                    sm_admin(['error_edit_product_1']);
                                }
                            } else {
                                sm_admin(['error_edit_product_8']);
                            }
                        } else {
                            if (strlen($name_product) <= 130) {
                                $category = $db->get('categories', '*', ['id' => $id]);
                                if (!catalog_by_name('categories', $name_product, ['category_id' => $category['category_id'], 'id[!]' => $id], 'id')) {

                                    $db->update('categories', ['name' => $name_en], ['id' => $id]);
                                    $true = true;
                                } else {
                                    sm_admin(['error_edit_product_1']);
                                }
                            } else {
                                sm_admin(['error_edit_product_8']);
                            }
                        }

                        break;
                    case 'ordering':
                        $text = convertnumber($text);
                        if (is_numeric($text)) {
                            if ($type == 'product') {
                                $db->update('products', ['ordering' => $text], ['id' => $id]);
                            } else {
                                $db->update('categories', ['ordering' => $text], ['id' => $id]);
                            }
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_2']);
                        }
                        break;
                    case 'delete':
                        if ($text == $key_admin['ok_admin']) {
                            if ($type == 'product') {
                                $db->delete('products', ['id' => $id]);
                                delete_product_settings($id);
                                admin_step('products');
                                sm_admin(['ok_delete_products'], ['products_panel']);
                            } else {
                                if ($db->has('categories', ['category_id' => $id])) {

                                    $r2 = $db->select('categories', '*', ['category_id' => $id]);
                                    foreach ($r2 as $row) {
                                        $db->delete('products', ['category_id' => $row['id']]);
                                        $db->delete('categories', ['id' => $row['id']]);
                                    }
                                    $db->delete('categories', ['id' => $id]);
                                } else {
                                    $db->delete('products', ['category_id' => $id]);
                                    $db->delete('categories', ['id' => $id]);
                                }
                                cleanup_category_settings();
                                cleanup_product_settings();
                                admin_step('products');
                                sm_admin(['ok_delete_products'], ['products_panel']);
                            }
                        }
                        break;
                    case 'price':
                        $text = parse_amount($text);
                        if ($text !== null && $text > 0) {
                            $db->update('products', ['price' => $text], ['id' => $id]);
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_3']);
                        }
                        break;
                    case 'price_usd':
                        $usd_val = parse_amount($text);
                        if ($usd_val !== null && $usd_val >= 0) {
                            $db->update('products', ['price_usd' => $usd_val], ['id' => $id]);
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_3']);
                        }
                        break;
                    case 'cost_unit':
                        $currencies = product_cost_currencies();
                        $unit = array_search($text, $currencies, true);
                        if ($unit === false) {
                            sm_admin(['error_edit_product_5']);
                            break;
                        }
                        $admin_data['type_edit'] = 'cost_amount';
                        $admin_data['cost_unit'] = $unit;
                        admin_data(['data[JSON]' => $admin_data]);
                        sm_admin(['product_cost_amount', $currencies[$unit]], ['back_panel']);
                        break;
                    case 'cost_amount':
                        $amount = parse_amount($text);
                        $unit = $admin_data['cost_unit'];
                        $usd_rate = get_option('usd_rate', 0);
                        if ($amount !== null && $unit === 'usd' && $usd_rate <= 0) {
                            $cost = ['cost_amount' => $amount, 'cost_currency' => $unit, 'cost_price' => 0];
                        } else {
                            $cost = product_cost_values($amount, $unit, $usd_rate);
                        }
                        if ($cost === null) {
                            sm_admin(['product_cost_invalid']);
                            break;
                        }
                        $db->update('products', $cost, ['id' => $id]);
                        $true = true;
                        break;
                    case 'min':
                        $text = convertnumber($text);
                        $ex = array_map('trim', explode("\n", trim($text)));
                        if (count($ex) == 2 and ctype_digit($ex[0]) and ctype_digit($ex[1])) {
                            $min = (int) $ex[0];
                            $max = (int) $ex[1];
                            if ($min > 0 and $max >= $min) {
                                $db->update('products', ['min' => $min, 'max' => $max], ['id' => $id]);
                                $true = true;
                            } else {
                                sm_admin(['error_edit_product_9']);
                            }
                        } else {
                            sm_admin(['error_edit_product_4']);
                        }
                        break;
                    case 'info':
                        $info = admin_html_input();
                        if (!admin_html_preview($info)) {
                            break;
                        }
                        $db->update('products', ['info' => $info], ['id' => $id]);
                        $true = true;
                        break;
                    case 'pattern':
                        check_allow('products');
                        $status = assign_link_pattern($type, (int) $id, trim((string) $text));
                        $true = $status === 'ok';
                        if (!$true) {
                            sm_admin([$status]);
                        }
                        break;
                    case 'api':
                        if ($text === $key_admin['no_api']) {
                            $db->update('products', ['api' => 'noapi', 'service' => 0], ['id' => $id]);
                            $true = true;
                            break;
                        }
                        $supplier = $db->get('apis', ['id', 'name'], ['name' => js($text)]);
                        if (!$supplier) {
                            sm_admin(['error_edit_product_5']);
                            break;
                        }
                        $admin_data['type_edit'] = 'api_service';
                        $admin_data['pending_api_id'] = $supplier['id'];
                        admin_data(['data[JSON]' => $admin_data]);
                        sm_admin(['edit_product_api_service', $supplier['name']], ['back_panel']);
                        break;
                    case 'discount':
                        # whole percent (INT column)
                        $text = trim((string) convertnumber($text));
                        if (preg_match('/^[-+]?\d{1,3}$/', $text) and $text >= -100 and $text <= 100) {
                            $db->update('products', ['discount' => (int) $text], ['id' => $id]);
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_6']);
                        }
                        break;
                    case 'confirm':
                        $text = trim((string) convertnumber($text));
                        if (ctype_digit($text) and strlen($text) <= 9) {
                            $db->update('products', ['confirm' => (int) $text], ['id' => $id, 'api[!]' => 'noapi']);
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_7']);
                        }
                        break;
                    case 'service':
                    case 'api_service':
                        $service = (string) convertnumber(trim((string) $text), true);
                        if ($service === '' || mb_strlen($service) > 100) {
                            sm_admin(['error_edit_product_10']);
                            break;
                        }
                        if ($type_edit === 'api_service') {
                            if (preg_match('/\A0+\z|[\r\n]/', $service)) {
                                sm_admin(['error_edit_product_10']);
                                break;
                            }
                            $supplier = $db->get('apis', 'name', ['id' => $admin_data['pending_api_id']]);
                            if (!$supplier) {
                                sm_admin(['edit_product_api_missing']);
                                break;
                            }
                            $db->update('products', ['api' => $supplier, 'service' => $service], ['id' => $id]);
                        } else {
                            $where = isset($admin_data['service_api']) ? ['api' => $admin_data['service_api']] : ['api[!]' => 'noapi'];
                            $db->update('products', ['service' => $service], ['id' => $id] + $where);
                        }
                        $true = true;
                        break;
                    case 'type':
                        if (in_array($text, array_values($key_admin['product_service_type']))) {
                            $service_type = array_search($text, $key_admin['product_service_type']);
                            $db->update('products', ['type' => $service_type], ['id' => $id]);
                            $true = true;
                        } else {
                            sm_admin(['error_edit_product_type']);
                        }
                        break;
                }

                if ($true) {
                    switch ($type) {
                        case 'category':
                        case 'under':
                            $result = $db->get('categories', '*', ['id' => $id]);
                            if ($result['category_id'] == null) {
                                admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'category', 'id' => $id]]);

                                $un = $db->has('categories', ['category_id' => $result['id']]);

                                sm_admin(['edit_category_info', $result, $un, false], ['update_info', 'category', $result['id']]);

                                sm_admin(['edit_products_panel'], ['edit_products_panel', 'category']);
                            } else {
                                admin_data(['step' => 'edit_info', 'data[JSON]' => ['type' => 'under', 'id' => $id]]);

                                sm_admin(['edit_under_info', $result, false], ['update_info', 'under', $result['id']]);

                                sm_admin(['edit_products_panel'], ['edit_products_panel', 'under']);
                            }
                            break;
                        case 'product':
                            $result = $db->get('products', '*', ['id' => $id]);

                            $admin_data['type'] = 'product';
                            $admin_data['id'] = $id;
                            unset($admin_data['type_edit'], $admin_data['cost_unit'], $admin_data['pending_api_id'], $admin_data['service_api']);
                            admin_data(['step' => 'edit_info', 'data[JSON]' => $admin_data]);

                            sm_admin(['edit_product_info', $result, false], ['update_info', 'product', $result['id'], $result['is_usd'] ?? 0, $result['is_pin'] ?? 0]);

                            sm_admin(['edit_products_panel'], ['edit_products_panel', 'product', $result['api']]);

                            break;
                    }
                }
            }
            break;
        case 'update_api_1':
            check_allow('products');
            if ($text == $key_admin['back_admin_before']) {
                admin_step('products');
                sm_admin(['products_1'], ['products_panel']);
            } else {
                $get = $db->get('apis', ['id'], ['name' => js($text), 'smart_panel' => 1]);
                if ($get) {
                    admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $get['id']]]);
                    $r = sm_admin(['.'], ['back_panel_all'])['result']['message_id'];
                    $bot->delete_msg($fid, $r);
                    sm_admin(['update_api_2'], ['update_api_type_0']);
                }
            }
            break;
        case 'update_api_2':
            if ($text == $key_admin['back_admin_before']) {
                admin_show_update_suppliers();
            }
            break;
        case 'autoup_custom_iv':
            check_allow('products');
            $admin_data = json_decode($admin['data'], true);
            if ($text == $key_admin['back_admin_before']) {
                admin_update_api_cancel_input($astep, $admin_data);
                break;
            }
            $minutes = parse_amount($text, false);
            if ($minutes !== null && $minutes >= 60 && $minutes <= 43200) {
                $user_msg = $message_id;
                $GLOBALS['message_id'] = $admin_data['msgid1'];
                auto_update_save_interval((int) $minutes);
                $bot->delete_msg($fid, $user_msg);
                $bot->delete_msg($fid, $admin_data['msgid2']);
            } else {
                sm_admin(['auto_update_iv_error']);
            }
            break;
        case 'update_api_41':
            check_allow('products');
            $admin_data = json_decode($admin['data'], true);
            if ($text === $key_admin['back_admin_before']) {
                admin_update_api_cancel_input($astep, $admin_data);
                break;
            }
            $r = $admin_data['msgid2'];
            $text = convertnumber($text);
            switch ($admin_data['type']) {
                case 'up':
                    if (is_numeric($text)) {
                        $bot->delete_msg($fid, $message_id);
                        $bot->delete_msg($fid, $r);

                        $p_s = $admin_data['p_s'];
                        $p_s['up'] = $text;

                        $admin_data['p_s'] = $p_s;
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);

                        edk_admin(['update_api_product_settings', $admin_data['update_type'], $p_s, $admin_data['api_id']], $admin_data['msgid1']);
                    } else {
                        sm_admin(['error_add_products_auto_2']);
                    }
                    break;
                case 'round':
                    if (is_numeric($text)) {
                        $bot->delete_msg($fid, $message_id);
                        $bot->delete_msg($fid, $r);
                        $p_s = $admin_data['p_s'];
                        $supplier_unit = supplier_price_currency((int) $admin_data['api_id']);
                        if (supplier_keeps_price_number($p_s, $supplier_unit)) {
                            $p_s['round_usd'] = num_db($text);
                        } else {
                            $p_s['round'] = num_db($text);
                        }

                        $admin_data['p_s'] = $p_s;
                        admin_data(['step' => 'update_api_4', 'data[JSON]' => $admin_data]);

                        edk_admin(['update_api_product_settings', $admin_data['update_type'], $p_s, $admin_data['api_id']], $admin_data['msgid1']);
                    } else {
                        sm_admin(['error_add_products_auto_3']);
                    }
                    break;
            }
            break;
        case 'delete_all':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('products');
                sm_admin(['products_1'], ['products_panel']);
            } else {
                if (in_array($text, array_values($key_admin['product_delete_option']))) {
                    $str = array_search($text, $key_admin['product_delete_option']);
                    $admin_data['type'] = $str;
                    admin_data(['step' => 'delete_all_1', 'data[JSON]' => $admin_data]);
                    sm_admin(['delete_all_2', $text], ['ok_admin_panel']);
                }
            }
            break;
        case 'delete_all_1':
            if ($text == $key_admin['back_admin_before']) {
                admin_step('delete_all');
                sm_admin(['type_of_delete'], ['type_of_delete']);
            } else {
                $admin_data = json_decode($admin['data'], true);
                $type = $admin_data['type'];
                switch ($type) {
                    case 'all':
                        $db->delete('categories', []);
                        $db->delete('products', []);
                        break;
                    case 'products':
                        $db->delete('products', []);
                        break;
                    case 'off_products':
                        $db->delete('products', ['status' => 0]);
                        break;
                    case 'off_categories':
                        $result = $db->select('categories', '*', ['status' => 0, 'category_id' => null]);
                        foreach ($result as $row) {
                            if (!$db->has('categories', ['category_id' => $row['id']])) {
                                $db->delete('categories', ['id' => $row['id']]);
                                $db->delete('products', ['category_id' => $row['id']]);
                            } else {
                                $r2 = $db->select('categories', '*', ['category_id' => $row['id']]);
                                foreach ($r2 as $row2) {
                                    $db->delete('products', ['category_id' => $row2['id']]);
                                    $db->delete('categories', ['id' => $row2['id']]);
                                }
                                $db->delete('categories', ['id' => $row['id']]);
                            }
                        }
                        break;
                    case 'off_subcategories':
                        $result = $db->select('categories', '*', ['status' => 0, 'category_id[!]' => null]);
                        foreach ($result as $row) {
                            $db->delete('products', ['category_id' => $row['id']]);
                            $db->delete('categories', ['id' => $row['id']]);
                        }
                        break;
                    case 'empty_categories':
                        $result = $db->select('categories', '*', ['category_id' => null]);
                        foreach ($result as $row) {
                            if (!$db->has('categories', ['category_id' => $row['id']])) {
                                if (!$db->has('products', ['category_id' => $row['id']])) {
                                    $db->delete('categories', ['id' => $row['id']]);
                                }
                            } else {
                                $r2 = $db->select('categories', '*', ['category_id' => $row['id']]);
                                foreach ($r2 as $row2) {
                                    if (!$db->has('products', ['category_id' => $row2['id']])) {
                                        $db->delete('categories', ['id' => $row2['id']]);
                                    }
                                }
                                if (!$db->has('categories', ['category_id' => $row['id']])) {
                                    $db->delete('categories', ['id' => $row['id']]);
                                }
                            }
                        }
                        break;
                }
                cleanup_category_settings();
                cleanup_product_settings();
                admin_step('products');
                sm_admin(['delete_all_3'], ['products_panel']);
            }
            break;
        case 'send_answer_1':
            $decode = json_decode($admin['data'], true);
            $id = $decode['id'];
            $msgid = $decode['msgid'];
            $chat = $decode['chat'];
            $delid = $decode['remsg'];

            if (isset($text)) {
                sm_to_user(['support_pm2', $text], ['fast_support'], $id);

                if ($fid != $chat) {
                    $bot->bot('sendmessage', [
                        'chat_id' => $chat,
                        'text' => $media_admin->atext('send_pm_result', $text),
                        'reply_to_message_id' => $msgid,
                        'parse_mode' => 'Html',
                        'disable_web_page_preview' => true,
                    ]);
                }
            } else {
                $attachment = support_message_attachment($message);
                if ($attachment === null) {
                    sm_admin(['group_reply_failed']);
                    break;
                }
                [$method, $type, $file_id] = $attachment;
                $caption = $message['caption'] ?? '';
                $sent = $bot->bot($method, [
                    'chat_id' => $id,
                    $type => $file_id,
                    'caption' => $media->atext('support_pm2', $caption),
                    'parse_mode' => 'HTML',
                    'reply_markup' => json_encode($media->akeys('fast_support')),
                ]);
                if (empty($sent['ok'])) {
                    sm_admin(['group_reply_failed']);
                    break;
                }
                if ($fid != $chat) {
                    $bot->bot($method, [
                        'chat_id' => $chat,
                        $type => $file_id,
                        'caption' => $media_admin->atext('send_pm_result', $caption),
                        'parse_mode' => 'Html',
                        'reply_to_message_id' => $msgid,
                    ]);
                }
            }
            $bot->delete_msg($cid, $delid);
            admin_data(['step' => 'none', 'data' => 'none']);
            sm_admin(['send_answer_ok'], ['home', $access]);
            break;
        case 'set_user_card':
            check_allow('card', 'sub');
            $decode = json_decode($admin['data'], true);
            $id = $decode['id'];
            $msgid = $decode['msgid'];
            $chat = $decode['chat'];
            $delid = $decode['remsg'];

            $card = normalize_payment_card($text ?? '');
            if ($card !== null) {
                $changed = $db->update('users_information', ['payment_card' => $card], ['user_id' => $id, 'payment_card' => 'wait']);
                if ($changed->rowCount()) {
                    edk_admin(['verify_keys', 1], $msgid, $chat);
                    sm_to_user(['ok_card'], null, $id);
                }
                $bot->delete_msg($cid, $delid);
                admin_data(['step' => 'none', 'data' => 'none']);
                sm_admin([$changed->rowCount() ? 'set_user_card_ok' : 'card_already_reviewed'], ['home', $access]);
            } else {
                sm_admin(['set_user_card_int']);
            }

            break;
        case 'patterns':
            check_allow('products');
            switch ($text) {
                case $key_admin['add_pattern']:
                    admin_step('add_pattern');
                    sm_admin(['add_pattern_1'], ['back_panel']);
                    break;
                case $key_admin['edit_pattern']:
                    admin_step('edit_pattern_1');
                    sm_admin(['edit_pattern_1'], ['pattern_select_panel', link_pattern_names()]);
                    break;
                case $key_admin['back_admin_before']:
                    admin_step('products');
                    sm_admin(['products_1'], ['products_panel']);
                    break;
            }
            break;
        case 'add_pattern':
            check_allow('products');
            if ($text === $key_admin['back_admin_before']) {
                admin_step('patterns');
                sm_admin(['patterns_1'], ['patterns_panel']);
                break;
            }
            $name = trim((string) $text);
            if (!valid_link_pattern_name($name)) {
                sm_admin(['add_pattern_error_1']);
            } elseif (link_pattern_from_choice($name)) {
                sm_admin(['add_pattern_error_2', $name]);
            } else {
                admin_data(['step' => 'add_pattern_2', 'data[JSON]' => ['type' => $name]]);
                sm_admin(['add_pattern_2'], ['back_panel']);
            }
            break;
        case 'add_pattern_2':
        case 'add_pattern_3':
            check_allow('products');
            if ($text === $key_admin['back_admin_before']) {
                admin_step('add_pattern');
                sm_admin(['add_pattern_1'], ['back_panel']);
                break;
            }
            $draft = json_decode($admin['data'], true);
            if ($astep === 'add_pattern_2') {
                $draft['text'] = admin_html_input();
                if (admin_html_preview($draft['text'])) {
                    admin_data(['step' => 'add_pattern_3', 'data[JSON]' => $draft]);
                    sm_admin(['add_pattern_3'], ['back_panel']);
                }
                break;
            }
            if (@preg_match((string) $text, '') === false) {
                sm_admin(['add_pattern_error_4']);
                break;
            }

            $name = $draft['type'];
            if (!valid_link_pattern_name($name)) {
                admin_step('add_pattern');
                sm_admin(['add_pattern_error_1'], ['back_panel']);
                break;
            }
            $saved = db_named_lock('link_patterns', 5, function () use ($db, $name, $text, $draft) {
                if (link_pattern_from_choice($name)) {
                    return false;
                }
                return (bool) $db->insert('pattern', ['type' => $name, 'pattern' => $text, 'text' => $draft['text']]);
            });
            if ($saved === true) {
                admin_data(['step' => 'patterns', 'data' => 'none']);
                sm_admin(['add_pattern_ok'], ['patterns_panel']);
            } elseif ($saved === false) {
                admin_step('add_pattern');
                sm_admin(['add_pattern_error_2', $name], ['back_panel']);
            } else {
                sm_admin(['pattern_busy']);
            }
            break;
        case 'edit_pattern_1':
            check_allow('products');
            if ($text === $key_admin['back_admin_before']) {
                admin_step('patterns');
                sm_admin(['patterns_1'], ['patterns_panel']);
            } else {
                $pattern = link_pattern_from_choice(trim((string) $text));
                if ($pattern) {
                    show_link_pattern_editor((int) $pattern['id']);
                }
            }
            break;
        case 'edit_pattern_2':
            check_allow('products');
            if ($text === $key_admin['back_admin_before']) {
                admin_step('edit_pattern_1');
                sm_admin(['edit_pattern_1'], ['pattern_select_panel', link_pattern_names()]);
                break;
            }
            $draft = json_decode($admin['data'], true);
            $id = (int) $draft['id'];
            $pattern = $db->get('pattern', '*', ['id' => $id]);
            if (!$pattern) {
                show_link_pattern_editor($id);
                break;
            }
            if (is_default_link_pattern($pattern['type']) && $text !== $key_admin['pattern_text']) {
                sm_admin(['delete_pattern_error_2']);
                break;
            }
            switch ($text) {
                case $key_admin['pattern_text']:
                    admin_data(['step' => 'edit_pattern_3', 'data[JSON]' => ['id' => $id, 'type_edit' => 'text']]);
                    admin_show_current($pattern['text']);
                    sm_admin(['edit_pattern_3'], ['back_panel']);
                    break;
                case $key_admin['pattern_regex']:
                    admin_data(['step' => 'edit_pattern_3', 'data[JSON]' => ['id' => $id, 'type_edit' => 'regex']]);
                    sm_admin(['edit_pattern_4'], ['back_panel']);
                    break;
                case $key_admin['pattern_name']:
                    admin_data(['step' => 'edit_pattern_3', 'data[JSON]' => ['id' => $id, 'type_edit' => 'name']]);
                    sm_admin(['add_pattern_1'], ['back_panel']);
                    break;
                case $key_admin['delete_pattern']:
                    if (link_pattern_in_use($pattern)) {
                        admin_data(['step' => 'edit_pattern_delete_pick', 'data[JSON]' => ['id' => $id]]);
                        sm_admin(['delete_pattern_choose'], ['pattern_select_panel', link_pattern_names($id)]);
                    } else {
                        admin_data(['step' => 'edit_pattern_delete_confirm', 'data[JSON]' => ['id' => $id]]);
                        sm_admin(['delete_pattern_confirm', link_pattern_label($pattern)], ['ok_cancel_admin_panel']);
                    }
                    break;
            }
            break;
        case 'edit_pattern_delete_pick':
        case 'edit_pattern_delete_confirm':
            check_allow('products');
            $draft = json_decode($admin['data'], true);
            $id = (int) $draft['id'];
            if ($text === $key_admin['back_admin_before']) {
                show_link_pattern_editor($id);
            } elseif ($astep === 'edit_pattern_delete_pick') {
                $source = $db->get('pattern', '*', ['id' => $id]);
                $target = link_pattern_from_choice(trim((string) $text));
                if (!$source) {
                    show_link_pattern_editor($id);
                } elseif (!$target || (int) $target['id'] === $id) {
                    sm_admin(['pattern_missing']);
                } else {
                    admin_data(['step' => 'edit_pattern_delete_confirm', 'data[JSON]' => ['id' => $id, 'replacement' => $target['id']]]);
                    sm_admin(['delete_pattern_confirm_move', link_pattern_label($source), link_pattern_label($target)], ['ok_cancel_admin_panel']);
                }
            } elseif ($text === $key_admin['ok_admin']) {
                $replacement = isset($draft['replacement']) ? (int) $draft['replacement'] : null;
                $status = remove_link_pattern($id, $replacement);
                if ($status === 'delete_pattern_ok') {
                    admin_data(['step' => 'patterns', 'data' => 'none']);
                    sm_admin([$status], ['patterns_panel']);
                } elseif ($status === 'delete_pattern_choose' || ($status === 'pattern_missing' && $db->has('pattern', ['id' => $id]))) {
                    admin_data(['step' => 'edit_pattern_delete_pick', 'data[JSON]' => ['id' => $id]]);
                    sm_admin(['delete_pattern_choose'], ['pattern_select_panel', link_pattern_names($id)]);
                } else {
                    sm_admin([$status]);
                    show_link_pattern_editor($id);
                }
            }
            break;
        case 'edit_pattern_3':
            check_allow('products');
            $draft = json_decode($admin['data'], true);
            $id = (int) $draft['id'];
            if ($text === $key_admin['back_admin_before']) {
                show_link_pattern_editor($id);
                break;
            }
            $field = ['text' => 'text', 'regex' => 'pattern', 'name' => 'type'][$draft['type_edit'] ?? ''] ?? null;
            if ($field === null) {
                break;
            }
            $value = $field === 'text' ? admin_html_input() : trim((string) $text);
            if ($field === 'text' && !admin_html_preview($value)) {
                break;
            }
            if ($field === 'pattern' && @preg_match($value, '') === false) {
                sm_admin(['edit_pattern_error_4']);
                break;
            }
            if ($field === 'type' && !valid_link_pattern_name($value)) {
                sm_admin(['add_pattern_error_1']);
                break;
            }
            $status = update_link_pattern($id, $field, $value);
            if ($status === 'ok') {
                show_link_pattern_editor($id, 'edit_pattern_updated');
            } else {
                sm_admin([$status, $value]);
            }
            break;
        case 'link_provider_order':
            check_allow('ch_order', 'sub');
            if ($text === $key_admin['back_admin_before']) {
                admin_data(['step' => 'none', 'data' => 'none']);
                sm_admin(['start_panel'], ['home', $access]);
                break;
            }
            $draft = json_decode($admin['data'] ?? '', true) ?: [];
            $where = ['id' => $draft['order'] ?? 0, 'status' => ['send_failed', 'needs_review'], 'code_api' => '0'];
            if (isset($draft['revision'])) {
                $where['revision'] = $draft['revision'];
            }
            $order = $db->get('orders', '*', $where);
            if (!$order || $order['api'] === 'noapi') {
                admin_data(['step' => 'none', 'data' => 'none']);
                sm_admin(['order_action_stale'], ['home', $access]);
                break;
            }
            $code = trim((string) $text);
            if ($code === '0' || !preg_match('/^[a-zA-Z0-9._:-]{1,128}$/D', $code)) {
                sm_admin(['order_link_invalid']);
                break;
            }
            $supplier = $db->get('apis', '*', ['name' => $order['api'], 'smart_panel' => 1, 'status' => 1]);
            $result = $supplier ? $api->status($supplier, $code) : null;
            if (empty($result['result']) || empty($result['data']['status']) || !order_attach_provider_code($order, $code)) {
                sm_admin(['order_link_unverified']);
                break;
            }
            admin_data(['step' => 'none', 'data' => 'none']);
            $current = $db->get('orders', '*', ['id' => $order['id']]);
            if (isset($draft['chat'], $draft['message'])) {
                $bot->edit_keyboard($draft['chat'], $draft['message'], order_admin_keyboard($current));
            }
            order_publish_status($order['id']);
            sm_admin(['order_link_done'], ['home', $access]);
            break;
        case 'send_reason_receipt':
            check_allow('verifyreceipt', 'sub');
            $draft = json_decode($admin['data'], true) ?: [];
            $reason = trim((string) $text);
            if ($reason === '') {
                sm_admin(['send_reason_receipt'], ['back_panel_all']);
                break;
            }
            $invoice = record_offline_rejection_reason($draft['id'] ?? 0, $fid, $reason);
            admin_data(['step' => 'none', 'data' => 'none']);
            if ($invoice) {
                sm_to_user(['receipt_nok', $reason, $invoice['id']], null, $invoice['user_id']);
            }
            sm_admin([$invoice ? 'send_up_receipt_ok' : 'checked_transaction'], ['home', $access]);
            break;
        case 'send_up_receipt':
            check_allow('verifyreceipt', 'sub');
            $draft = json_decode($admin['data'], true);
            $draft = is_array($draft) ? $draft : ['invoice' => $admin['data']];
            $text = parse_amount($text);
            if ($text !== null && $text > 0) {
                admin_data(['step' => 'send_up_receipt_2', 'data[JSON]' => ['amount' => $text] + $draft]);
                sm_admin(['send_up_receipt_check', $text], ['ok_recepit_panel']);
            } else {
                sm_admin(['send_int']);
            }
            break;
        case 'send_up_receipt_2':
            check_allow('verifyreceipt', 'sub');
            $decodeadmin = json_decode($admin['data'], true);
            switch ($text) {
                case $key_admin['ok_admin']:
                    $credit = settle_offline_payment($decodeadmin['invoice'], $fid, $decodeadmin['amount']);
                    admin_data(['step' => 'none', 'data' => 'none']);
                    $clicked = isset($decodeadmin['message'], $decodeadmin['chat'])
                        ? ['chat' => $decodeadmin['chat'], 'message' => $decodeadmin['message']]
                        : null;
                    transaction_publish_admin_buttons($decodeadmin['invoice'], $clicked, $credit !== null);
                    if ($credit) {
                        notify_referral_commission($credit['commission']);
                        sm_to_user(['receipt_up', $credit['amount'], $credit['balance']], null, $credit['user']['user_id']);
                    }
                    sm_admin([$credit ? 'send_up_receipt_ok' : 'checked_transaction'], ['home', $access]);
                    break;
                case $key_admin['edit_amount']:
                    admin_data(['step' => 'send_up_receipt', 'data[JSON]' => $decodeadmin]);
                    sm_admin(['send_up_receipt'], ['back_panel_all']);
                    break;
                default:
                    break;
            }
            break;
        default:
            sm_admin(['error']);
            break;
    }
}

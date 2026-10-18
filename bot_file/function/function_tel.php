<?php

function sendlog($text, $keyboard = null, $force = false)
{
    global $bot, $fid;

    $bot->sm($fid, $text, $keyboard);

    return true;
}


function sm_user($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function sm_channel($channel, $text, $keyboard = null)
{
    global $bot, $media, $settings;

    $recipient_id = (isset($settings[$channel]) && $settings[$channel] != 0) ? $settings[$channel] : admins['0'];
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        $ar_t = isset($text[1]) ? $text[1] : null;
    }

    $textContent = $media->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            $ar_k = isset($keyboard[1]) ? $keyboard[1] : null;
        }
        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    $response = $bot->sm($recipient_id, $textContent, $keyboardContent);

    if (!isset($response['ok']) || !$response['ok']) {
        $admin_id = admins['0'];
        $errorMessage = "Error Access To Channel\n\n📢 Channel: {$channel}";
        $bot->sm($admin_id, $errorMessage);
        $response = $bot->sm($admin_id, $textContent, $keyboardContent);
    }

    return $response;
}

function edt_channel($channel, $text, $keyboard = null)
{
    global $bot, $cid, $media, $settings, $message_id;

    $recipient_id = $cid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }

    $textContent = $media->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_text($recipient_id, $message_id, $textContent, $keyboardContent);
}

function edk_channel($channel, $keyboard)
{
    global $bot, $cid, $media, $settings, $message_id;

    $recipient_id = $cid;

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function edt_user($text, $keyboard = null, $id = null, $msg_id = null)
{
    global $bot, $fid, $media, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    $msg_id = isset($msg_id) ? $msg_id : $message_id;

    return $bot->edit_text($recipient_id, $msg_id, $textContent, $keyboardContent);
}

function edk_user($keyboard, $id = null)
{
    global $bot, $fid, $media, $message_id;

    $recipient_id = isset($id) ? $id : $fid;

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function alert_user($text, $showalert = false)
{
    global $bot, $call_back_id, $media;

    $type_text = $text[0];
    if ($type_text == 'none') {
        return $bot->alert($call_back_id);
    }
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    return $bot->alert($call_back_id, $textContent, $showalert);
}


function sm_to_user($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function sm_admin($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media_admin;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }

    $textContent = $media_admin->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media_admin->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function edt_admin($text, $keyboard = null, $megid = null, $id = null)
{
    global $bot, $fid, $media_admin, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $message_id = isset($megid) ? $megid : $message_id;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media_admin->atext($type_text, $ar_t);
    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media_admin->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    return $bot->edit_text($recipient_id, $message_id, $textContent, $keyboardContent);
}

function edk_admin($keyboard, $megid = null, $id = null)
{
    global $bot, $fid, $media_admin, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $message_id = isset($megid) ? $megid : $message_id;

    $type_key = $keyboard[0];
    unset($keyboard[0]);
    if (isset($keyboard[2])) {
        $ar_k[] = $keyboard;
        $ar_k = array_merge(...$ar_k);
    } else {
        if (isset($keyboard[1])) {
            $ar_k = $keyboard[1];
        } else {
            $ar_k = null;
        }
    }

    $keyboardContent = $media_admin->akeys($type_key, $ar_k);

    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function render_rate_panel($msgid = null)
{
    $usd_rate   = get_option('usd_rate', 0);
    $usd_auto   = get_option('usd_rate_mode', 'manual') === 'auto' ? 1 : 0;
    $interval   = (int) get_option('usd_rate_interval', 60);
    $last       = (int) get_option('usd_rate_last_update', 0);
    $starz      = get_option('starz_rate', 0);
    $auto_starz = (int) get_option('auto_starz_rate', 0);
    $starz_usd  = get_option('starz_rate_usd', 0);

    $text_args = ['rate_panel_1', $usd_rate, $usd_auto, $interval, $last, $starz, $auto_starz, $starz_usd];
    $kb_args   = ['rate_panel', $usd_auto, $interval, $auto_starz];

    if ($msgid === null) {
        return sm_admin($text_args, $kb_args);
    }
    return edt_admin($text_args, $kb_args, $msgid);
}

function alert_admin($text, $force = false)
{
    global $call_back_id, $bot, $media_admin;

    $type_text = $text[0];
    if ($type_text == 'none') {
        return $bot->alert($call_back_id);
    }
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media_admin->atext($type_text, $ar_t);

    return $bot->alert($call_back_id, $textContent, $force);
}

function sendallmsg($id, $data)
{
    global $bot;
    if ($data["step"] == "sendall") {
        $info = json_decode($data['info'], 1) ?: [];
        if (($info['send'] ?? '') == 'sm') {
            $bot->sm($id, $info['text']);
        } else {
            $bot->bot($info['send'], ['chat_id' => $id, $info['type_file'] => $info['file_id'], 'caption' => $info['caption']]);
        }
    } elseif ($data["step"] == "fwd") {
        $info = json_decode($data['info'], 1) ?: [];
        $message_ids = $info['message_ids'] ?? (isset($info['msgid']) ? [$info['msgid']] : []);
        sort($message_ids);
        if (count($message_ids) > 1) {
            $bot->bot('forwardMessages', [
                'chat_id' => $id,
                'from_chat_id' => $info['from_chat'],
                'message_ids' => json_encode($message_ids)
            ]);
        } else {
            $bot->bot('forwardmessage', [
                'chat_id' => $id,
                'from_chat_id' => $info['from_chat'],
                'message_id' => $message_ids[0]
            ]);
        }
    } else {
        $bot->sm($id, "Error: Unknown step");
    }
}

function render_sendall_status($msgid = null)
{
    global $db, $key_admin;
    $job = $db->get('jobs', '*', ['step[!]' => 'none']);

    if (!$job) {
        if ($msgid === null) {
            return sm_admin(['sendall_status_empty'], ['back_panel']);
        }
        return edt_admin(['sendall_status_empty'], ['back_panel_inline'], $msgid);
    }

    $usersCount = $db->count('users_information', ['block' => 0, 'block_bot' => 0]);
    $sent = (int) $job['user'];
    $remaining = max(0, $usersCount - $sent);
    $paused = (int) ($job['paused'] ?? 0);
    $status_label = $paused ? $key_admin['sendall_status_state']['paused'] : $key_admin['sendall_status_state']['active'];

    if ($job['step'] === 'fwd') {
        $type_label = $key_admin['sendall_type_label']['fwd'];
    } else {
        $info = json_decode($job['info'], true) ?: [];
        $type_label = $key_admin['sendall_type_label'][$info['send'] ?? ''] ?? $key_admin['sendall_type_label']['default'];
    }

    $args = ['sendall_status', $type_label, $sent, $usersCount, $remaining, $status_label, (int) $job['last_job']];
    $kb_args = ['sendall_status_kb', $paused];

    if ($msgid === null) {
        return sm_admin($args, $kb_args);
    }
    return edt_admin($args, $kb_args, $msgid);
}

function handlePoshtibani2($update)
{
    global $settings, $update, $bot, $fid, $media, $first_name, $user;
    $types = ['video', 'photo', 'audio', 'voice', 'document'];
    $file_id = null;
    $caption = '';
    $recipient_id = (isset($settings['channel_support']) && $settings['channel_support'] != 0) ? $settings['channel_support'] : admins['0'];
    $true = false;

    $i = null;

    foreach ($types as $i) {
        if (isset($update['message'][$i])) {
            $type = $update['message'][$i];
            $caption = $update['message']['caption'] ?? '';
            $file_id = ($i == 'photo') ? end($type)['file_id'] : $type['file_id'];
            $true = true;
            break;
        }
    }
    if ($true) {

        $send = str_replace($types, ['sendvideo', 'sendphoto', 'sendaudio', 'sendvoice', 'senddocument'], $i);

        $re = $bot->bot($send, [
            'chat_id' => $recipient_id,
            $i => $file_id,
            'caption' => $media->atext('admin_support', [$fid, $first_name, $user['data'], $caption]),
            'parse_mode' => 'Html',
            'reply_markup' => json_encode($media->akeys('admin_support', $fid)),
        ])['ok'];
        if ($re) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

function handleStart($type)
{
    global $db, $admin, $settings, $fid;

    if (!$db->has('users_information', ['user_id' => $fid])) {
        $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'join_date' => time()]);
        sm_user([$type, $settings['text_start']], ['home'], $fid);
        StartGift($fid);
    } else {
        user_set_data(['step' => 'none', 'data[JSON]' => []]);
        sm_user([$type, $settings['text_start']], ['home']);
        if ($admin) {
            $db->update('admins', ['step' => 'user'], ['user_id' => $fid]);
        }
    }
}

function StartGift($fid)
{
    global $section_status, $settings;
    if ($section_status['free']['gift_start'] and $settings['gift_start'] > 0) {

        $old_balance = 0;
        $new_balance = $settings['gift_start'];
        insertTransaction('gift', $fid, $old_balance, $new_balance, $settings['gift_start'], 'StartGift');

        user_set_data(['balance[+]' => $settings['gift_start']], $fid);
        sm_user(['gift_start', $settings['gift_start']], null, $fid);
    }
}

function js($text)
{
    return json_encode($text);
}

function removeWhiteSpace($text)
{
    if (!is_string($text)) {
        $text = is_scalar($text) ? (string) $text : '';
    }

    if (empty($text)) {
        return $text;
    }

    $text = json_encode($text);
    $text = str_replace('\u00a0', '', $text);
    $text = json_decode($text, true);
    return trim(strip_tags($text));
}

// مثل removeWhiteSpace ولی تگ‌های HTML مجاز تلگرام (از جمله tg-emoji برای ایموجی پریمیوم) را نگه می‌دارد
function removeWhiteSpaceKeepHtml($text)
{
    if (!is_string($text)) {
        $text = is_scalar($text) ? (string) $text : '';
    }

    if (empty($text)) {
        return $text;
    }

    $text = str_replace("\xC2\xA0", '', $text);
    $allowed = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'a', 'code', 'pre', 'blockquote', 'span', 'tg-spoiler', 'tg-emoji'];
    return trim(strip_tags($text, $allowed));
}

function getip()
{
    if (!empty($_SERVER['HTTP_CLIENT_IP']))
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    elseif (!empty($_SERVER['HTTP_X_REAL_IP']))
        $ip = $_SERVER['HTTP_X_REAL_IP'];
    elseif (!empty($_SERVER['HTTP_AR_REAL_IP']))
        $ip = $_SERVER['HTTP_AR_REAL_IP'];
    else
        $ip = $_SERVER['REMOTE_ADDR'];
    return $ip;
}

function ip_info($ip, $type = 2)
{
    if ($type == 1) {
        $c = curl_init();
        curl_setopt($c, CURLOPT_URL, "http://ip-api.com/csv/" . $ip . "");
        curl_setopt($c, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($c, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYPEER, 0);
        $exec = curl_exec($c);
        curl_close($c);
        $exp    = explode(",", $exec);
        $pais   = $exp[1];
        return $pais;
    } elseif ($type == 2) {
        $c = curl_init();
        curl_setopt($c, CURLOPT_URL, "https://api.country.is/" . $ip . "");
        curl_setopt($c, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($c, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYHOST, 2);
        $exec = curl_exec($c);
        curl_close($c);
        $decode = json_decode($exec, 1);
        if ($decode['country'] == 'IR') {
            $decode['country'] = 'iran';
        }
        return $decode['country'];
    }
}

function curl_get($url)
{
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);

    $resp = curl_exec($curl);
    $e = curl_error($curl);
    curl_close($curl);
    if ($e) {
        error_log('curl_get error for ' . $url . ': ' . $e);
        return false;
    } else {
        return $resp;
    }
}
function curl_post($url, $data = [], $headers = array("Content-Type: application/json"))
{
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);

    $headers = $headers;

    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

    $data = json_encode($data);

    curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

    $resp = curl_exec($curl);
    $e = curl_error($curl);
    curl_close($curl);
    if ($e) {
        error_log('curl_post error for ' . $url . ': ' . $e);
        return false;
    } else {
        return $resp;
    }
}

function redirect($url)
{
    if (!headers_sent()) {
        header("Location: $url");
    } else {
        echo "<script type='text/javascript'>window.location.href='$url'</script>";
        echo "<noscript><meta http-equiv='refresh' content='0;url=$url'/></noscript>";
    }
    exit;
}

function redirect_payment($url)
{
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><meta charset='utf-8'>";
    echo "<script>window.location.href='" . $safeUrl . "'</script>";
    echo "<noscript><meta http-equiv='refresh' content='0;url=" . $safeUrl . "'/></noscript>";
}

function round_up($float, $step = 500, $dec = 0)
{
    if (!is_numeric($float) || !is_numeric($step) || $step == 0) {
        return $float;
    }

    $float = floatval($float);
    $step = floatval($step);

    if ($step > 0) {
        return ceil($float / $step) * $step;
    }

    return floor($float / abs($step)) * abs($step);
}

function price_once($min, $max, $price = 0, $type = 'default')
{
    if ($price == 0) {
        return $price;
    } else {
        if ($min == 1 and $max == 1) {
            return $price;
        } elseif ($type == 'package') {
            return $price;
        } else {
            $price = $price / 1000;
            return $price;
        }
    }
}

function product_base_price($product)
{
    if (!empty($product['is_usd'])) {
        return (float) ($product['price_usd'] ?? 0) * (float) get_option('usd_rate', 0);
    }
    return (float) ($product['price'] ?? 0);
}

function random_code($r = 8)
{
    $alf = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890";
    $key = "";
    for ($i = 0; $i < $r; $i++) {
        $key .= $alf[random_int(0, strlen($alf) - 1)];
    }
    return $key;
}

function get_cron_token()
{
    $token = get_option('cron_token', '');
    if (!$token) {
        $token = bin2hex(random_bytes(20));
        update_option('cron_token', $token);
    }
    return $token;
}

function check_cron_token()
{
    $token = get_cron_token();
    $given = $_GET['token'] ?? '';
    if (!is_string($given) || !hash_equals($token, $given)) {
        header('Content-Type: text/plain; charset=utf-8');
        exit('Access Denied');
    }
}

function text_starts_with(?string $text, string $needle): bool
{
    if (empty($needle) || empty($text)) {
        return false;
    }
    return str_starts_with($text, $needle);
}

function text_contains(?string $text, string $needle): bool
{
    if (empty($needle) || empty($text)) {
        return false;
    }
    return strpos($text, $needle) !== false;
}


function check_allow(string $type, string $main = 'main')
{
    global $access, $call_back_id;

    if (isset($access[$main][$type]) && $access[$main][$type]) {
        return;
    }

    if (!empty($call_back_id)) {
        alert_admin(['not_access']);
    } else {
        sm_admin(['not_access']);
    }
    exit;
}


function admin_step($step = 'none')
{
    global $fid, $db;
    $db->update('admins', ['step' => $step], ['user_id' => $fid]);
}

function admin_data(array $data)
{
    global $fid, $db;
    $db->update('admins', $data, ['user_id' => $fid]);
}

function get_admin(int|string|null $id, string $type = 'user_id')
{
    global $db;
    if ($id === null) {
        return null;
    }
    return $db->get('admins', '*', [$type => $id]);
}

function get_option(string $option, $defult = 0)
{
    global $db;
    $get =  $db->get('setting_options', '*', ['option_key' => $option]);
    if ($get) {
        return $get['option_value'];
    } else {
        return $defult;
    }
}

function update_option(string $option, ?string $value)
{
    global $db;
    $value = $value ?? '';
    $get =  $db->get('setting_options', '*', ['option_key' => $option]);
    if ($get) {
        $db->update('setting_options', ['option_value' => $value], ['id' => $get['id']]);
    } else {
        $db->insert('setting_options', ['option_value' => $value, 'option_key' => $option]);
    }
}


function flattenArray($array)
{
    $result = [];
    foreach ($array as $k => $item) {
        if (is_array($item)) {
            $result = array_merge($result, flattenArray($item));
        } else {
            $result[] = $item;
        }
    }
    return $result;
}

function mention_id(string $id, ?string $name = null)
{
    $name = (isset($name)) ? $name : $id;
    return "<a href = 'tg://user?id=$id'>" . escapeHtml($name) . "</a>";
}

/*
 * Extra settings for categories / products (key/value):
 * one row per (item id, setting_key) in category_settings / product_settings.
 * New settings need no schema change, just a new setting_key.
 * Complex values (arrays) should be stored as JSON strings by the caller.
 */

# entity => [settings table, id column, source table]
function meta_settings_config(string $entity): array
{
    $config = [
        'category' => ['table' => 'category_settings', 'column' => 'category_id', 'source' => 'categories'],
        'product' => ['table' => 'product_settings', 'column' => 'product_id', 'source' => 'products'],
    ];
    return $config[$entity];
}

# only checks that the table exists (checked once per request); schema is never changed here.
# missing table = settings are ignored and defaults are used. create it manually (see migrate.php).
function meta_settings_ready(string $entity): bool
{
    global $db;
    static $exists = [];

    if (!isset($exists[$entity])) {
        $c = meta_settings_config($entity);
        $result = $db->query(
            'SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name',
            [':table_name' => prefix . $c['table']]
        );
        $rows = $result ? $result->fetchAll(PDO::FETCH_ASSOC) : [];
        $exists[$entity] = !empty($rows[0]['c']);
    }

    return $exists[$entity];
}

# all settings of an item as [setting_key => setting_value]
function get_meta_settings(string $entity, int $id): array
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if (!isset($meta_settings_cache[$entity][$id])) {
        $rows = meta_settings_ready($entity)
            ? $db->select($c['table'], ['setting_key', 'setting_value'], [$c['column'] => $id])
            : [];
        $meta_settings_cache[$entity][$id] = array_column($rows ?: [], 'setting_value', 'setting_key');
    }

    return $meta_settings_cache[$entity][$id];
}

function get_meta_setting(string $entity, int $id, string $key, $default = null)
{
    return get_meta_settings($entity, $id)[$key] ?? $default;
}

# null or '' removes the setting (= back to default)
function set_meta_setting(string $entity, int $id, string $key, $value): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if (!meta_settings_ready($entity)) {
        return;
    }

    if ($value === null || $value === '') {
        $db->delete($c['table'], [$c['column'] => $id, 'setting_key' => $key]);
    } else {
        # no <...> after UPDATE: Medoo raw treats "UPDATE <name>" as a table and adds the prefix
        $db->query(
            "INSERT INTO <{$c['table']}> (<{$c['column']}>, <setting_key>, <setting_value>) VALUES (:id, :setting_key, :setting_value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [':id' => $id, ':setting_key' => $key, ':setting_value' => (string) $value]
        );
    }

    unset($meta_settings_cache[$entity][$id]);
}

# remove one key, or all keys of an item when $key is null
function delete_meta_settings(string $entity, int $id, ?string $key = null): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if (!meta_settings_ready($entity)) {
        return;
    }

    $where = [$c['column'] => $id];
    if ($key !== null) {
        $where['setting_key'] = $key;
    }
    $db->delete($c['table'], $where);

    unset($meta_settings_cache[$entity][$id]);
}

# remove settings of items that no longer exist (call after deleting categories/products)
function cleanup_meta_settings(string $entity): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if (!meta_settings_ready($entity)) {
        return;
    }

    $db->query("DELETE FROM <{$c['table']}> WHERE <{$c['column']}> NOT IN (SELECT <id> FROM <{$c['source']}>)");
    $meta_settings_cache[$entity] = [];
}

# category shortcuts
function get_category_settings(int $category_id): array
{
    return get_meta_settings('category', $category_id);
}
function get_category_setting(int $category_id, string $key, $default = null)
{
    return get_meta_setting('category', $category_id, $key, $default);
}
function set_category_setting(int $category_id, string $key, $value): void
{
    set_meta_setting('category', $category_id, $key, $value);
}
function delete_category_settings(int $category_id, ?string $key = null): void
{
    delete_meta_settings('category', $category_id, $key);
}
function cleanup_category_settings(): void
{
    cleanup_meta_settings('category');
}

# product shortcuts
function get_product_settings(int $product_id): array
{
    return get_meta_settings('product', $product_id);
}
function get_product_setting(int $product_id, string $key, $default = null)
{
    return get_meta_setting('product', $product_id, $key, $default);
}
function set_product_setting(int $product_id, string $key, $value): void
{
    set_meta_setting('product', $product_id, $key, $value);
}
function delete_product_settings(int $product_id, ?string $key = null): void
{
    delete_meta_settings('product', $product_id, $key);
}
function cleanup_product_settings(): void
{
    cleanup_meta_settings('product');
}

# load settings of many items with one query (fills the cache used by get_meta_settings)
function preload_meta_settings(string $entity, array $ids): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), function ($id) use ($entity, $meta_settings_cache) {
        return $id > 0 && !isset($meta_settings_cache[$entity][$id]);
    }));
    if (!$ids) {
        return;
    }

    foreach ($ids as $id) {
        $meta_settings_cache[$entity][$id] = [];
    }
    if (!meta_settings_ready($entity)) {
        return;
    }

    $rows = $db->select($c['table'], [$c['column'], 'setting_key', 'setting_value'], [$c['column'] => $ids]);
    foreach ($rows ?: [] as $row) {
        $meta_settings_cache[$entity][(int) $row[$c['column']]][$row['setting_key']] = $row['setting_value'];
    }
}

/*
 * Button look of categories/products, from their settings:
 *   emoji_id  => icon_custom_emoji_id (premium/custom emoji id, digits only)
 *   btn_style => style (primary | success | danger)
 * Invalid values are ignored, so a wrong value never reaches Telegram.
 */
function button_styles(): array
{
    return ['primary', 'success', 'danger'];
}

function button_extras(string $entity, int $id): array
{
    $settings_item = get_meta_settings($entity, $id);
    $extra = [];

    $emoji_id = trim((string) ($settings_item['emoji_id'] ?? ''));
    if ($emoji_id !== '' && ctype_digit($emoji_id) && strlen($emoji_id) <= 32) {
        $extra['icon_custom_emoji_id'] = $emoji_id;
    }

    $style = trim((string) ($settings_item['btn_style'] ?? ''));
    if (in_array($style, button_styles(), true)) {
        $extra['style'] = $style;
    }

    return $extra;
}

# keyboard button of a category/product row: text = name, + $fields (callback_data, ...) + emoji/style
# call preload_meta_settings() for the whole list first to avoid one query per button
function item_button(string $entity, array $row, array $fields = []): array
{
    return array_merge(['text' => json_decode($row['name'])], $fields, button_extras($entity, (int) $row['id']));
}

function custom_sort_options(string $type)
{
    return ($type == 'product') ? ['price', 'id', 'name', 'ordering'] : ['id', 'name', 'ordering'];
}

# override global sort with the per-category sort of the parent category (if set)
function apply_custom_sort(array $displaySettings, $category_id, string $type)
{
    if (empty($category_id)) {
        return $displaySettings;
    }

    $item = get_category_settings($category_id);
    if (!$item) {
        return $displaySettings;
    }

    if (isset($item['sort_by']) && in_array($item['sort_by'], custom_sort_options($type), true)) {
        $displaySettings['sort_by'] = $item['sort_by'];
    }
    if (isset($item['sort']) && in_array($item['sort'], ['ASC', 'DESC'], true)) {
        $displaySettings['sort'] = $item['sort'];
    }

    return $displaySettings;
}

# row layout like [1, 2, 2]: each number = buttons in that row (row_chunk loops forever on 0)
function valid_rows($rows): bool
{
    if (!is_array($rows) || !$rows || count($rows) > 20) {
        return false;
    }
    foreach ($rows as $n) {
        if (!is_int($n) || $n < 1 || $n > 8) {
            return false;
        }
    }
    return true;
}

# admin input "1-2-2-3" (also , or space) => [1, 2, 2, 3] or null if invalid
function parse_rows(string $text): ?array
{
    $parts = preg_split('/[\s,\-]+/', trim(convertnumber($text)), -1, PREG_SPLIT_NO_EMPTY);
    foreach ($parts as $part) {
        if (!ctype_digit($part)) {
            return null;
        }
    }
    $rows = array_map('intval', $parts);
    return valid_rows($rows) ? $rows : null;
}

# per-category row layout for the content of a category, null = use global
function category_rows($category_id): ?array
{
    if (empty($category_id)) {
        return null;
    }
    $rows = json_decode(get_category_setting((int) $category_id, 'row', ''), true);
    return valid_rows($rows) ? $rows : null;
}

# row layout for a list of categories/products: row of their parent category, else global
function display_rows(array $displaySettings, $result)
{
    $parent = is_array($result) ? ($result[0]['category_id'] ?? null) : null;
    return category_rows($parent) ?? $displaySettings['row'];
}

# sort applies to the children of a category: sub categories or products
function custom_sort_type(int $category_id)
{
    global $db;
    return $db->has('categories', ['category_id' => $category_id]) ? 'sub' : 'product';
}

# text + inline keyboard of the per-category sort panel (for sm_admin / edt_admin)
function custom_sort_panel(int $category_id)
{
    global $db, $key_admin;

    $category = $db->get('categories', ['id', 'name'], ['id' => $category_id]);
    if (!$category) {
        return null;
    }

    $type = custom_sort_type($category_id);
    $item = get_category_settings($category_id);
    $global = json_decode(get_option($type == 'sub' ? 'display_sub_category' : 'display_products'), true);

    $by_labels = [
        'price' => $key_admin['sort_price'],
        'id' => ($type == 'product') ? $key_admin['sort_date'] : $key_admin['sort_id'],
        'name' => $key_admin['sort_name'],
        'ordering' => $key_admin['sort_custom'],
    ];
    $order_labels = ['ASC' => $key_admin['sort_asc'], 'DESC' => $key_admin['sort_desc']];

    $by_text = isset($item['sort_by'])
        ? $by_labels[$item['sort_by']]
        : $key_admin['custom_sort_default'] . ' (' . ($by_labels[$global['sort_by']] ?? $key_admin['not_set']) . ')';
    $order_text = isset($item['sort'])
        ? $order_labels[$item['sort']]
        : $key_admin['custom_sort_default'] . ' (' . ($order_labels[$global['sort']] ?? $key_admin['not_set']) . ')';
    $content = ($type == 'sub') ? $key_admin['display_settings']['sub_category'] : $key_admin['display_settings']['product'];

    $rows = category_rows($category_id);
    $row_text = $rows
        ? implode('-', $rows)
        : $key_admin['custom_sort_default'] . ' (' . implode('-', $global['row'] ?? []) . ')';

    return [
        'text' => ['custom_sort_show', json_decode($category['name']), $content, $by_text, $order_text, $row_text],
        'keyboard' => ['custom_sort_show', $category_id, $type, $item, $row_text, (bool) $rows],
    ];
}

function get_category($data = null, $level = null)
{
    global $db, $settings;

    $level = ($level == 0) ? null : $level;

    $status = (!isset($data['status'])) ? 1 : [0, 1];

    $displaySettings = ($level == null) ? json_decode($settings['display_category'], true) : json_decode($settings['display_sub_category'], true);
    $displaySettings = apply_custom_sort($displaySettings, $level, 'sub');

    $page = $displaySettings['page'];
    $order = $displaySettings['sort_by'];
    $sort = $displaySettings['sort'];

    $result = $db->select(
        'categories',
        ['name', 'id', 'status', 'category_id'],
        [
            'status' => $status,
            'LIMIT' => [$data['offset'], $page],
            'category_id' => $level,
            'ORDER' => [$order => $sort]
        ]
    );

    return $result;
}

function get_products($data = null, $level = null)
{
    global $db, $settings;

    $displaySettings = json_decode($settings['display_products'], true);
    $displaySettings = apply_custom_sort($displaySettings, $level, 'product');

    $status = (!isset($data['status'])) ? 1 : [0, 1];
    $page = $displaySettings['page'];
    $order = $displaySettings['sort_by'];
    $sort = $displaySettings['sort'];

    $product_where = [
        'status' => $status,
        'LIMIT' => [$data['offset'], $page],
        'category_id' => $level,
        'ORDER' => [$order => $sort]
    ];

    if (!isset($data['status'])) {
        $active_apis = $db->select('apis', 'name', ['status' => 1]);
        $product_where['api'] = array_merge(['noapi'], $active_apis);
    }

    return $db->select('products', '*', $product_where);
}

function get_products_count($level = null)
{
    global $db;

    $active_apis = $db->select('apis', 'name', ['status' => 1]);

    return $db->count('products', [
        'status' => 1,
        'category_id' => $level,
        'api' => array_merge(['noapi'], $active_apis)
    ]);
}

function updateBlockBotStatus(string $oldStatus, string $newStatus, string $tc)
{
    if (($oldStatus == 'member' && $newStatus == 'kicked' || $oldStatus == 'kicked' && $newStatus == 'member') && $tc == 'private') {
        user_set_data(['step' => 'none', 'block_bot' => ($newStatus == 'member' ? 0 : 1)]);
    }
}

function updateLastMessage(array $lastMsg, bool $admin = false)
{
    global $settings;
    $currentTime = time();

    if ($admin === true) {
        $lastMsg['block'] = 0;
        $lastMsg['last_msg'] = $currentTime;
    } else {
        $isBlocked = isset($lastMsg['block']) && $lastMsg['block'];
        $lastMsgTime = isset($lastMsg['last_msg']) ? $lastMsg['last_msg'] : 0;

        if ($isBlocked && $lastMsgTime <= $currentTime) {
            $lastMsg['block'] = 0;
            $lastMsg['last_msg'] = floor($currentTime + $settings['s_spam']);
        } elseif (!$isBlocked && $lastMsgTime <= $currentTime) {
            $lastMsg['last_msg'] = floor($currentTime + $settings['s_spam']);
        } elseif (!$isBlocked && $lastMsgTime > $currentTime) {
            $lastMsg['last_msg'] = floor($currentTime + $settings['s_block']);
            $lastMsg['block'] = 1;
            sm_user(['spam', $settings['s_block']]);
        } else {
            exit();
        }
    }

    user_set_data(['last_msg[JSON]' => $lastMsg]);
}

function getCategoryHierarchy(string $categoryId, bool $array = false)
{
    global $db;
    $categoryNames = [];

    $currentCategoryId = $categoryId;
    $visited = [];

    while (true) {
        if (isset($visited[$currentCategoryId])) {
            break;
        }
        $visited[$currentCategoryId] = true;

        $currentCategory = $db->get('categories', '*', ['id' => $currentCategoryId]);

        $categoryNames[] = json_decode($currentCategory['name']);

        if ($currentCategory['category_id'] === null) {
            break;
        }

        $currentCategoryId = $currentCategory['category_id'];
    }

    $categoryNames = array_reverse($categoryNames);

    if (!$array) {
        return implode("\n", $categoryNames);
    } else {
        return $categoryNames;
    }
}


function processReferral(string $referral_id, string $fid)
{
    global $section_status, $db, $settings;
    $giftReferral = $section_status['free']['gift_referral'];
    $gift_payment = $section_status['free']['gift_payment'];

    if ($giftReferral && $gift_payment) {

        $usResult = $db->get('users_information', '*', ['user_id' => $referral_id]);
        $old_balance = $usResult['balance'];
        $new_balance = $old_balance + $settings['gift_referral'];
        insertTransaction('gift', $referral_id, $old_balance, $new_balance, $settings['gift_referral'], 'GiftJoin');

        user_set_data(['gift[+]' => $settings['gift_referral'], 'referral[+]' => 1, 'gift_referral[+]' => $settings['gift_referral']], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'referral_id' => $referral_id, 'join_date' => time()]);
            StartGift($fid);
        } else {
            $db->update('users_information', ['referral_id' => $referral_id, 'join_date' => time()], ['user_id' => $fid]);
        }

        sm_user(['gift', 1, $settings['gift_payment'], $settings['gift_referral'], $referral_id, $fid], null, $referral_id);
    } elseif ($giftReferral) {

        $usResult = $db->get('users_information', '*', ['user_id' => $referral_id]);
        $old_balance = $usResult['balance'];
        $new_balance = $old_balance + $settings['gift_referral'];
        insertTransaction('gift', $referral_id, $old_balance, $new_balance, $settings['gift_referral'], 'GiftJoin');

        user_set_data(['gift[+]' => $settings['gift_referral'], 'referral[+]' => 1, 'gift_referral[+]' => $settings['gift_referral']], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'join_date' => time()]);
            StartGift($fid);
        }

        sm_user(['gift', 3, $settings['gift_referral'], $referral_id, $fid], null, $referral_id);
    } elseif ($gift_payment) {
        user_set_data(['referral[+]' => 1], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'referral_id' => $referral_id, 'join_date' => time()]);
            StartGift($fid);
        } else {
            $db->update('users_information', ['referral_id' => $referral_id, 'join_date' => time()], ['user_id' => $fid]);
        }
        sm_user(['gift', 2, $settings['gift_payment'], $referral_id, $fid], null, $referral_id);
    }
}

function orderlist(array $result)
{
    global $media;
    $tx = null;
    foreach ($result as $row) {
        $tx .= $media->text('last_order_row', $row);
    }
    return $tx;
}

function transactionslist(array $result)
{
    global $media;
    $tx = null;
    foreach ($result as $row) {
        $tx .= $media->text('last_payment_row', $row);
    }
    return $tx;
}

function insertTransaction(string $type, string $id, string $old, string $new, string $amount, string $type2, int $admin = 0)
{
    global $db;

    if (!is_numeric($id) || !is_numeric($amount) || !is_numeric($old) || !is_numeric($new)) {
        return false;
    }

    $data = [
        'user_id' => (int)$id,
        'status' => 1,
        'type' => $type,
        'amount' => (int)$amount,
        'data[JSON]' => [
            'old' => (int)$old,
            'new' => (int)$new,
            'amount' => (int)$amount,
            'type' => $type2,
            'admin' => (int)$admin
        ],
        'date' => time(),
        's_date' => time(),
    ];

    try {
        $db->insert('transactions', $data);
        if (!$db->id()) {
            return false;
        }
        return true;
    } catch (Exception $e) {
        file_put_contents('error.log', "insertTransaction error: " . $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}

function get_user(int|string|null $id, string $type = 'user_id')
{
    global $db;
    if ($id === null) {
        return null;
    }
    return $db->get('users_information', '*', [$type => $id]);
}

function user_set_step(string $step = 'none', ?string $id = null)
{
    global $db, $fid;
    $fid = ($id == null) ? $fid : $id;
    $db->update('users_information', ['step' => $step], ['user_id' => $fid]);
}

function user_set_data(array $data, ?string $id = null)
{
    global $db, $fid;
    $userId = ($id === null) ? $fid : $id;

    if (!is_numeric($userId)) {
        return false;
    }

    if (!is_array($data) || empty($data)) {
        return false;
    }

    try {
        if (!$db->update('users_information', $data, ['user_id' => $userId])) {
            return false;
        }
    } catch (Exception $e) {
        file_put_contents('error.log', "user_set_data error: " . $e->getMessage() . "\n", FILE_APPEND);
        return false;
    }
}

function add_tranaction(string $type, string $id, string $amount, array $data = [])
{
    global $db;
    $db->insert('transactions', [
        'user_id' => $id,
        'status' => 2,
        'type' => $type,
        'amount' => $amount,
        'data[JSON]' => $data,
        'date' => time(),
        's_date' => time(),
    ]);
    $code  = $db->id();
    return $code;
}

function check_daily_payment_limit($user_id, $amount, $payment_card)
{
    global $db;

    $daily_limit = get_option('daily_limit', 200000);

    if ((!empty($payment_card) && $payment_card !== '0' && $payment_card !== 'wait')
        || $daily_limit === 0 || $daily_limit === '0'
    ) {
        return [
            'allowed' => true,
            'daily_total' => 0,
            'limit' => 0,
            'remaining' => 0
        ];
    }

    $today_start = strtotime('today');
    $today_end = strtotime('tomorrow') - 1;

    $transactions = $db->select('transactions', ['amount', 'getway'], [
        'user_id' => $user_id,
        'type' => 'payment',
        'status' => 1,
        'date[>=]' => $today_start,
        'date[<=]' => $today_end
    ]);

    $daily_total = 0;
    if ($transactions) {
        foreach ($transactions as $transaction) {
            $gateway_type = 'IRT';

            if ($transaction['getway'] && $transaction['getway'] !== 'offline') {
                $gateway_info = $db->get('payment_gateways', 'type', ['file' => $transaction['getway']]);
                if ($gateway_info) {
                    $gateway_type = $gateway_info;
                }
            }

            if ($gateway_type === 'IRT') {
                $daily_total += (int)$transaction['amount'];
            }
        }
    }

    $daily_total = (int)$daily_total;
    $amount = (int)$amount;

    $new_total = $daily_total + $amount;
    $allowed = $new_total <= $daily_limit;
    $remaining = max(0, $daily_limit - $daily_total);

    return [
        'allowed' => $allowed,
        'daily_total' => $daily_total,
        'limit' => $daily_limit,
        'remaining' => $remaining,
        'new_total' => $new_total
    ];
}

function up_price($price, $percent)
{
    return $price + ($price * $percent / 100);
}

function get_DIFF_TIME()
{
    return (get_option('DIFF_TIME', 0) * 60 * 60);
}

function get_settings(&$settings)
{
    global $db;
    $result = $db->select('setting_options', '*');
    foreach ($result as $row) {
        $settings[$row['option_key']] = $row['option_value'];
    }
}


function convertnumber($input)
{
    if (empty($input)) {
        return $input;
    }

    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $num = range(0, 9);

    if (strpos($input, "\n") !== false) {
        $lines = explode("\n", $input);
        $result = [];
        foreach ($lines as $line) {
            $result[] = preg_replace_callback('/[۰-۹٠-٩0-9]+/', function ($matches) use ($persian, $arabic, $num) {
                $number = $matches[0];
                $number = str_replace($persian, $num, $number);
                $number = str_replace($arabic, $num, $number);
                return $number;
            }, $line);
        }
        return implode("\n", $result);
    }

    if (preg_match('/^[۰-۹٠-٩0-9]+$/', $input)) {
        $output = str_replace($persian, $num, $input);
        $output = str_replace($arabic, $num, $output);
        return (int)$output;
    }

    return preg_replace_callback('/[۰-۹٠-٩0-9]+/', function ($matches) use ($persian, $arabic, $num) {
        $number = $matches[0];
        $number = str_replace($persian, $num, $number);
        $number = str_replace($arabic, $num, $number);
        return $number;
    }, $input);
}


function nformat(float $number, $number_float = null, $decimal = '.')
{
    $number_float = (isset($number_float)) ? $number_float : get_option('number_float', 0);
    $number_float = max(0, (int) $number_float);
    $result = number_format($number, max($number_float, 10), $decimal, '');

    if (strpos($result, $decimal) !== false) {
        [$integer, $fraction] = explode($decimal, $result, 2);
        $fraction = substr($fraction, 0, $number_float);
        $fraction = rtrim($fraction, '0');
        $result = $integer . ($fraction !== '' ? $decimal . $fraction : '');
    }

    return $result;
}

function row_chunk($array = [], $sizes = [])
{
    $result = [];
    $index = 0;
    $size_count = count($sizes);

    $array = array_merge(...$array);

    while ($index < count($array)) {
        foreach ($sizes as $size) {
            $result[] = array_slice($array, $index, $size);
            $index += $size;
            if ($index >= count($array)) break;
        }
    }

    return $result;
}


function off($off)
{
    return str_replace([0, 1], ['❌', '✅'], $off ?? '');
}


function escapeHtml($text)
{
    return str_replace(['&', '>', '<'], ['&amp;', '&gt;', '&lt;'], $text);
}

function type_text($text, $type = 'none', $href = null)
{
    switch ($type) {
        case 'b':
            $t = "<b>" . escapeHtml($text) . "</b>";
            break;
        case 'i':
            $t = "<i>" . escapeHtml($text) . "</i>";
            break;
        case 'u':
            $t = "<u>" . escapeHtml($text) . "</u>";
            break;
        case 'a':
            $t = "<a href='" . $href . "'>" . escapeHtml($text) . "</a>";
            break;
        case 'm':
            $t = "<a href='tg://user?id=" . $href . "'>" . escapeHtml($text) . "</a>";
            break;
        case 'c':
            $t = "<code>" . escapeHtml($text) . "</code>";
            break;
        case 's':
            $t = "<tg-spoiler>" . escapeHtml($text) . "</tg-spoiler>";
            break;
        default:
            $t = $text;
            break;
    }
    return $t;
}


function save_update_log(array $data): string
{
    $key = bin2hex(random_bytes(16));
    $data['key']       = $key;
    $data['timestamp'] = time();
    file_put_contents(
        ROOTPATH . '/temp/ul_' . $key . '.json',
        json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
    return $key;
}

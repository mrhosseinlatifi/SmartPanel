<?php
http_response_code(200);

require_once __DIR__ . '/bot_file/function/helpers.php';

$telegramRanges = ['149.154.160.0/20', '91.108.4.0/22'];
$candidates = [$_SERVER['REMOTE_ADDR'] ?? ''];
foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_AR_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
    if (!empty($_SERVER[$header])) {
        $candidates = array_merge($candidates, array_map('trim', explode(',', $_SERVER[$header])));
    }
}
$fromTelegram = false;
foreach ($candidates as $candidate) {
    $fromTelegram = $fromTelegram || ip_in_cidrs($candidate, $telegramRanges);
}

if (!$fromTelegram) {
    exit(include "page.php");
} elseif (($_SERVER['HTTPS'] ?? 'off') === 'off' && ($_SERVER['SERVER_PORT'] ?? 0) != 443 && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') {
    exit(include "page.php");
}
$update_raw = file_get_contents('php://input');

$secret_token = isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']) ? $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] : null;
if ($secret_token) {
    require_once __DIR__ . '/config.php';

    if (!is_string($secret_token) || $secret_token === '*SEC*' || !hash_equals(sec_code, md5($secret_token))) {
        exit(include __DIR__ . '/page.php');
    }

    $webhook_mode = defined('WEBHOOK_MODE') ? WEBHOOK_MODE : 'direct';
    if ($webhook_mode === 'curl') {
        require_once __DIR__ . '/media/messages.php';
        $relay_address = $_SERVER['SERVER_ADDR'] ?? $_SERVER['LOCAL_ADDR'] ?? null;
        if (!is_string($relay_address) || filter_var($relay_address, FILTER_VALIDATE_IP) === false) {
            error_log(media_text('diagnostics.webhook_local_address_missing'));
            http_response_code(503);
            exit;
        }
        if (strpos($relay_address, ':') !== false) {
            $relay_address = '[' . $relay_address . ']';
        }
        $relay_time = (string) time();
        $relay_signature = hash_hmac('sha256', $relay_time . "\n" . $update_raw, Token . ':' . sec_code);
        $base_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
        $url = 'https://' . $_SERVER['HTTP_HOST'] . $base_path . '/bot_file/index.php';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POSTFIELDS => $update_raw,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CONNECT_TO => ['::' . $relay_address . ':'],
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-Telegram-Bot-Api-Secret-Token: ' . $secret_token,
                'X-SmartPanel-Relay-Time: ' . $relay_time,
                'X-SmartPanel-Relay-Signature: ' . $relay_signature,
            ],
        ]);
        curl_exec($ch);
        if (curl_errno($ch)) {
            error_log(media_text('diagnostics.webhook_curl_failed', ['error' => curl_error($ch)]));
        } elseif (curl_getinfo($ch, CURLINFO_HTTP_CODE) >= 400) {
            error_log(media_text('diagnostics.webhook_http_error', ['status' => curl_getinfo($ch, CURLINFO_HTTP_CODE)]));
        }
        curl_close($ch);
        exit;
    }

    ignore_user_abort(true);
    header('Connection: close');
    header('Content-Length: 0');
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }

    $webhook_secret_token = $secret_token;
    $webhook_internal_request = true;
    $GLOBALS['raw_update'] = $update_raw;
    unset($telegramRanges, $candidates, $candidate, $fromTelegram, $header, $update_raw, $secret_token, $webhook_mode);

    require __DIR__ . '/bot_file/index.php';
} else {
    exit(include "page.php");
}

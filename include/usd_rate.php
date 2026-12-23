<?php

require_once dirname(__DIR__) . '/bot_file/function/helpers.php';
require_once dirname(__DIR__) . '/media/messages.php';

function fetch_usd_rate()
{
    $rate = _usd_from();
    if ($rate > 0) {
        return $rate;
    }
    error_log(media_text('diagnostics.usd_rate_request_failed'));
    return 0;
}

function _usd_from()
{
    $ch = curl_init('https://apiv2.nobitex.ir/market/stats?srcCurrency=usdt');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SmartPanelBot)',
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $resp = curl_exec($ch);
    $err  = curl_errno($ch);
    curl_close($ch);

    if ($err || !$resp) {
        return 0;
    }

    $data = json_decode($resp, true);
    if (($data['status'] ?? '') === 'ok') {
        $rial = (float) str_replace(',', '', $data['stats']['usdt-rls']['latest'] ?? 0);
        $rate = (float) num_round($rial / 10, 4);
        return $rate > 0 ? $rate : 0;
    }
    return 0;
}

function apply_usd_rate_update($new_rate, bool $fetched = true)
{
    update_option('usd_rate', $new_rate);
    if ($fetched) {
        update_option('usd_rate_last_update', time());
    }

    if ((int) get_option('auto_starz_rate', 0)) {
        $starz_usd = (float) get_option('starz_rate_usd', 0);
        if ($starz_usd > 0) {
            $starz_rate = $starz_usd * $new_rate;
            update_option('starz_rate', $fetched ? num_round($starz_rate, 0) : round($starz_rate));
        }
    }
}

function refresh_usd_rate()
{
    $new_rate = fetch_usd_rate();
    if ($new_rate > 0) {
        apply_usd_rate_update($new_rate);
    }
    return $new_rate;
}

function run_auto_usd_rate_update($bot, $db)
{
    if (get_option('usd_rate_mode', 'manual') !== 'auto') {
        return;
    }

    $usd_interval = (int) get_option('usd_rate_interval', 60);
    $usd_last = (int) get_option('usd_rate_last_update', 0);
    if (time() - $usd_last < $usd_interval * 60) {
        return;
    }

    $old_rate = get_option('usd_rate', 0);
    $new_rate = refresh_usd_rate();
    if ($new_rate > 0) {
        notify_admins_usd_rate($bot, $db, $old_rate, $new_rate);
    } else {
        error_log(media_text('diagnostics.cron_usd_rate_failed'));
    }
}

function notify_admins_usd_rate($bot, $db, $old_rate, $new_rate)
{
    global $media_admin;

    $admins = $db->select('admins', ['user_id', 'access']);
    if (!$admins) {
        return;
    }

    $auto_starz = (int) get_option('auto_starz_rate', 0);
    $starz_rate = get_option('starz_rate', 0);
    $msg = $media_admin->atext('usd_rate_auto_notify', [$new_rate, $old_rate, $auto_starz, $starz_rate]);

    foreach ($admins as $admin) {
        $access = json_decode((string) $admin['access'], true) ?: [];
        if (empty(admin_allowed_notifications($access, $admin['user_id'])['notification_price'])) {
            continue;
        }
        $bot->sm($admin['user_id'], $msg);
    }
}

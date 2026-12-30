<?php
define('maindir', dirname(__DIR__, 2));
require_once maindir . "/config.php";

require_once ROOTPATH . "/bot_file/function/function_tel.php";
require_once ROOTPATH . "/include/db.php";
require_once ROOTPATH . "/include/hkbot.php";
require_once ROOTPATH . "/include/jdf.php";
require_once ROOTPATH . '/api/api.php';
require_once ROOTPATH . '/media/index.php';

const ORDER_DISPATCH_MAX = 3;

function cron_api_info($name)
{
    global $db;

    static $apis = [];
    if (!array_key_exists($name, $apis)) {
        $apis[$name] = $db->get('apis', '*', ['name' => $name]);
    }
    return $apis[$name];
}

function order_recover_dispatches(): void
{
    global $db;

    $stale = $db->select('orders', ['id'], ['status' => 'sending', 'dispatch_claimed_at[<=]' => time() - 300, 'LIMIT' => 100]);
    foreach ($stale as $order) {
        order_change_status($order['id'], ['sending'], 'needs_review', [
            'provider_result[JSON]' => ['error' => media_text('jobs.dispatch_interrupted')],
        ], null, '0');
    }
}

function order_process_dispatch(array $order, api $api): void
{
    global $db;

    $id = $order['id'];
    $now = time();
    $unknown_after = max(1, (int) get_option('order_unknown_days', 15)) * 86400;
    if (!$order['dispatch_attempts'] && !$order['dispatch_next_at'] && $now - $order['date'] >= $unknown_after) {
        order_change_status($id, ['pending'], 'needs_review', [
            'provider_result[JSON]' => ['error' => media_text('jobs.dispatch_stale')],
        ], null, '0');
        return;
    }
    $claim = $db->update('orders', ['status' => 'sending', 'dispatch_claimed_at' => $now, 'dispatch_attempts[+]' => 1], [
        'id' => $id, 'status' => 'pending', 'code_api' => '0', 'dispatch_attempts[<]' => ORDER_DISPATCH_MAX,
        'dispatch_next_at[<=]' => $now,
    ]);
    if (!$claim->rowCount()) {
        return;
    }

    $attempt = (int) $order['dispatch_attempts'] + 1;
    $supplier = cron_api_info($order['api']);
    $details = json_decode($order['extra_data'] ?? '', true) ?: [];
    $service = $details['product']['service_id'] ?? null;
    if (!$supplier || !$supplier['status'] || !$supplier['smart_panel'] || !$service) {
        $result = ['result' => false, 'definitive' => true, 'error' => media_text('jobs.supplier_unavailable')];
    } else {
        try {
            $result = $api->add_order($supplier, $service, $order['link'], $order['count'], $details['comments'] ?? null);
        } catch (Throwable $error) {
            log_diagnostic_once('orders.dispatch.' . $order['api'], media_text('diagnostics.order_dispatch_failed', ['order' => $id, 'error' => $error->getMessage()]));
            $result = ['result' => false, 'definitive' => false, 'error' => media_text('jobs.dispatch_uncertain')];
        }
    }

    if (!empty($result['result'])) {
        order_change_status($id, ['sending'], 'pending', [
            'code_api' => $result['order'], 'sent_at' => time(), 'last_checked_at' => 0, 'dispatch_claimed_at' => 0,
            'provider_result[JSON]' => ['status' => 'accepted'],
        ], null, '0');
        return;
    }

    $error = ['error' => mb_substr((string) ($result['error'] ?? media_text('jobs.dispatch_uncertain')), 0, 1000)];
    if (empty($result['definitive']) || $attempt >= ORDER_DISPATCH_MAX) {
        $status = !empty($result['definitive']) ? 'send_failed' : 'needs_review';
        order_change_status($id, ['sending'], $status, ['provider_result[JSON]' => $error], null, '0');
        return;
    }

    $db->update('orders', ['status' => 'pending', 'dispatch_claimed_at' => 0, 'dispatch_next_at' => time() + 60 * $attempt,
        'provider_result[JSON]' => $error], ['id' => $id, 'status' => 'sending', 'dispatch_claimed_at' => $now]);
}

function order_check_page(array $where, int $limit, int $interval): array
{
    global $db;

    $where += ['status' => ['pending', 'in progress'], 'code_api[!]' => '0', 'last_checked_at[<=]' => time() - $interval,
        'ORDER' => ['last_checked_at' => 'ASC', 'id' => 'ASC'], 'LIMIT' => $limit];
    return $db->select('orders', '*', $where) ?: [];
}

function order_claim_check(array $order, int $interval, int $timestamp): bool
{
    global $db;

    return (bool) $db->update('orders', ['last_checked_at' => $timestamp], [
        'id' => $order['id'], 'status' => ['pending', 'in progress'], 'code_api' => $order['code_api'],
        'last_checked_at[<=]' => $timestamp - $interval,
    ])->rowCount();
}

function order_process_provider_status(array $order, array $response): void
{
    $remote = strtolower(trim((string) ($response['status'] ?? '')));
    $changes = ['provider_result[JSON]' => ['status' => $remote]];
    foreach (['remains', 'start_count', 'charge'] as $name) {
        if (isset($response[$name]) && is_numeric($response[$name]) && num_calc($response[$name]) >= 0) {
            $changes['provider_result[JSON]'][$name] = num_db($response[$name]);
        }
    }
    if (isset($response['currency']) && is_string($response['currency']) && preg_match('/^[A-Za-z]{3}$/D', $response['currency'])) {
        $changes['provider_result[JSON]']['currency'] = strtoupper($response['currency']);
    }

    $status = match ($remote) {
        'in progress' => 'in progress',
        'completed' => 'completed',
        'canceled', 'cancelled', 'refunded' => 'canceled',
        'partial' => 'partial',
        default => null,
    };
    if ($status === null || $order['status'] === $status || ($status === 'partial' && !isset($changes['provider_result[JSON]']['remains']))) {
        return;
    }

    $refund = match ($status) {
        'canceled' => $order['price'],
        'partial' => order_refund_amount($order, $response['remains']),
        default => null,
    };
    $from = $status === 'in progress' ? ['pending'] : ['pending', 'in progress'];
    $changed = order_change_status($order['id'], $from, $status, $changes, $refund, (string) $order['code_api']);
    notify_referral_commission($changed['commission'] ?? null);
}

function order_check_supplier_batch(array $supplier, array $orders, int $interval, api $api): void
{
    $batch = [];
    $claimed_at = time();
    foreach ($orders as $order) {
        if (order_claim_check($order, $interval, $claimed_at)) {
            $batch[$order['code_api']] = $order;
        }
    }
    if (!$batch) {
        return;
    }

    $result = $api->status_multi($supplier, array_keys($batch));
    if (empty($result['result']) || !is_array($result['data'] ?? null)) {
        return;
    }
    foreach ($result['data'] as $provider_id => $response) {
        if (isset($batch[$provider_id]) && is_array($response)) {
            order_process_provider_status($batch[$provider_id], $response);
        }
    }
}

function run_order_worker(): void
{
    global $db, $api;

    $deadline = microtime(true) + 35;
    $dispatch_deadline = microtime(true) + 12;
    order_recover_dispatches();
    $dispatch_limit = 50 * max(1, (int) get_option('add_order_rounds', 1));
    $due = $db->select('orders', '*', ['status' => 'pending', 'code_api' => '0', 'api[!]' => 'noapi', 'dispatch_attempts[<]' => ORDER_DISPATCH_MAX,
        'dispatch_next_at[<=]' => time(), 'ORDER' => ['dispatch_next_at' => 'ASC', 'id' => 'ASC'], 'LIMIT' => $dispatch_limit]);
    foreach ($due as $order) {
        if (microtime(true) >= $dispatch_deadline) {
            break;
        }
        order_process_dispatch($order, $api);
    }

    $interval = max(60, (int) get_option('order_check_interval_min', 10) * 60);
    $batch_limit = max(1, (int) get_option('limit_multi', 50));
    $rounds = max(1, (int) get_option('multi_check_rounds', 3));
    $multi = $db->select('apis', '*', ['multi' => 1, 'smart_panel' => 1, 'status' => 1]);
    $excluded = ['noapi'];
    foreach ($multi as $supplier) {
        $excluded[] = $supplier['name'];
        for ($round = 0; $round < $rounds && microtime(true) < $deadline; $round++) {
            $batch = order_check_page(['api' => $supplier['name']], $batch_limit, $interval);
            order_check_supplier_batch($supplier, $batch, $interval, $api);
            if (count($batch) < $batch_limit) {
                break;
            }
        }
    }

    $single_limit = max(1, (int) get_option('limit', 100));
    $single_rounds = max(1, (int) get_option('single_check_rounds', 1));
    $unknown_after = max(1, (int) get_option('order_unknown_days', 15)) * 86400;
    for ($round = 0; $round < $single_rounds && microtime(true) < $deadline; $round++) {
        $orders = order_check_page(['api[!]' => $excluded], $single_limit, $interval);
        foreach ($orders as $order) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $details = json_decode($order['provider_result'] ?? '', true) ?: [];
            $since = max((int) $order['date'], (int) $order['sent_at'], (int) ($details['recheck_at'] ?? 0));
            if (time() - $since >= $unknown_after) {
                order_change_status($order['id'], ['pending', 'in progress'], 'needs_review', [
                    'provider_result[JSON]' => ['error' => media_text('jobs.status_uncertain')],
                ], null, (string) $order['code_api']);
                continue;
            }
            $supplier = cron_api_info($order['api']);
            if (!order_claim_check($order, $interval, time()) || !$supplier || !$supplier['status'] || !$supplier['smart_panel']) {
                continue;
            }
            $result = $api->status($supplier, $order['code_api']);
            if (!empty($result['result']) && is_array($result['data'] ?? null)) {
                order_process_provider_status($order, $result['data']);
            }
        }
        if (count($orders) < $single_limit) {
            break;
        }
    }
}

function order_flush_notifications(): void
{
    global $db;

    $deadline = microtime(true) + 8;
    $pending = $db->select('orders', ['id'], ['notice_pending' => 1, 'notice_next_at[<=]' => time(), 'ORDER' => ['notice_next_at' => 'ASC', 'id' => 'ASC'], 'LIMIT' => 40]);
    foreach ($pending as $order) {
        if (microtime(true) >= $deadline) {
            break;
        }
        try {
            order_publish_status($order['id']);
        } catch (Throwable $error) {
            log_diagnostic_once('orders.notice', media_text('diagnostics.order_notice_failed', ['order' => $order['id'], 'error' => $error->getMessage()]));
        }
    }
}

function order_repair_user_receipt_history(): void
{
    global $db;

    $after = (int) get_option('order_user_receipt_scan_after', 0);
    if ($after < 0) {
        return;
    }
    $limit = 20;
    $deadline = microtime(true) + 4;
    $rows = $db->select('orders', 'id', ['id[>]' => $after, 'receipt_messages[~]' => '"user"',
        'ORDER' => ['id' => 'ASC'], 'LIMIT' => $limit]) ?: [];
    $last = $after;
    foreach ($rows as $id) {
        if (microtime(true) >= $deadline || !order_repair_stored_user_receipt($id)) {
            break;
        }
        $last = (int) $id;
    }

    if (count($rows) < $limit && (!$rows || $last === (int) end($rows))) {
        $last = -1;
    }
    if ($last !== $after) {
        update_option('order_user_receipt_scan_after', (string) $last);
    }
}

check_cron_token(true);
runtime_perf_begin('orders');

$ran = order_worker_lock(function () {
    global $api, $media, $bot, $idbot;

    define('DIFF_TIME', get_DIFF_TIME());
    $api = new api(18, 5);
    $media = new media();
    $bot = new hkbot(Token);
    $idbot = get_option('bot_username', '');
    if ($idbot === '') {
        $idbot = $bot->me()['result']['username'] ?? '';
        if ($idbot !== '') {
            update_option('bot_username', $idbot);
        }
    }
    run_order_worker();
    order_flush_notifications();
    update_option('last_cron_orders', time());
    order_repair_user_receipt_history();
    return true;
});
echo media_text($ran ? 'common.ok' : 'jobs.locked');

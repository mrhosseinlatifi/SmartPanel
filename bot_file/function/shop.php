<?php

// Keep legacy JSON names with padded edges selectable without rewriting rows or their IDs.
function catalog_by_name(string $table, string $name, array $scope = [], string $columns = '*')
{
    global $db;

    $name = trim_catalog_name($name);
    if ($name === '') {
        return null;
    }
    $match = $db->get($table, $columns, $scope + ['name' => js($name)]);
    if ($match) {
        return $match;
    }
    foreach ($db->select($table, ['id', 'name'], $scope + ['ORDER' => ['id' => 'ASC']]) ?: [] as $row) {
        if (catalog_display_name($row['name']) === $name) {
            return $columns === 'id' ? $row['id'] : $db->get($table, $columns, $scope + ['id' => $row['id']]);
        }
    }

    return null;
}

function price_once($min, $max, $price = 0, $type = 'default')
{
    if ($price == 0) {
        return $price;
    } else {
        if ($min == 1 and $max == 1) {
            return num_calc($price);
        } elseif ($type == 'package') {
            return num_calc($price);
        } else {
            # price is per 1000 units; keep the decimals
            return num_calc(num_calc($price) / 1000);
        }
    }
}

# invoice rounding step in toman (option invoice_round) while the switch invoice_round_on is on, else 0; totals are always rounded up
function invoice_round_step()
{
    if (!get_option('invoice_round_on', 1)) {
        return 0;
    }
    return max(0, num_calc(get_option('invoice_round', 0)));
}

function order_for_update($id): ?array
{
    global $db;

    $row = $db->query('SELECT * FROM <orders> WHERE id = :id FOR UPDATE', [':id' => (int) $id])->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function place_checkout_order(array $request_user, array $draft, array $product, string $first_name): array
{
    global $db;

    $product_info = ['category' => getCategoryHierarchy($product['category_id'], true), 'product' => json_decode($product['name'])];
    $pricing = $draft['pricing'] ?? [];
    if (($pricing['settlement'] ?? 'irt') !== 'irt' || num_calc($pricing['scale'] ?? 1) !== 1.0
        || (($pricing['currency'] ?? null) === 'usd' && num_calc($pricing['usd_rate'] ?? 0) <= 0)) {
        return ['state' => 'unavailable'];
    }
    $cost_columns = order_columns($product, $draft['count'], $pricing['usd_rate'] ?? null);
    $supplier_id = $product['api'] === 'noapi' ? null : $db->get('apis', 'id', ['name' => $product['api']]);
    return wallet_transaction(function () use ($db, $request_user, $draft, $product, $product_info, $cost_columns, $supplier_id, $pricing, $first_name) {
        if ($product['api'] !== 'noapi' && (!$supplier_id || !$db->query(
            'SELECT id FROM <apis> WHERE id = :id AND name = :name AND status = 1 FOR UPDATE',
            [':id' => $supplier_id, ':name' => $product['api']]
        )->fetchColumn())) {
            return ['state' => 'unavailable'];
        }

        $user = wallet_user_for_update($request_user['user_id']);
        if (!$user || $user['step'] !== 'sefaresh' || $user['data'] !== $request_user['data'] || $user['link'] !== $request_user['link']) {
            return ['state' => 'stale'];
        }

        $amount = $draft['price'];
        $discount = null;
        if (!empty($draft['order_code'])) {
            $discount = order_code_check($draft['order_code'], $user['user_id'], $amount, $product);
            if (!is_array($discount)) {
                return clear_checkout_discount($user['user_id'], $draft, $discount);
            }
            $amount = $discount['final'];
        }
        if (num_calc($user['balance']) < num_calc($amount)) {
            return ['state' => 'balance', 'amount' => $amount, 'discount' => $discount !== null];
        }
        if ($discount && !gift_code_use($discount['gift'], $user['user_id'])) {
            return clear_checkout_discount($user['user_id'], $draft, 'order_code_failed');
        }

        $extra = ['product' => ['id' => $product['id'], 'service_id' => $product['service']]];
        if (isset($pricing['currency'])) {
            $extra['pricing'] = ['currency' => $pricing['currency']];
            if ($pricing['currency'] === 'usd') {
                $extra['pricing']['usd_rate'] = num_calc($pricing['usd_rate']);
            }
        }
        if (!empty($draft['comments'])) {
            $extra['comments'] = $draft['comments'];
        }
        if ($discount) {
            $extra['order_code'] = ['code' => $discount['gift']['code'], 'discount' => num_db($discount['discount']), 'price' => num_db($draft['price'])];
        }
        $waiting = $product['api'] !== 'noapi' && $product['confirm'] > 0 && $draft['count'] >= $product['confirm'];
        $order = [
            'status' => $waiting ? 'waiting' : 'pending', 'user_id' => $user['user_id'],
            'price' => num_db($amount), 'count' => $draft['count'], 'product[JSON]' => $product_info,
            'link' => $user['link'], 'date' => time(), 'api' => $product['api'], 'code_api' => '0', 'extra_data[JSON]' => $extra,
            'receipt_messages[JSON]' => ['managed' => true, 'user_notices' => []], 'notice_pending' => 1, 'notice_next_at' => time() + 30,
        ] + $cost_columns;
        $db->insert('orders', $order);
        $order_id = (int) $db->id();
        if (!$order_id) {
            throw new RuntimeException(media_text('diagnostics.order_insert_failed'));
        }
        $order['receipt_messages[JSON]']['admin_receipt'] = order_admin_receipt_body($order + ['id' => $order_id], $first_name);
        $db->update('orders', ['receipt_messages[JSON]' => $order['receipt_messages[JSON]']], ['id' => $order_id]);

        $db->update('users_information', [
            'balance[-]' => num_db($amount), 'amount_spent[+]' => num_db($amount), 'number_order[+]' => 1,
            'step' => 'none', 'link' => 'none', 'data[JSON]' => [],
        ], ['user_id' => $user['user_id']]);
        wallet_record_movement('orders', $user, $amount, 'buy');

        return ['state' => 'created', 'id' => $order_id, 'order' => $order];
    });
}

function clear_checkout_discount($user_id, array $draft, string $reason): array
{
    unset($draft['order_code']);
    user_set_data(['data[JSON]' => $draft], $user_id);
    return ['state' => 'discount', 'draft' => $draft, 'reason' => $reason];
}

function order_update_receipt_messages($id, callable $update): void
{
    global $db;

    wallet_transaction(function () use ($db, $id, $update) {
        $order = order_for_update($id);
        if ($order) {
            $messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
            $db->update('orders', ['receipt_messages[JSON]' => $update($messages)], ['id' => $id]);
        }
    });
}

function order_save_message($id, string $slot, $response, $fallback_chat = null): void
{
    $message_id = (int) ($response['result']['message_id'] ?? 0);
    $chat = $response['result']['chat']['id'] ?? $fallback_chat;
    if ($message_id <= 0 || !is_numeric($chat)) {
        return;
    }
    order_update_receipt_messages($id, function (array $messages) use ($slot, $chat, $message_id) {
        $messages[$slot] = ['chat' => (string) $chat, 'message' => $message_id,
            'reported_revision' => $messages[$slot]['reported_revision'] ?? null];
        if ($slot === 'user') {
            $messages[$slot]['registration_receipt'] = true;
        }
        return $messages;
    });
}

function user_order_status_label(string $status): string
{
    return match ($status) {
        'processing', 'in progress' => '♻️ در حال انجام',
        'completed' => '✅ تکمیل‌شده',
        'canceled' => '❌ لغوشده',
        'partial' => '💢 ناتمام',
        'unknown', 'unknow' => '❓ نامشخص',
        default => '⏳ در انتظار',
    };
}

function order_user_notice_type(string $status): ?string
{
    return match ($status) {
        'in progress' => 'order_go',
        'completed' => 'order_confirmation',
        'canceled' => 'order_cancel',
        'partial' => 'order_partial',
        default => null,
    };
}

function order_user_notices(array $order, array $messages): array
{
    if (isset($messages['user_notices'])) {
        return $messages['user_notices'];
    }
    // A pending order from an earlier version may still have its last notice to deliver.
    if (!empty($order['notice_pending']) && order_user_notice_type($order['status']) !== null) {
        return [$order['revision'] => ['status' => $order['status'],
            'refund_amount' => $order['refund_amount'] ?? null, 'at' => $order['closed_at'] ?? null]];
    }
    return [];
}

function order_deliver_user_notices(array $order, array $messages): bool
{
    global $bot, $media;

    $channel = get_option('channel_main', 0);
    foreach (order_user_notices($order, $messages) as $revision => $notice) {
        $public_order = ['id' => $order['id'], 'price' => $order['price'], 'notice_at' => $notice['at'],
            'discount' => order_discount_details($order)];
        $refund = $notice['refund_amount'];
        if ($notice['status'] === 'partial' && $refund === null) {
            $refund = order_refunds([(string) $order['id']], (int) $order['date'])[(string) $order['id']] ?? 0;
        }
        if ($notice['status'] === 'canceled' && $refund !== null) {
            $public_order['price'] = $refund;
        }
        $args = $notice['status'] === 'partial' ? [$public_order, $refund, $channel] : [$public_order, $channel];
        $response = $bot->sm($order['user_id'], $media->text(order_user_notice_type($notice['status']), $args));
        if (empty($response['ok']) && (int) ($response['error_code'] ?? 0) !== 403) {
            return false;
        }
        order_update_receipt_messages($order['id'], function (array $current) use ($revision) {
            $current['user_notices'] ??= [];
            unset($current['user_notices'][$revision]);
            return $current;
        });
    }
    return true;
}

function order_discount_details(array $order): ?array
{
    $extra = $order['extra_data[JSON]'] ?? json_decode($order['extra_data'] ?? '', true);
    $discount = $extra['order_code'] ?? null;
    if (!is_array($discount) || !isset($discount['code'], $discount['price'], $discount['discount']) || num_calc($discount['discount']) <= 0) {
        return null;
    }
    $discount['final'] = $order['price'];
    return $discount;
}

function order_discount_receipt_text(?array $discount, bool $show_code = true, bool $show_paid = true): string
{
    if ($discount === null) {
        return '';
    }
    $lines = ['💸 مبلغ قبل از تخفیف : ' . nformat($discount['price']) . ' تومان'];
    if ($show_code) {
        $lines[] = '🎟 کد تخفیف : <code>' . escapeHtml((string) $discount['code']) . '</code>';
    }
    $lines[] = '💰 مبلغ تخفیف : ' . nformat($discount['discount']) . ' تومان';
    if ($show_paid) {
        $lines[] = '✅ مبلغ پرداخت‌شده : ' . nformat($discount['final']) . ' تومان';
    }
    return implode("\n", $lines);
}

function order_user_receipt_text(array $order): string
{
    global $media;

    $product = $order['product[JSON]'] ?? (json_decode($order['product'] ?? '', true) ?: []);
    return $media->text('order_receipt_ok', [
        $order['link'], $order['count'], $order['price'], $order['id'], $product['product'] ?? '', $order['date'], order_discount_details($order),
    ]);
}

function order_reorder_keyboard(array $order): ?array
{
    global $media;

    return !empty($order['product_id']) ? $media->keys('reorder_link', $order['product_id']) : null;
}

function order_send_user_receipt(array $order): bool
{
    global $bot;

    $response = $bot->sm($order['user_id'], order_user_receipt_text($order), order_reorder_keyboard($order));
    if (!empty($response['ok'])) {
        order_save_message($order['id'], 'user', $response, $order['user_id']);
        return true;
    }
    return (int) ($response['error_code'] ?? 0) === 403;
}

function order_repair_stored_user_receipt($id): bool
{
    global $db;

    return db_named_lock('order_notice:' . $id, 0, function () use ($db, $id) {
        $order = $db->get('orders', '*', ['id' => $id]);
        $messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
        return empty($messages['user']) || order_repair_user_receipt($order, $messages['user']);
    }) === true;
}

function order_repair_user_receipt(array $order, array $receipt): bool
{
    global $bot;

    if (!empty($receipt['registration_receipt']) || (string) $receipt['chat'] !== (string) $order['user_id']) {
        return true;
    }
    $keyboard = order_reorder_keyboard($order) ?? ['inline_keyboard' => []];
    $result = $bot->edit_text($receipt['chat'], $receipt['message'], order_user_receipt_text($order), $keyboard);
    $description = strtolower($result['desc'] ?? '');
    $done = !empty($result['ok']) || str_contains($description, 'message is not modified')
        || in_array((int) ($result['error_code'] ?? 0), [400, 403], true);
    if ($done) {
        order_update_receipt_messages($order['id'], function (array $messages) use ($receipt) {
            if (($messages['user']['message'] ?? null) === $receipt['message']) {
                $messages['user']['registration_receipt'] = true;
            }
            return $messages;
        });
    }
    return $done;
}

function order_message_slots(array $messages, string $slot): array
{
    return array_filter($messages, fn ($key) => $key === $slot || str_starts_with((string) $key, $slot . ':'), ARRAY_FILTER_USE_KEY);
}

function order_save_admin_messages($id, string $slot, array $responses, ?int $revision = null, ?string $replace = null): array
{
    $saved = [];
    foreach (notice_message_refs($responses) as $message) {
        $saved[$slot . ':' . $message['chat']] = $message + ['reported_revision' => $revision];
    }
    if ($saved) {
        order_update_receipt_messages($id, function (array $messages) use ($saved, $replace) {
            if ($replace !== null) {
                unset($messages[$replace]);
            }
            return $saved + $messages;
        });
    }
    return $saved;
}

function order_admin_receipt_body(array $order, string $first_name): string
{
    global $media;

    $product = $order['product[JSON]'] ?? (json_decode($order['product'] ?? '', true) ?: []);
    return $media->atext('order_receipt', [
        'category' => implode("\n", (array) ($product['category'] ?? [])),
        'product' => $product['product'] ?? '',
        'first_name' => $first_name,
    ] + $order);
}

function order_send_initial_receipts(array $placed, array $product): void
{
    db_named_lock('order_notice:' . $placed['id'], 0, function () use ($placed, $product) {
        order_send_checkout_receipts($placed, $product);
    });
}

function order_send_checkout_receipts(array $placed, array $product): void
{
    global $settings, $section_status, $idbot, $db, $bot;

    $id = $placed['id'];
    $order = $placed['order'] + ['id' => $id];
    $current = $db->get('orders', ['receipt_messages', 'revision'], ['id' => $id]);
    $messages = json_decode($current['receipt_messages'], true) ?: [];
    $channel = $order['api'] === 'noapi' ? 'channel_order_noapi' : 'channel_order_api';
    if (!order_message_slots($messages, 'admin')) {
        $receipt = $messages['admin_receipt'];
        $keyboard = order_admin_keyboard($order);
        $responses = send_channel_notice($channel, fn ($target) => $bot->sm($target, $receipt, $keyboard));
        order_save_admin_messages($id, 'admin', $responses);
    }

    if (empty($messages['user'])) {
        order_send_user_receipt($order);
    }

    if (!empty($section_status['buy']['order_msg']) && !empty($settings['channel_ads'])) {
        $category = getCategoryHierarchy($product['category_id']);
        sm_channel('channel_ads', ['order_receipt_channel', $category, $product['name'], $order['count'], $order['price'], $idbot, order_discount_details($order)], ['successful_order', $idbot]);
    }
    $current = $db->get('orders', ['receipt_messages', 'revision'], ['id' => $id]);
    $messages = json_decode($current['receipt_messages'], true) ?: [];
    if ((int) $current['revision'] > 0) {
        $db->update('orders', ['notice_pending' => 1, 'notice_next_at' => 0], ['id' => $id]);
    } elseif (isset($messages['user']) && order_message_slots($messages, 'admin')) {
        $db->update('orders', ['notice_pending' => 0], ['id' => $id, 'revision' => 0]);
    }
}

function order_confirm_cancel_click(array &$messages, array $click, int $now): bool
{
    $admin = $click['admin'];
    $previous = $messages['cancel_confirmations'][$admin] ?? null;
    $update_id = $click['update_id'] ?? 0;
    if ($previous !== null && $previous['callback'] === $click['callback']) {
        return false;
    }
    if ($previous !== null && $previous['expires_at'] > $now) {
        return $update_id === 0 || $update_id > ($previous['update_id'] ?? 0);
    }

    $messages['cancel_confirmations'][$admin] = ['callback' => $click['callback'], 'update_id' => $update_id,
        'expires_at' => $now + 60];
    return false;
}

function order_change_status($id, array $from, string $status, array $changes = [], $refund = null, ?string $code = null, ?int $revision = null, ?array $cancel_click = null): ?array
{
    global $db;

    return wallet_transaction(function () use ($db, $id, $from, $status, $changes, $refund, $code, $revision, $cancel_click) {
        $order = order_for_update($id);
        if (!$order || !in_array($order['status'], $from, true)
            || ($code !== null && (string) $order['code_api'] !== $code)
            || ($revision !== null && (int) $order['revision'] !== $revision)) {
            return null;
        }
        $messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
        if ($status === 'canceled' && $cancel_click !== null && !order_confirm_cancel_click($messages, $cancel_click, time())) {
            $db->update('orders', ['receipt_messages[JSON]' => $messages], ['id' => $id]);
            return ['cancel_confirmation_required' => true];
        }

        order_apply_status($order, $status, $changes, $refund);
        if ($status === 'completed') {
            $user = $db->get('users_information', ['user_id', 'referral_id'], ['user_id' => $order['user_id']]);
            $order['commission'] = $user ? record_referral_commission($user, $order['price'], 'order') : null;
        }
        return $order;
    });
}

// Caller holds the order row lock inside the wallet transaction.
function order_apply_status(array $order, string $status, array $changes = [], $refund = null, bool $notify_user = true): void
{
    global $db;

    $id = $order['id'];
    $fields = ['status' => $status, 'notice_pending' => 1, 'notice_next_at' => 0, 'revision[+]' => 1] + $changes;
    if (in_array($status, ['completed', 'canceled', 'partial', 'unknown'], true)) {
        $fields['closed_at'] = time();
    }
    if ($refund !== null) {
        $amount = num_db(min(num_calc($order['price']), max(0, num_calc($refund))));
        $fields['refund_amount'] = $amount;
        if ($amount > 0) {
            $user = wallet_user_for_update($order['user_id']);
            if (!$user) {
                throw new RuntimeException(media_text('diagnostics.order_wallet_missing', ['order' => $id]));
            }
            $db->update('users_information', ['balance[+]' => $amount, 'amount_spent[-]' => $amount], ['user_id' => $order['user_id']]);
            wallet_record_movement('orders_back', $user, $amount, $id);
        }
    }
    $messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
    $messages['user_notices'] = order_user_notices($order, $messages);
    if ($notify_user && order_user_notice_type($status) !== null) {
        $messages['user_notices'][$order['revision'] + 1] = ['status' => $status,
            'refund_amount' => $fields['refund_amount'] ?? null, 'at' => time()];
    }
    unset($messages['cancel_confirmations']);
    $fields['receipt_messages[JSON]'] = $messages;
    $db->update('orders', $fields, ['id' => $id]);
}

function delete_supplier(int $id, ?string $order_choice, ?string $product_choice): array
{
    global $db;

    $choices = [
        'unknown' => ['unknown', false, false],
        'complete_notify' => ['completed', true, false],
        'complete_silent' => ['completed', false, false],
        'cancel_refund' => ['canceled', true, true],
        'cancel_no_refund' => ['canceled', true, false],
    ];
    return order_worker_lock(fn () => wallet_transaction(function () use ($db, $id, $order_choice, $product_choice, $choices) {
        $supplier = $db->query('SELECT id, name FROM <apis> WHERE id = :id FOR UPDATE', [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        if (!$supplier) {
            return ['state' => 'missing'];
        }

        $name = $supplier['name'];
        $unresolved = ['pending', 'in progress', 'waiting', 'sending', 'send_failed', 'needs_review', 'processing', 'confirm', 'error'];
        $orders = ['api' => $name, 'status' => $unresolved];
        $has_orders = $db->has('orders', $orders);
        if ($has_orders && ($order_choice === null || !isset($choices[$order_choice]))) {
            return ['state' => 'orders', 'count' => $db->count('orders', $orders)];
        }
        $has_products = $db->has('products', ['api' => $name]);
        if ($has_products && !in_array($product_choice, ['delete', 'off', 'nothing'], true)) {
            return ['state' => 'products'];
        }

        $changed = 0;
        if ($has_orders) {
            [$status, $notify, $refund] = $choices[$order_choice];
            foreach ($db->select('orders', 'id', $orders + ['ORDER' => ['id' => 'ASC']]) as $order_id) {
                $order = order_for_update($order_id);
                if ($order && $order['api'] === $name && in_array($order['status'], $unresolved, true)) {
                    $refund_amount = $status === 'canceled' ? ($refund ? $order['price'] : 0) : null;
                    order_apply_status($order, $status, [], $refund_amount, $notify);
                    $changed++;
                }
            }
        }

        if ($product_choice === 'off') {
            $db->update('products', ['status' => 0], ['api' => $name]);
        } elseif ($product_choice === 'delete') {
            $db->query('DELETE FROM <product_settings> WHERE product_id IN (SELECT id FROM <products> WHERE api = :name)', [':name' => $name]);
            $db->delete('products', ['api' => $name]);
        }
        $db->delete('auto_updates', ['api_id' => $id]);
        $db->delete('setting_options', ['option_key' => 'supplier_currency_' . $id]);
        $db->delete('apis', ['id' => $id]);

        return ['state' => 'deleted', 'changed' => $changed];
    })) ?? ['state' => 'busy'];
}

function admin_finish_supplier_delete(array $draft): void
{
    check_allow('apis');
    if (isset($draft['order_choice'])) {
        check_allow('ch_order', 'sub');
    }
    try {
        $result = delete_supplier((int) $draft['id'], $draft['order_choice'] ?? null, $draft['product_choice'] ?? null);
    } catch (Throwable $error) {
        error_log(media_text('diagnostics.supplier_delete_failed', ['error' => $error->getMessage()]));
        sm_admin(['delete_api_failed']);
        return;
    }
    switch ($result['state']) {
        case 'orders':
            $draft['type_del'] = 'orders';
            admin_data(['step' => 'edit_api_4', 'data[JSON]' => $draft]);
            sm_admin(['delete_api_orders', $result['count']], ['edit_api_delete_orders']);
            break;
        case 'products':
            $draft['type_del'] = 'product';
            admin_data(['step' => 'edit_api_4', 'data[JSON]' => $draft]);
            sm_admin(['delete_api_products'], ['edit_api_delete_products']);
            break;
        case 'busy':
            sm_admin(['delete_api_busy']);
            break;
        case 'missing':
            admin_data(['step' => 'apis', 'data' => 'none']);
            sm_admin(['not_found_api'], ['api_panel']);
            break;
        case 'deleted':
            admin_data(['step' => 'apis', 'data' => 'none']);
            sm_admin(['delete_api_ok', $result['changed']], ['api_panel']);
            break;
    }
}

function order_admin_keyboard(array $order): array
{
    global $media;

    $id = (int) $order['id'];
    if ($order['status'] === 'waiting') {
        $keyboard = $media->akeys('order_api_confirm', [$id, 'pending']);
    } else {
        $keyboard = media_admin_instance()->akeys('order_status_actions', $order);
    }
    foreach ($keyboard['inline_keyboard'] as &$row) {
        foreach ($row as &$button) {
            if (preg_match('/^adminorderch_(?!check-)[a-z]+-\d+$/D', $button['callback_data'] ?? '')) {
                $button['callback_data'] .= '-' . (int) ($order['revision'] ?? 0);
            }
        }
        unset($button);
    }
    unset($row);
    return $keyboard;
}

function order_attach_provider_code(array $order, string $code): ?array
{
    global $db;

    return db_named_lock('provider_code:' . $order['api'] . ':' . $code, 3, function () use ($db, $order, $code) {
        if ($db->has('orders', ['api' => $order['api'], 'code_api' => $code, 'id[!]' => $order['id']])) {
            return null;
        }
        return order_change_status($order['id'], ['send_failed', 'needs_review'], 'pending', [
            'code_api' => $code, 'sent_at' => $order['dispatch_claimed_at'] ?: null, 'last_checked_at' => 0,
            'dispatch_claimed_at' => 0, 'provider_result[JSON]' => ['status' => 'verified', 'recheck_at' => time()],
        ], null, '0', (int) $order['revision']);
    });
}

function order_tracking_lines(array $order): string
{
    $lines = [];
    if ((string) ($order['code_api'] ?? '0') !== '0' && $order['code_api'] !== '') {
        $lines[] = media_text('common.order_provider_code', ['code' => escapeHtml((string) $order['code_api'])]);
    }
    if (!empty($order['sent_at'])) {
        $lines[] = media_text('common.order_sent_at', ['date' => jdate('Y/m/d H:i:s', $order['sent_at'])]);
    }
    if (!empty($order['closed_at'])) {
        $lines[] = media_text('common.order_closed_at', [
            'status' => order_status_label($order['status']),
            'date' => jdate('Y/m/d H:i:s', $order['closed_at']),
        ]);
    }
    $details = json_decode($order['provider_result'] ?? '', true) ?: [];
    if (isset($details['remains']) && in_array($order['status'], ['completed', 'canceled', 'partial'], true)) {
        $lines[] = media_text('common.order_remaining', ['count' => nformat($details['remains'], 0)]);
    }
    if (isset($details['start_count'])) {
        $lines[] = media_text('common.order_initial_count', ['count' => nformat($details['start_count'], 0)]);
    }
    if (!empty($order['refund_amount'])) {
        $lines[] = media_text('common.order_refund', ['amount' => nformat($order['refund_amount'])]);
    }
    return implode("\n", $lines);
}

function order_admin_status_message(array $order, ?string $receipt = null): string
{
    $status = order_status_label($order['status']);
    if ($receipt === null) {
        $product = json_decode($order['product'] ?? '', true) ?: [];
        $text = media_text('common.order_status_summary', [
            'order' => '#order_' . (int) $order['id'],
            'status' => $status,
            'product' => escapeHtml((string) ($product['product'] ?? '')),
            'count' => nformat($order['count'], 0),
            'amount' => nformat($order['price']),
            'link' => escapeHtml((string) $order['link']),
            'date' => jdate('Y/m/d H:i:s', $order['date']),
        ]);
    } else {
        $text = $receipt . "\n\n" . media_text('admin.order_receipt_status', ['status' => $status]);
    }
    $discount = order_discount_details($order);
    if ($discount !== null && ($receipt === null || !str_ends_with($receipt, "\n#discount_order"))) {
        $text .= "\n" . order_discount_receipt_text($discount, show_paid: false) . "\n#discount_order";
    }
    $detail = order_tracking_lines($order);
    if ($detail !== '') {
        $text .= "\n" . $detail;
    }
    if ($order['api'] !== 'noapi') {
        if ($receipt === null) {
            $text .= media_text('admin.order_supplier', ['name' => escapeHtml(api_display_name($order['api']))]);
        }
        $info = json_decode($order['provider_result'] ?? '', true) ?: [];
        if (!empty($info['error'])) {
            $text .= media_text('admin.order_dispatch_error', [
                'attempts' => (int) $order['dispatch_attempts'],
                'error' => escapeHtml(mb_substr($info['error'], 0, 400)),
            ]);
        }
    }
    return $receipt === null ? $text . media_text('admin.order_user', ['user' => $order['user_id']]) : $text;
}

function order_publish_status($id): void
{
    db_named_lock('order_notice:' . $id, 0, function () use ($id) {
        order_deliver_status($id);
    });
}

function order_deliver_status($id): void
{
    global $db, $bot;

    $order = $db->get('orders', '*', ['id' => $id, 'notice_pending' => 1, 'notice_next_at[<=]' => time()]);
    if (!$order) {
        return;
    }
    $messages = json_decode($order['receipt_messages'] ?? '', true) ?: [];
    $version = ['id' => $id, 'revision' => $order['revision']];
    $db->update('orders', ['notice_next_at' => time() + 60], $version);
    $registration_sent = empty($messages['managed']) || !empty($messages['user']) || order_send_user_receipt($order);
    $successful = $registration_sent && order_deliver_user_notices($order, $messages);
    $channel = $order['api'] === 'noapi' ? 'channel_order_noapi' : 'channel_order_api';
    $stored_admin_messages = order_message_slots($messages, 'admin') + order_message_slots($messages, 'error');
    if ($stored_admin_messages) {
        $recipients = channel_notice_admins($channel);
        $revoked = array_filter($stored_admin_messages, static function ($message) use ($recipients) {
            $chat = (string) ($message['chat'] ?? '');
            return !channel_is_custom($chat) && !in_array($chat, $recipients, true);
        });
        if ($revoked) {
            $messages = array_diff_key($messages, $revoked);
            order_update_receipt_messages($id, fn (array $current) => array_diff_key($current, $revoked));
        }
    }
    $revision = (int) $order['revision'];
    $issue = in_array($order['status'], ['send_failed', 'needs_review'], true);
    $reported = array_filter(order_message_slots($messages, 'error'), fn ($message) => (int) ($message['reported_revision'] ?? -1) === $revision);
    if ($issue && !$reported) {
        $instruction = $order['status'] === 'needs_review'
            ? media_text('admin.order_review_provider')
            : media_text('admin.order_review_resend');
        $text = order_admin_status_message($order) . $instruction;
        $keyboard = order_admin_keyboard($order);
        $responses = send_channel_notice('channel_errors', fn ($target) => $bot->sm($target, $text, $keyboard), $channel);
        $messages = array_diff_key($messages, order_save_admin_messages($id, 'error', $responses, $revision));
        $successful = $successful && (bool) $responses;
    }

    $admin_messages = order_message_slots($messages, 'admin');
    $admin_text = null;
    if ($admin_messages || !empty($messages['managed'])) {
        $receipt = $messages['admin_receipt'] ?? null;
        if ($receipt === null) {
            $member = $bot->getChatMember($order['user_id']);
            $receipt = order_admin_receipt_body($order, escapeHtml($member['user']['first_name']));
            order_update_receipt_messages($id, function (array $current) use ($receipt) {
                $current['admin_receipt'] = $receipt;
                return $current;
            });
        }
        $admin_text = order_admin_status_message($order, $receipt);
    }
    if (!empty($messages['managed']) && !$admin_messages) {
        $keyboard = order_admin_keyboard($order);
        $responses = send_channel_notice($channel, fn ($target) => $bot->sm($target, $admin_text, $keyboard));
        order_save_admin_messages($id, 'admin', $responses);
        $successful = $successful && (bool) $responses;
    }

    foreach ($admin_messages + order_message_slots($messages, 'error') as $slot => $message) {
        $keyboard = order_admin_keyboard($order);
        $admin_receipt = isset($admin_messages[$slot]);
        $text = $admin_receipt ? $admin_text : order_admin_status_message($order);
        $result = $bot->edit_text($message['chat'], $message['message'], $text, $keyboard);
        $description = strtolower($result['desc'] ?? '');
        if (empty($result['ok']) && !str_contains($description, 'message is not modified')) {
            $cannot_edit = str_contains($description, 'message to edit not found') || str_contains($description, "message can't be edited");
            $lost_access = (int) ($result['error_code'] ?? 0) === 403
                || str_contains($description, 'chat not found') || str_contains($description, 'not enough rights');
            if ($admin_receipt && channel_is_custom($message['chat']) && ($cannot_edit || $lost_access)) {
                $responses = send_channel_notice($channel, fn ($target) => $bot->sm($target, $text, $keyboard));
                $saved = order_save_admin_messages($id, 'admin', $responses, null, $slot);
                $successful = $successful && (bool) $saved;
                continue;
            }
            if ($cannot_edit) {
                $result = $bot->sm($message['chat'], $text, $keyboard);
                if (!empty($result['ok'])) {
                    order_save_message($id, $slot, $result, $message['chat']);
                }
            }
            $permanent = (int) ($result['error_code'] ?? 0) === 403;
            $successful = $successful && (!empty($result['ok']) || $permanent);
        }
    }

    if ($successful) {
        $db->update('orders', ['notice_pending' => 0], $version);
    }
}

function order_total($count, $price_once)
{
    $total = num_calc(num_calc($count) * num_calc($price_once));
    $step = invoice_round_step();

    return ($step > 0 && $total > 0) ? round_up($total, $step) : $total;
}

function product_base_price($product, $usd_rate = null)
{
    if (!empty($product['is_usd'])) {
        return num_calc(num_calc($product['price_usd'] ?? 0) * num_calc($usd_rate ?? get_option('usd_rate', 0)));
    }
    return num_calc($product['price'] ?? 0);
}

function order_price_quote(array $product, array $user): ?array
{
    $currency = !empty($product['is_usd']) ? 'usd' : 'irt';
    $rate = num_db(get_option('usd_rate', 0));
    if ($currency === 'usd' && num_calc($rate) <= 0) {
        return null;
    }
    $price = product_base_price($product, $rate);
    if (!empty($product['discount'])) {
        $price = price_percent($price, $product['discount']);
    }
    if (!empty($user['discount'])) {
        $price = price_percent($price, -$user['discount']);
    }
    $price = max(0, $price);
    $once = price_once($product['min'], $product['max'], $price, $product['type']);
    return [
        'price' => $price,
        'price_once' => $once,
        'affordable' => affordable_count($user['balance'], $once, $product['max']),
        'pricing' => ['currency' => $currency, 'usd_rate' => $rate],
    ];
}

function price_percent($price, $percent)
{
    return num_calc(num_calc($price) * (100 + num_calc($percent)) / 100);
}

function affordable_count($balance, $price_once, $max)
{
    $max = num_calc($max);
    $price_once = num_calc($price_once);
    if ($price_once <= 0) {
        return $max;
    }
    $balance = num_calc($balance);
    $step = invoice_round_step();
    if ($step > 0) {
        # the rounded-up total must still fit in the balance
        $balance = floor(round($balance / $step, 8)) * $step;
    }
    return min($max, max(0, floor(round($balance / $price_once, 6))));
}

function order_refund_amount($order, $remains)
{
    $count = num_calc($order['count'] ?? 0);
    $price = num_calc($order['price'] ?? 0);
    $remains = min(max(0, num_calc($remains)), $count);
    if ($count <= 0 || $price <= 0 || $remains <= 0) {
        return 0.0;
    }
    return num_calc($price * $remains / $count);
}

function custom_sort_options(string $type)
{
    return ($type == 'product') ? ['price', 'id', 'name', 'ordering'] : ['id', 'name', 'ordering'];
}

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

# Telegram allows 100 buttons in one message. The admin on/off lists need 2 buttons per item plus
const PRODUCT_PAGE_MAX = 90;

const STATUS_PAGE_MAX = 45;

function parse_page_size(string $text, int $max): ?int
{
    $text = trim(convertnumber($text));
    if (!ctype_digit($text) || strlen($text) > 4) {
        return null;
    }
    $page = (int) $text;
    return ($page >= 1 && $page <= $max) ? $page : null;
}

# text of a button cut to $max characters (Telegram cuts long labels anyway, and a clean cut keeps the end visible)
function button_text($text, int $max = 60): string
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . admin_label('button_ellipsis') : $text;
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

function category_rows($category_id): ?array
{
    if (empty($category_id)) {
        return null;
    }
    $rows = json_decode(get_category_setting((int) $category_id, 'row', ''), true);
    return valid_rows($rows) ? $rows : null;
}

function display_rows(array $displaySettings, $result)
{
    $parent = is_array($result) ? ($result[0]['category_id'] ?? null) : null;
    return category_rows($parent) ?? $displaySettings['row'];
}

function custom_sort_type(int $category_id)
{
    global $db;
    return $db->has('categories', ['category_id' => $category_id]) ? 'sub' : 'product';
}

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
        'text' => ['custom_sort_show', implode(media_text('admin.category_breadcrumb_separator'), getCategoryHierarchy((string) $category_id, true)), $content, $by_text, $order_text, $row_text],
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

    $page = $data['limit'] ?? $displaySettings['page'];
    $order = $displaySettings['sort_by'];
    $sort = $displaySettings['sort'];

    $result = $db->select(
        'categories',
        ['name', 'id', 'status', 'category_id'],
        [
            'status' => $status,
            'LIMIT' => [$data['offset'], $page],
            'category_id' => $level,
            'ORDER' => $order === 'id' ? ['id' => $sort] : [$order => $sort, 'id' => 'ASC']
        ]
    );

    return $result;
}

function active_api_names(): array
{
    global $db;
    static $names = null;
    if ($names === null) {
        $names = $db->select('apis', 'name', ['status' => 1]) ?: [];
    }
    return $names;
}

function get_products($data = null, $level = null)
{
    global $db, $settings;

    $displaySettings = json_decode($settings['display_products'], true);
    $displaySettings = apply_custom_sort($displaySettings, $level, 'product');

    $status = (!isset($data['status'])) ? 1 : [0, 1];
    $page = $data['limit'] ?? $displaySettings['page'];
    $order = $displaySettings['sort_by'];
    $sort = $displaySettings['sort'];

    $product_where = [
        'status' => $status,
        'LIMIT' => [$data['offset'], $page],
        'category_id' => $level,
        'ORDER' => $order === 'id' ? ['is_pin' => 'DESC', 'id' => $sort] : ['is_pin' => 'DESC', $order => $sort, 'id' => 'ASC']
    ];

    if (!isset($data['status'])) {
        $product_where['api'] = array_merge(['noapi'], active_api_names());
    }

    return $db->select('products', '*', $product_where);
}

# ---- product on/off panel (admin): pages, buttons and the page to come back to ----

function status_panel_page_size(string $type, $level = null): int
{
    global $settings;
    $name = $type === 'product' ? 'display_products' : (empty($level) ? 'display_category' : 'display_sub_category');
    $display = json_decode($settings[$name] ?? '', true);
    return min(STATUS_PAGE_MAX, max(1, (int) ($display['page'] ?? 15)));
}

function status_panel_nav(string $prefix, $depth, int $current, int $count, int $page): ?array
{
    global $key_admin;
    if ($count <= $page) {
        return null;
    }
    $row = [];
    if ($current > 0) {
        $row[] = ['text' => $key_admin['prev_page'], 'callback_data' => $prefix . '_' . $depth . '_' . max(0, $current - $page)];
    }
    $row[] = ['text' => (intdiv($current, $page) + 1) . '/' . (int) ceil($count / $page), 'callback_data' => 'fyk'];
    if ($count > $current + $page) {
        $row[] = ['text' => $key_admin['next_page'], 'callback_data' => $prefix . '_' . $depth . '_' . ($current + $page)];
    }
    return $row;
}

function status_panel_edit(string $type, $depth, int $offset = 0)
{
    global $db;
    $depth = empty($depth) ? null : $depth;
    $page_data = ['inline', 'offset' => $offset, 'status' => 1, 'limit' => status_panel_page_size($type, $depth)];
    if ($type === 'product') {
        $result = get_products($page_data, $depth);
        if (!$result && $offset > 0) {
            return status_panel_edit($type, $depth, 0);
        }
        $c = $db->count('products', ['category_id' => $depth]);
        return edk_admin(['product_status', $result, $c, $depth, $offset]);
    }
    $result = get_category($page_data, $depth);
    if (!$result && $offset > 0) {
        return status_panel_edit($type, $depth, 0);
    }
    $c = $db->count('categories', ['category_id' => $depth]);
    return edk_admin(['category_status', $result, $c, $depth, $offset]);
}

# offset of the page, in the list of its parent, that holds the category (so "back" returns to the same page)
function category_list_offset(array $category): int
{
    $parent = $category['category_id'];
    $page = status_panel_page_size('category', $parent);
    for ($offset = 0; $offset < 100000; $offset += $page) {
        $rows = get_category(['offset' => $offset, 'status' => 1, 'limit' => $page], $parent);
        if (!$rows) {
            break;
        }
        if (in_array($category['id'], array_column($rows, 'id'))) {
            return $offset;
        }
        if (count($rows) < $page) {
            break;
        }
    }
    return 0;
}

function get_products_count($level = null)
{
    global $db;

    return $db->count('products', [
        'status' => 1,
        'category_id' => $level,
        'api' => array_merge(['noapi'], active_api_names())
    ]);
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

        # cached per request; not for admins (they can edit categories)
        static $category_rows = [];
        if (!isset($category_rows[$currentCategoryId]) || !empty($GLOBALS['admin'])) {
            $category_rows[$currentCategoryId] = $db->get('categories', ['id', 'name', 'category_id'], ['id' => $currentCategoryId]);
        }
        $currentCategory = $category_rows[$currentCategoryId];

        $categoryNames[] = catalog_display_name($currentCategory['name']);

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

function category_path($categoryId): array
{
    if ($categoryId === null || $categoryId === '' || $categoryId === 0 || $categoryId === '0') {
        return [];
    }
    return getCategoryHierarchy((string) $categoryId, true);
}

const DEFAULT_LINK_PATTERN_LABEL = 'پیش فرض';

function is_default_link_pattern(string $name): bool
{
    return in_array(strtolower($name), ['default', 'defualt'], true);
}

function default_link_pattern(): ?array
{
    global $db;

    return $db->get('pattern', '*', ['type' => 'default'])
        ?: $db->get('pattern', '*', ['type' => 'defualt'])
        ?: null;
}

function link_pattern_label(array $pattern): string
{
    return is_default_link_pattern($pattern['type']) ? DEFAULT_LINK_PATTERN_LABEL : $pattern['type'];
}

function link_pattern_from_choice(string $name): ?array
{
    global $db;

    if ($name === DEFAULT_LINK_PATTERN_LABEL || is_default_link_pattern($name)) {
        return default_link_pattern();
    }

    return $db->get('pattern', '*', ['type' => $name]) ?: null;
}

function link_pattern_names(int $exclude = 0): array
{
    global $db;

    $patterns = $db->select('pattern', ['id', 'type'], ['id[!]' => $exclude, 'ORDER' => ['id' => 'ASC']]);
    return array_values(array_unique(array_map('link_pattern_label', $patterns)));
}

function valid_link_pattern_name(string $name): bool
{
    return !is_default_link_pattern($name) && !in_array($name, [DEFAULT_LINK_PATTERN_LABEL, 'پیش‌فرض'], true)
        && preg_match('/^(?=.*[\p{Arabic}a-z])(?:[\p{Arabic}\p{M}a-z0-9 _\x{200C}-]){1,60}$/iuD', $name);
}

function category_link_pattern($category_id): ?array
{
    global $db;

    $pattern = null;
    $visited = [];
    while ($category_id && !isset($visited[$category_id])) {
        $category = $db->get('categories', ['id', 'category_id'], ['id' => $category_id]);
        if (!$category) {
            break;
        }
        $visited[$category_id] = true;
        $id = (int) get_category_setting((int) $category_id, 'link_pattern_id');
        if ($id) {
            $pattern = $db->get('pattern', '*', ['id' => $id]) ?: $pattern;
        }
        $category_id = $category['category_id'];
    }
    return $pattern;
}

function product_link_pattern(array $product): array
{
    global $db;

    $category = category_link_pattern($product['category_id'] ?? null);
    if ($category) {
        return $category;
    }

    $reference = (string) ($product['pattern'] ?? 'default');
    $pattern = preg_match('/^#([0-9]+)$/D', $reference, $match)
        ? $db->get('pattern', '*', ['id' => (int) $match[1]])
        : $db->get('pattern', '*', ['type' => $reference]);
    return $pattern ?: default_link_pattern() ?: ['type' => 'default', 'text' => '', 'pattern' => ''];
}

function assign_link_pattern(string $type, int $id, string $choice): string
{
    global $db, $key_admin;

    return db_named_lock('link_patterns', 5, function () use ($db, $key_admin, $type, $id, $choice) {
        $product = $type === 'product';
        $table = $product ? 'products' : 'categories';
        $target = $db->get($table, ['category_id'], ['id' => $id]);
        if (!$target) {
            return 'pattern_missing';
        }
        if (category_link_pattern($target['category_id'])) {
            return 'pattern_inherited';
        }
        if (!$product && $choice === $key_admin['pattern_clear_category']) {
            delete_category_settings($id, 'link_pattern_id');
            return 'ok';
        }

        $pattern = link_pattern_from_choice($choice);
        if (!$pattern) {
            return 'pattern_missing';
        }
        if ($product) {
            $db->update('products', ['pattern' => '#' . $pattern['id']], ['id' => $id]);
        } else {
            set_category_setting($id, 'link_pattern_id', $pattern['id']);
        }
        return 'ok';
    }) ?? 'pattern_busy';
}

function link_pattern_product_references(array $pattern): array
{
    return ['pattern' => [$pattern['type'], '#' . $pattern['id']]];
}

function link_pattern_category_references(array $pattern): array
{
    return ['setting_key' => 'link_pattern_id', 'setting_value' => (string) $pattern['id']];
}

function link_pattern_in_use(array $pattern): bool
{
    global $db;

    return $db->has('products', link_pattern_product_references($pattern))
        || $db->has('category_settings', link_pattern_category_references($pattern));
}

function remove_link_pattern(int $id, ?int $replacement): string
{
    global $db;

    return db_named_lock('link_patterns', 5, function () use ($db, $id, $replacement) {
        $pattern = $db->get('pattern', '*', ['id' => $id]);
        if (!$pattern) {
            return 'pattern_missing';
        }
        if (is_default_link_pattern($pattern['type'])) {
            return 'delete_pattern_error_2';
        }
        $target = $replacement === null ? null : $db->get('pattern', '*', ['id' => $replacement]);
        if ($replacement !== null && (!$target || (int) $target['id'] === $id)) {
            return 'pattern_missing';
        }
        if (!$target && link_pattern_in_use($pattern)) {
            return 'delete_pattern_choose';
        }

        wallet_transaction(function () use ($db, $pattern, $target, $id) {
            if ($target) {
                $db->update('products', ['pattern' => '#' . $target['id']], link_pattern_product_references($pattern));
                $db->update('category_settings', ['setting_value' => (string) $target['id']], link_pattern_category_references($pattern));
                unset($GLOBALS['meta_settings_cache']['category']);
            }
            $db->delete('pattern', ['id' => $id]);
        });
        return 'delete_pattern_ok';
    }) ?? 'pattern_busy';
}

function show_link_pattern_editor(int $id, string $message = 'edit_pattern_info'): void
{
    global $db;

    $pattern = $db->get('pattern', '*', ['id' => $id]);
    if (!$pattern) {
        admin_data(['step' => 'patterns', 'data' => 'none']);
        sm_admin(['pattern_missing'], ['patterns_panel']);
        return;
    }

    admin_data(['step' => 'edit_pattern_2', 'data[JSON]' => ['id' => $id]]);
    sm_admin([$message, $pattern], ['edit_pattern_panel', is_default_link_pattern($pattern['type'])]);
}

function update_link_pattern(int $id, string $field, string $value): string
{
    global $db;

    return db_named_lock('link_patterns', 5, function () use ($db, $id, $field, $value) {
        $pattern = $db->get('pattern', '*', ['id' => $id]);
        if (!$pattern) {
            return 'pattern_missing';
        }
        if ($field !== 'text' && is_default_link_pattern($pattern['type'])) {
            return 'delete_pattern_error_2';
        }
        if ($field === 'type') {
            if ($db->has('pattern', ['type' => $value, 'id[!]' => $id])) {
                return 'add_pattern_error_2';
            }
            wallet_transaction(function () use ($db, $id, $pattern, $value) {
                $db->update('products', ['pattern' => '#' . $id], ['pattern' => $pattern['type']]);
                $db->update('pattern', ['type' => $value], ['id' => $id]);
            });
        } else {
            $db->update('pattern', [$field => $value], ['id' => $id]);
        }
        return 'ok';
    }) ?? 'pattern_busy';
}

# web service names are saved JSON-encoded (apis.name, products.api, orders.api): the plain name for a message
function api_display_name($name): string
{
    $name = (string) $name;
    $decoded = json_decode($name);
    return is_string($decoded) ? $decoded : $name;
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

function order_worker_lock(callable $work)
{
    return db_with_lock('order_worker_' . md5(db_name . ':' . prefix), 0, $work);
}

function order_preview(array $userdata, array $product, $link)
{
    global $fid;

    $discount = null;
    if (!empty($userdata['order_code'])) {
        $check = order_code_check($userdata['order_code'], $fid, $userdata['price'], $product);
        if (is_array($check)) {
            $discount = ['code' => $userdata['order_code'], 'discount' => $check['discount'], 'final' => $check['final']];
        } elseif ($check === 'order_code_disabled') {
            unset($userdata['order_code']);
            user_set_data(['data[JSON]' => $userdata], $fid);
        }
    }

    sm_user(['shop5', $product, $userdata['count'], $link, $userdata['price'], $userdata['comments'] ?? null, $discount], ['ok_order', $discount ? 'remove' : 'add']);
}

function up_price($price, $percent)
{
    return price_percent($price, $percent);
}

function save_update_log(array $data): string
{
    $key = bin2hex(random_bytes(16));
    $data['key']       = $key;
    $data['timestamp'] = time();
    if (isset($data['settings']['currency'])) {
        $data['settings']['round_display'] = supplier_rounding_step($data['settings'], $data['settings']['currency']);
        $data['settings']['round_in_usd'] = supplier_keeps_price_number($data['settings'], $data['settings']['currency']);
    }
    file_put_contents(
        ROOTPATH . '/temp/ul_' . $key . '.json',
        json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
    return $key;
}

# ---- automatic update of the current products: one rule per web service (table auto_updates) ----

# update settings of the manual flow (type 6) + report_empty: send a report even when nothing changed
function auto_update_default_settings(): array
{
    return ['name' => 0, 'price' => 1, 'cost' => 0, 'price_type' => 1, 'convert_usd' => 1, 'min' => 1, 'info' => 0, 'up' => 0, 'round' => 0, 'round_usd' => 0, 'next' => 0, 'report_empty' => 0];
}

function product_cost_currencies(bool $include_rial = true): array
{
    $currencies = admin_label('product_cost_currencies');
    if (!$include_rial) {
        unset($currencies['irr']);
    }
    return $currencies;
}

function supplier_price_currency(int $api_id): ?string
{
    global $db;

    $currency = $db->get('setting_options', 'option_value', ['option_key' => 'supplier_currency_' . $api_id]);
    if (in_array($currency, ['usd', 'irt', 'irr'], true)) {
        return $currency;
    }

    // Existing automatic rules stored this choice in their own settings.
    $legacy = json_decode((string) $db->get('auto_updates', 'settings', ['api_id' => $api_id]), true);
    $currency = $legacy['currency'] ?? null;
    if (in_array($currency, ['usd', 'irt', 'irr'], true)) {
        return $currency;
    }
    if (!empty($legacy['convert'])) {
        return 'usd';
    }
    return !empty($legacy['price']) ? 'irt' : null;
}

function require_supplier_price_currency(int $api_id, array $pricing_settings): ?string
{
    $currency = supplier_price_currency($api_id);
    if ($currency === null) {
        alert_admin(['product_supplier_select_currency'], true);
        return null;
    }
    if ($currency === 'usd' && !supplier_keeps_price_number($pricing_settings, $currency) && get_option('usd_rate', 0) <= 0) {
        alert_admin(['product_cost_missing_usd'], true);
        return null;
    }
    return $currency;
}

function save_supplier_price_currency(int $api_id, string $currency, bool $only_if_unset = false): bool
{
    global $db;

    return wallet_transaction(function () use ($db, $api_id, $currency, $only_if_unset) {
        $row = $db->query('SELECT id FROM <apis> WHERE id = :id FOR UPDATE', [':id' => $api_id])->fetchColumn();
        if (!$row) {
            return false;
        }

        $key = 'supplier_currency_' . $api_id;
        // Read the current option while holding the supplier lock, including when APCu supplied the request's settings.
        $option = $db->get('setting_options', ['option_value'], ['option_key' => $key]);
        if ($only_if_unset && in_array($option['option_value'] ?? null, ['usd', 'irt', 'irr'], true)) {
            return true;
        }
        $store = &option_store();
        $store['rows'][$key] = $option ? $option['option_value'] : false;
        update_option($key, $currency);
        return true;
    });
}

function product_cost_values($amount, string $currency, $usd_rate): ?array
{
    if (!is_numeric($amount) || $amount < 0 || !is_finite((float) $amount)) {
        return null;
    }
    $amount = num_db($amount);
    if (parse_amount($amount) === null) {
        return null;
    }
    $cost = match ($currency) {
        'usd' => $usd_rate > 0 ? num_db(num_calc($amount) * num_calc($usd_rate)) : null,
        'irr' => num_db(num_calc($amount) / 10),
        'irt', 'raw' => $amount,
        default => null,
    };
    $stored_cost = $cost === null ? null : parse_amount($cost);
    if ($stored_cost === null) {
        return null;
    }

    return ['cost_amount' => $amount, 'cost_currency' => $currency, 'cost_price' => $stored_cost];
}

function supplier_product_type(array $service): string
{
    $type = strtolower(trim($service['type'] ?? ''));
    return in_array($type, ['custom_comments', 'package'], true) ? $type : 'default';
}

// A USD supplier can contribute its original number as a fixed product price.
function supplier_keeps_price_number(array $settings, ?string $currency): bool
{
    return $currency === 'usd' && empty($settings['convert_usd'] ?? 1);
}

function supplier_rounding_step(array $settings, ?string $currency): float
{
    $key = supplier_keeps_price_number($settings, $currency) ? 'round_usd' : 'round';
    return num_calc($settings[$key] ?? $settings['round'] ?? 0);
}

function supplier_product_prices($amount, array $settings, string $currency, $usd_rate): ?array
{
    $cost_unit = supplier_keeps_price_number($settings, $currency) ? 'raw' : $currency;
    $cost = product_cost_values($amount, $cost_unit, $usd_rate);
    if ($cost === null) {
        return null;
    }

    $sale = $cost['cost_price'];
    if (!empty($settings['up'])) {
        $sale = up_price($sale, $settings['up']);
    }
    $sale = parse_amount(num_db(round_up($sale, supplier_rounding_step($settings, $currency))));
    return $sale === null ? null : $cost + ['price' => $sale, 'price_usd' => 0, 'is_usd' => 0];
}

function product_cost_currency_label(string $currency): string
{
    return $currency === 'raw' ? 'دلار وب‌سرویس، بدون تبدیل' : (product_cost_currencies()[$currency] ?? $currency);
}

function show_product_purchase_preview(array $draft): void
{
    global $db;

    $pending = $draft['pending'];
    $category = $db->get('categories', '*', ['id' => $pending['category_id']]);
    admin_data(['step' => 'add_product_confirm', 'data[JSON]' => $draft]);
    sm_admin(['product_add_preview', $pending, $category], ['add_product_confirm_panel']);
}

function ask_product_cost(array $draft, bool $supplier): void
{
    if ($supplier && ($unit = supplier_price_currency((int) $draft['api'])) !== null) {
        $cost = product_cost_values($draft['supplier_rate'] ?? null, $unit, get_option('usd_rate', 0));
        if ($cost !== null) {
            $draft['pending'] += $cost;
        }
        if ($unit === 'usd' || $cost !== null) {
            if ($cost === null && ($amount = parse_amount($draft['supplier_rate'] ?? '')) !== null) {
                $draft['pending'] += ['cost_amount' => $amount, 'cost_currency' => $unit];
            }
            show_product_purchase_preview($draft);
            return;
        }

        $draft['purchase_unit'] = $unit;
        admin_data(['step' => 'add_product_cost_amount', 'data[JSON]' => $draft]);
        sm_admin(['product_cost_amount', product_cost_currencies()[$unit]], ['back_panel']);
        return;
    }
    admin_data(['step' => 'add_product_cost_unit', 'data[JSON]' => $draft]);
    sm_admin([$supplier ? 'product_supplier_cost_unit' : 'product_manual_cost_unit'], ['product_cost_unit', $supplier]);
}

function auto_update_get(int $api_id): ?array
{
    global $db;

    $row = $db->get('auto_updates', '*', ['api_id' => $api_id]);
    if (!$row) {
        return null;
    }
    $saved = json_decode((string) $row['settings'], true) ?: [];
    if (!isset($saved['cost']) && isset($saved['currency']) && empty($saved['price'])) {
        $saved['cost'] = 1;
    }
    $row['settings'] = array_merge(auto_update_default_settings(), $saved);
    $row['last_result'] = json_decode((string) $row['last_result'], true) ?: [];

    return $row;
}

function auto_update_interval_label($minutes): string
{
    $labels = admin_label('interval_labels');
    $minutes = (int) $minutes;
    if ($minutes >= 60 && $minutes % 60 == 0) {
        return str_replace('{n}', (string) ($minutes / 60), $labels['hours'] ?? '');
    }
    return str_replace('{n}', (string) $minutes, $labels['minutes'] ?? '');
}

function cleanup_update_logs(int $days = 14): void
{
    foreach (glob(ROOTPATH . '/temp/ul_*.json') ?: [] as $file) {
        if (filemtime($file) < time() - $days * 86400) {
            @unlink($file);
        }
    }
}

# updates the products of one web service from its service list; used by the manual flow and by the automatic runs
# $reenable_ids: null = every product in the list is switched on again (manual), array = only these product ids (automatic)
function update_current_products(array $result_api, array $service_rows, array $p_s, ?string $currency, $usd_rate, bool $disable_missing = true, ?array $reenable_ids = null): array
{
    global $db;

    $add_count = 0;
    $off_count = 0;
    $disabled_products = [];
    $re_enabled = [];
    $updated_products = [];

    $products = [];
    foreach ($service_rows as $row) {
        $products[$row['service']] = $row;
    }

    $result_products = $db->select('products', '*', ['api' => $result_api['name']]);
    foreach ($result_products as $value) {
        if (!isset($products[$value['service']])) {
            if ($p_s['min'] && $disable_missing && (int) $value['status'] !== 0) {
                $db->update('products', ['status' => 0], ['id' => $value['id']]);
                $off_count += 1;
                $disabled_products[] = [
                    'id'      => $value['id'],
                    'service' => $value['service'],
                    'name'    => json_decode($value['name']),
                ];
            }
            continue;
        }

        $data_p = $products[$value['service']];
        $s = [];

        if ($p_s['name']) {
            $name_product = catalog_name($data_p['name'] ?? '', 130);
            if ($name_product !== '') {
                $s['name'] = js($name_product);
            }
        }

        if ($currency !== null && ($p_s['price'] || !empty($p_s['cost']))) {
            $pricing = supplier_product_prices($data_p['rate'] ?? null, $p_s, $currency, $usd_rate);
            if ($pricing !== null) {
                if ($p_s['price']) {
                    if ($p_s['price_type'] == 1 && num_calc($pricing['price']) < product_base_price($value, $usd_rate)) {
                        unset($pricing['price'], $pricing['price_usd'], $pricing['is_usd']);
                    }
                } else {
                    unset($pricing['price'], $pricing['price_usd'], $pricing['is_usd']);
                }
                $s += $pricing;
            }
        }

        if ($p_s['min']) {
            $s['min'] = $data_p['min'];
            $s['max'] = $data_p['max'];
            if ($reenable_ids === null || in_array((int) $value['id'], $reenable_ids, true)) {
                $s['status'] = 1;
                if ((int) $value['status'] !== 1) {
                    $re_enabled[] = (int) $value['id'];
                }
            }
        }

        if ($p_s['info']) {
            $s['info'] = removeWhiteSpace($data_p['desc'] ?? '');
        }

        if (isset($data_p['type']) && !empty($data_p['type'])) {
            $api_type = strtolower(trim($data_p['type']));
            if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                $s['type'] = $api_type;
            }
        }

        if (!empty($s)) {
            $db->update('products', $s, ['id' => $value['id']]);
            $add_count += 1;

            $u_new_price = product_base_price($s + $value, $usd_rate);
            $old_price = product_base_price($value, $usd_rate);
            $u_min       = (int) ($s['min'] ?? $value['min']);
            $u_max       = (int) ($s['max'] ?? $value['max']);
            $u_type      = $s['type'] ?? $value['type'] ?? 'default';
            $u_cost      = (float) ($s['cost_price'] ?? $value['cost_price'] ?? 0);

            $changed = (isset($s['price']) && (abs($u_new_price - $old_price) > 0.0000000001 || (int) $s['is_usd'] !== (int) $value['is_usd']
                || num_db($s['price_usd']) !== num_db($value['price_usd'])))
                || (isset($s['cost_amount']) && ($value['cost_amount'] === null || $s['cost_currency'] !== $value['cost_currency'] || num_db($s['cost_amount']) !== num_db($value['cost_amount']) || num_db($s['cost_price']) !== num_db($value['cost_price'])))
                || (isset($s['min']) && ((int) $s['min'] !== (int) $value['min'] || (int) $s['max'] !== (int) $value['max']))
                || (isset($s['status']) && (int) $value['status'] !== 1)
                || (isset($s['name']) && $s['name'] !== $value['name'])
                || (isset($s['info']) && $s['info'] !== $value['info'])
                || (isset($s['type']) && $s['type'] !== ($value['type'] ?? 'default'));

            $updated_products[] = [
                'name'       => json_decode($s['name'] ?? $value['name']),
                'service'    => $value['service'],
                'cost_price' => $u_cost,
                'old_price'  => $old_price,
                'new_price'  => $u_new_price,
                'unit_price' => (float) price_once($u_min, $u_max, $u_new_price, $u_type),
                'price_usd'  => (float) ($s['price_usd'] ?? $value['price_usd'] ?? 0),
                'min'        => $u_min,
                'max'        => $u_max,
                'changed'    => $changed,
            ];
        }
    }

    return [
        'add_count'  => $add_count,
        'off_count'  => $off_count,
        'disabled'   => $disabled_products,
        're_enabled' => $re_enabled,
        'products'   => $updated_products,
    ];
}

function auto_update_notify(string $message): void
{
    global $db, $bot;

    foreach ($db->select('admins', ['user_id', 'access']) ?: [] as $admin) {
        $access = json_decode((string) $admin['access'], true) ?: [];
        if (empty(admin_allowed_notifications($access, $admin['user_id'])['notification_update'])) {
            continue;
        }
        $bot->sm($admin['user_id'], $message);
    }
}

# one run of a rule (cron or "run now"); returns ['ok' => bool, ...] and also stores it in last_result
function run_auto_update(array $rule, bool $notify = true): array
{
    global $db, $api, $media_admin;

    $result_api = $db->get('apis', '*', ['id' => $rule['api_id']]);
    if (!$result_api) {
        $db->delete('auto_updates', ['id' => $rule['id']]);
        return ['ok' => false, 'error' => 'api_deleted'];
    }
    $api_name = json_decode($result_api['name']);
    $prev = $rule['last_result'];
    $prev_disabled = array_map('intval', $prev['disabled_ids'] ?? []);
    $p_s = $rule['settings'];

    # set first: a failing web service is retried after the interval, not every minute
    $db->update('auto_updates', ['last_run' => time()], ['id' => $rule['id']]);

    $fail = function (string $error) use ($db, $rule, $prev, $api_name, $media_admin, $notify) {
        $fails = (int) $rule['fails'] + 1;
        $result = ['ok' => false, 'time' => time(), 'error' => $error, 'disabled_ids' => $prev['disabled_ids'] ?? []];
        $db->update('auto_updates', ['fails' => $fails, 'last_result' => json_encode($result, JSON_UNESCAPED_UNICODE)], ['id' => $rule['id']]);
        if ($fails === 1 && $notify) {
            auto_update_notify($media_admin->atext('auto_update_failed', [$api_name, $error]));
        }
        return $result;
    };

    $currency = supplier_price_currency((int) $result_api['id']);
    $usd_rate = (float) get_option('usd_rate', 0);
    if ($p_s['price'] || !empty($p_s['cost'])) {
        if ($currency === null) {
            return $fail('supplier_currency');
        }
        if ($currency === 'usd' && !supplier_keeps_price_number($p_s, $currency) && $usd_rate <= 0) {
            return $fail('usd_rate');
        }
    }

    $services = $api->services($result_api);
    if (!is_array($services) || empty($services['result']) || empty($services['data']) || !is_array($services['data'])) {
        return $fail(is_array($services) ? (string) ($services['error'] ?? media_text('admin.supplier_empty_services')) : media_text('admin.supplier_no_response'));
    }

    # a list that lost most of the products is more likely a web service problem: do not switch products off
    $present = [];
    foreach ($services['data'] as $row) {
        $present[$row['service']] = 1;
    }
    $mine = $db->select('products', ['id', 'service'], ['api' => $result_api['name']]);
    $missing = 0;
    foreach ($mine as $p) {
        if (!isset($present[$p['service']])) {
            $missing++;
        }
    }
    $suspicious = count($mine) >= 10 && $missing / count($mine) > 0.5;

    $res = update_current_products($result_api, $services['data'], $p_s, $currency, $usd_rate, !$suspicious, $prev_disabled);

    $changed = array_values(array_filter($res['products'], function ($p) {
        return $p['changed'];
    }));
    $has_news = $changed || $res['off_count'] || $res['re_enabled'] || $suspicious;

    $report_key = null;
    if ($has_news || !empty($p_s['report_empty'])) {
        $report_key = save_update_log([
            'type' => 6,
            'type_label' => admin_label('update_type_auto', ''),
            'api' => $api_name,
            'add_count' => count($changed),
            'off_count' => $res['off_count'],
            'settings' => ['currency' => $currency] + $p_s,
            'disabled_products' => $res['disabled'],
            'products' => $changed,
        ]);
    }

    # only the products this rule switched off are switched on again by it (a product an admin turned off stays off)
    $disabled_ids = array_values(array_unique(array_merge(
        array_diff($prev_disabled, $res['re_enabled']),
        array_map('intval', array_column($res['disabled'], 'id'))
    )));

    $result = [
        'ok' => true,
        'time' => time(),
        'checked' => count($mine),
        'changed' => count($changed),
        'off' => $res['off_count'],
        're_enabled' => count($res['re_enabled']),
        'suspicious' => $suspicious,
        'report_key' => $report_key,
        'disabled_ids' => $disabled_ids,
    ];
    $db->update('auto_updates', ['fails' => 0, 'last_result' => json_encode($result, JSON_UNESCAPED_UNICODE)], ['id' => $rule['id']]);

    if ($report_key && $notify) {
        $url = 'https://' . domin . '/update_report.php?k=' . $report_key;
        auto_update_notify($media_admin->atext('auto_update_report', [
            $api_name, count($mine), count($changed), $res['off_count'], count($res['re_enabled']), $suspicious, $url, (int) $rule['fails'] > 0,
        ]));
    }

    if (time() - (int) get_option('ul_cleanup', 0) > 86400) {
        update_option('ul_cleanup', (string) time());
        cleanup_update_logs();
    }

    return $result;
}

function auto_update_panel(int $api_id, bool $edit = true): void
{
    global $db;

    $api_row = $db->get('apis', ['name'], ['id' => $api_id]);
    $info = [
        'api_id' => $api_id,
        'api_name' => $api_row ? json_decode($api_row['name']) : '',
        'currency' => supplier_price_currency($api_id),
        'rule' => auto_update_get($api_id),
    ];

    if ($edit) {
        edt_admin(['auto_update_panel', $info], ['auto_update_panel_kb', $info]);
    } else {
        sm_admin(['auto_update_panel', $info], ['auto_update_panel_kb', $info]);
    }
}

function auto_update_save_interval(int $minutes, bool $edit = true): void
{
    global $db, $fid;

    $admin = get_admin($fid);
    $admin_data = json_decode((string) ($admin['data'] ?? ''), true) ?: [];
    $api_id = (int) ($admin_data['api_id'] ?? 0);
    $minutes = max(60, min(43200, $minutes));

    if (!empty($admin_data['auto_edit'])) {
        $db->update('auto_updates', ['interval_min' => $minutes], ['id' => (int) $admin_data['auto_edit']]);
    } elseif ($api_id && !$db->has('auto_updates', ['api_id' => $api_id])) {
        $settings = array_merge(auto_update_default_settings(), $admin_data['p_s'] ?? []);
        $db->insert('auto_updates', [
            'api_id' => $api_id,
            'status' => 1,
            'interval_min' => $minutes,
            'settings[JSON]' => $settings,
            # the first run comes after one interval ("run now" is in the panel)
            'last_run' => time(),
        ]);
    }

    admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
    auto_update_panel($api_id, $edit);
}

function admin_show_update_suppliers(): void
{
    global $db;

    $suppliers = $db->select('apis', 'name', ['smart_panel' => 1]);
    if ($suppliers) {
        admin_data(['step' => 'update_api_1', 'data' => 'none']);
        sm_admin(['update_api_1'], ['api_select_panel', $suppliers, false]);
    } else {
        admin_step('products');
        sm_admin(['products_1'], ['products_panel']);
        sm_admin(['update_api_error_1']);
    }
}

function admin_update_api_parent_categories(?int $parent = null): array
{
    global $db;

    $categories = [];
    foreach ($db->select('categories', ['name', 'id'], ['category_id' => $parent]) as $row) {
        $categories[$row['id']] = json_decode($row['name']);
    }
    return $categories;
}

function admin_update_api_settings(array $draft): void
{
    $type = (int) $draft['update_type'];
    $text = !empty($draft['auto']) ? 'auto_update_settings' : ($type === 6 ? 'update_api_2_type6' : 'update_api_2');
    edt_admin([$text], ['update_api_product_settings', $type, $draft['p_s'], $draft['api_id']]);
}

function admin_update_api_finish(int $api_id, array $result): void
{
    global $bot, $fid, $message_id;

    admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
    if (empty(edt_admin($result, ['update_api_done'])['ok'])) {
        $bot->edit_keyboard($fid, $message_id, ['inline_keyboard' => []]);
        sm_admin($result, ['update_api_done']);
    }
}

function admin_update_api_back(string $target, array $admin): void
{
    global $bot, $fid, $message_id;

    $step = $admin['step'] ?? '';
    $draft = json_decode($admin['data'] ?? '', true) ?: [];
    $api_id = (int) ($draft['api_id'] ?? 0);
    $type = (int) ($draft['update_type'] ?? 0);
    if (!$api_id) {
        return;
    }

    switch ($target) {
        case 'supplier':
            if ($step === 'update_api_2') {
                $bot->delete_msg($fid, $message_id);
                admin_show_update_suppliers();
            }
            break;
        case 'types':
            if ($step === 'update_api_2') {
                edt_admin(['update_api_2'], ['update_api_type_0']);
            }
            break;
        case 'info':
            if ($step === 'update_api_3' && $type) {
                admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
                edt_admin(['update_api_info_' . $type], ['update_api_info_confirm', $type]);
            }
            break;
        case 'confirm':
            if ($step === 'update_api_4') {
                admin_update_api_back_to_confirmation($draft);
            }
            break;
        case 'interval':
            if ($step === 'update_api_auto_interval') {
                if (isset($draft['p_s'])) {
                    admin_step('update_api_4');
                    admin_update_api_settings($draft);
                } else {
                    admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
                    auto_update_panel($api_id);
                }
            }
            break;
        case 'list':
            if (in_array($step, ['update_api_category_list', 'update_api_product_list'], true)) {
                admin_step('update_api_4');
                admin_update_api_settings($draft);
            } elseif ($step === 'update_api_4') {
                if ($type === 3) {
                    admin_update_api_back_to_confirmation($draft);
                }
            } elseif ($step === 'update_api_6' && $type === 3) {
                admin_step('update_api_5');
                edt_admin(['update_api_add_category_1'], ['type_add_category']);
            } elseif ($step === 'update_api_6' && $type === 4) {
                $file = ROOTPATH . '/temp/' . $fid . '.json';
                $products = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
                admin_step('update_api_product_list');
                edt_admin(['update_api_2'], ['update_api_select_product', $products, 'product', $draft['page_number'] ?? 1]);
            } elseif ($step === 'update_api_7' && $type === 4) {
                admin_step('update_api_6');
                edt_admin(['update_api_2'], ['update_api_select_product', admin_update_api_parent_categories(), 'product', $draft['page_number_2'] ?? 1]);
            }
            break;
    }
}

function admin_update_api_back_to_confirmation(array $draft): void
{
    $api_id = (int) $draft['api_id'];
    $type = (int) ($draft['update_type'] ?? 0);
    if (!empty($draft['auto'])) {
        admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
        auto_update_panel($api_id);
    } elseif (isset($draft['counts'])) {
        admin_step('update_api_3');
        edt_admin(['update_api_2'], ['update_api_type_' . $type, ...$draft['counts']]);
    } else {
        admin_data(['step' => 'update_api_2', 'data[JSON]' => ['api_id' => $api_id]]);
        edt_admin(['update_api_info_' . $type], ['update_api_info_confirm', $type]);
    }
}

function admin_api_category_import(string $callback, ?array $admin): void
{
    global $api, $db, $domin, $fid, $key_admin, $settings;

    if (!preg_match('/^(category|page|destination|destination-page|destination-back)_(\d+)(?:_([a-f0-9]{10}))?$/D', $callback, $match)) {
        alert_admin(['none']);
        return;
    }

    $admin_data = json_decode($admin['data'] ?? '', true);
    $step = $admin['step'] ?? '';
    $choosing_destination = $step === 'update_api_category_destination';
    $choosing_category = $step === 'update_api_category_list'
        || ($step === 'update_api_4' && isset($admin_data['page_number']) && empty($admin_data['import_list_ready']));
    $action = $match[1];
    $value = (int) $match[2];
    $destination_action = in_array($action, ['destination', 'destination-page', 'destination-back'], true);
    if ((int) ($admin_data['update_type'] ?? 0) !== 7
        || (!$choosing_category && !$choosing_destination)
        || $choosing_destination !== $destination_action
        || ($choosing_destination && ($match[3] ?? null) !== ($admin_data['destination_token'] ?? ''))) {
        alert_admin(['none']);
        return;
    }

    $filename = ROOTPATH . '/temp/' . $fid . '.json';
    $categories = is_file($filename) ? (json_decode(file_get_contents($filename), true) ?: []) : [];
    $page_number = max(1, (int) ($admin_data['page_number'] ?? 1));

    if ($action === 'page' || $action === 'destination-back') {
        $page_number = $action === 'page' ? max(1, $value) : $page_number;
        $admin_data['page_number'] = min($page_number, max(1, (int) ceil(count($categories) / 20)));
        unset($admin_data['import_category_id'], $admin_data['destination_token']);
        $admin_data['import_list_ready'] = true;
        admin_data(['step' => 'update_api_category_list', 'data[JSON]' => $admin_data]);
        edt_admin([$categories ? 'update_api_import_category' : 'update_api_import_no_categories'], ['update_api_select_product', $categories, 'import_category', $admin_data['page_number']]);
        alert_admin(['none']);
        return;
    }

    $source_id = $choosing_destination ? ($admin_data['import_category_id'] ?? null) : $value;
    if (!isset($categories[$source_id])) {
        alert_admin(['none']);
        return;
    }
    $name_category = catalog_name($categories[$source_id], 130);
    if ($name_category === '') {
        alert_admin(['catalog_name_required'], true);
        return;
    }

    if ($action === 'category' || $action === 'destination-page') {
        if ($action === 'category') {
            $admin_data['import_category_id'] = $source_id;
            $admin_data['destination_token'] = bin2hex(random_bytes(5));
            admin_data(['step' => 'update_api_category_destination', 'data[JSON]' => $admin_data]);
        }
        $parents = [];
        $parent_rows = $db->select('categories', ['[>]products' => ['id' => 'category_id']], ['categories.id', 'categories.name'], [
            'categories.category_id' => null,
            'products.id' => null,
            'ORDER' => ['categories.ordering' => 'ASC', 'categories.id' => 'ASC'],
        ]);
        foreach ($parent_rows as $row) {
            $parents[$row['id']] = json_decode($row['name']);
        }
        $parent_page = $action === 'category' ? 1 : min(max(1, $value), max(1, (int) ceil(count($parents) / 20)));
        edt_admin(
            ['update_api_import_destination', $name_category, (bool) $parents],
            ['update_api_select_product', $parents, 'import_parent', $parent_page, $admin_data['destination_token']]
        );
        alert_admin(['none']);
        return;
    }

    $result_api = $db->get('apis', '*', ['id' => $admin_data['api_id']]);
    if (!$result_api) {
        alert_admin(['product_add_error_9'], true);
        return;
    }
    $currency = require_supplier_price_currency((int) $admin_data['api_id'], $admin_data['p_s'] ?? []);
    if ($currency === null) {
        return;
    }

    $services = $api->services($result_api);
    if (empty($services['result']) || !is_array($services['data'] ?? null)) {
        alert_admin(['update_api_import_services_failed'], true);
        return;
    }

    $parent_id = $value ?: null;
    $import = db_named_lock('api_category_import_parent_' . $value, 1, function () use ($db, $parent_id, $name_category, $services, $settings, $admin_data, $result_api, $currency) {
        $parent = null;
        if ($parent_id !== null) {
            $parent = $db->get('categories', ['name'], ['id' => $parent_id, 'category_id' => null]);
            if (!$parent || $db->has('products', ['category_id' => $parent_id])) {
                return ['error' => 'update_api_import_parent_unavailable'];
            }
        }

        $save_category = function () use ($db, $parent, $parent_id, $name_category, $services, $settings, $admin_data, $result_api, $currency) {
            $text_en = js($name_category);
            $local_category = ['name' => $text_en, 'category_id' => $parent_id];
            $category_id = catalog_by_name('categories', $name_category, ['category_id' => $parent_id], 'id');
            $category_exists = (bool) $category_id;
            if (!$category_exists) {
                $ordering = (int) $db->max('categories', 'ordering', ['category_id' => $parent_id]) + 1;
                $insert = $db->insert('categories', $local_category + ['status' => 1, 'ordering' => $ordering]);
                $category_id = $insert && $insert->rowCount() === 1 ? $db->id() : null;
                if (!$category_id) {
                    throw new RuntimeException('Failed to insert the imported category');
                }
            }

            $usd_rate = $settings['usd_rate'];
            $add_count = 0;
            $added_products = [];

            foreach ($services['data'] as $row) {
                $category_value = catalog_name($row['category'], 130);
                if ($category_value !== $name_category) {
                    continue;
                }

                $name_product = catalog_name($row['name'], 130);
                $text_product = js($name_product);

                if ($name_product !== '' && !catalog_by_name('products', $name_product, ['service' => $row['service'], 'api' => $result_api['name'], 'category_id' => $category_id], 'id')) {
                    $pricing = supplier_product_prices($row['rate'] ?? null, $admin_data['p_s'], $currency, $usd_rate);
                    if ($pricing === null) {
                        continue;
                    }
                    $price = $pricing['price'];
                    $min = $row['min'];
                    $max = $row['max'];
                    $info = removeWhiteSpace($row['desc'] ?? '');
                    $ser_id = $row['service'];
                    $ordering = (int) $db->max('products', 'ordering', ['category_id' => $category_id]);
                    $ordering += 1;

                    $product_type = 'default';
                    if (isset($row['type']) && !empty($row['type'])) {
                        $api_type = strtolower(trim($row['type']));
                        if (in_array($api_type, ['default', 'custom_comments', 'package'])) {
                            $product_type = $api_type;
                        }
                    }

                    $insert = $db->insert('products', [
                        'name' => $text_product,
                        'min' => $min,
                        'max' => $max,
                        'info' => $info,
                        'api' => $result_api['name'],
                        'service' => $ser_id,
                        'category_id' => $category_id,
                        'ordering' => $ordering,
                        'type' => $product_type,
                    ] + $pricing);
                    if (!$insert || $insert->rowCount() !== 1) {
                        throw new RuntimeException('Failed to insert an imported product');
                    }
                    $add_count += 1;
                    $added_products[] = [
                        'name'       => json_decode($text_product),
                        'service'    => $ser_id,
                        'cost_price' => (float) $pricing['cost_price'],
                        'price'      => (float) $price,
                        'unit_price' => (float) price_once($min, $max, $price, $product_type),
                        'price_usd'  => (float) $pricing['price_usd'],
                        'min'        => (int) $min,
                        'max'        => (int) $max,
                    ];
                }
            }

            $category_path = $parent === null ? $name_category
                : implode(media_text('admin.category_breadcrumb_separator'), [json_decode($parent['name']), $name_category]);
            return [
                'category' => $category_path,
                'category_new' => !$category_exists,
                'add_count' => $add_count,
                'products' => $added_products,
            ];
        };
        try {
            return wallet_transaction($save_category);
        } catch (RuntimeException $error) {
            error_log('Web service category import failed: ' . $error->getMessage());
            return ['error' => 'update_api_product_error_1'];
        }
    });

    if ($import === null || isset($import['error'])) {
        alert_admin([$import['error'] ?? 'update_api_import_busy'], true);
        return;
    }

    unset($categories[$source_id]);
    file_put_contents($filename, json_encode($categories));
    unset($admin_data['import_category_id'], $admin_data['destination_token']);
    $admin_data['page_number'] = min($page_number, max(1, (int) ceil(count($categories) / 20)));
    $result_message = ['update_api_ok', 7, $import['add_count'], $import['category_new'] ? 0 : 1];
    if ($categories) {
        $admin_data['import_list_ready'] = true;
        admin_data(['step' => 'update_api_category_list', 'data[JSON]' => $admin_data]);
        edt_admin(['update_api_import_category'], ['update_api_select_product', $categories, 'import_category', $admin_data['page_number']]);
        alert_admin($result_message);
    } else {
        admin_update_api_finish((int) $admin_data['api_id'], $result_message);
        alert_admin(['none']);
    }

    $report_key = save_update_log([
        'type' => 7,
        'type_label' => $key_admin['update_api_type']['type_7'],
        'api' => json_decode($result_api['name']),
    ] + $import);
    $report_url = 'https://' . $domin . '/update_report.php?k=' . $report_key;
    sm_admin($categories
        ? ['update_report_link', $report_url, 'category', $import['category']]
        : ['update_report_link', $report_url, 'final']);
}

function admin_update_api_cancel_input(string $step, array $draft): void
{
    global $bot, $fid;

    $return_step = [
        'update_api_41' => 'update_api_4',
        'autoup_custom_iv' => 'update_api_auto_interval',
    ][$step] ?? null;
    if ($return_step === null) {
        return;
    }
    if (!empty($draft['msgid2'])) {
        $bot->delete_msg($fid, $draft['msgid2']);
    }
    unset($draft['msgid1'], $draft['msgid2'], $draft['type']);
    admin_data(['step' => $return_step, 'data[JSON]' => $draft]);
}

# ---- profit report ----

function product_cost_base(array $product, $usd_rate = null): ?string
{
    $stored = $product['cost_price'] ?? 0;
    if (!isset($product['cost_amount']) && $stored <= 0) {
        return null;
    }
    if (isset($product['cost_amount'], $product['cost_currency'])) {
        $cost = product_cost_values($product['cost_amount'], $product['cost_currency'], $usd_rate ?? get_option('usd_rate', 0));
        if ($cost !== null) {
            return $cost['cost_price'];
        }
    }
    return $stored > 0 || !isset($product['cost_amount']) || num_calc($product['cost_amount']) == 0 ? num_db($stored) : null;
}

# The cost saved with the order uses the rate at checkout.
function order_cost(array $product, $count, $usd_rate = null): ?string
{
    $cost_price = product_cost_base($product, $usd_rate);
    if ($cost_price === null) {
        return null;
    }
    $once = price_once($product['min'], $product['max'], $cost_price, $product['type']);

    return num_db(num_calc($once) * num_calc($count));
}

function order_columns(array $product, $count, $usd_rate = null): array
{
    return ['product_id' => (int) $product['id'], 'cost' => order_cost($product, $count, $usd_rate)];
}

# [a, b) local days, unix times and a label for a report period
function report_bounds(string $period): ?array
{
    $today = day_index();
    $labels = admin_label('report_periods');
    $nav = null;
    $a = $today;
    $b = $today + 1;
    $label = $labels[$period] ?? '';

    switch ($period) {
        case 'today':
            $nav = ['group' => 'day', 'offset' => 0];
            break;
        case 'yesterday':
            [$a, $b] = [$today - 1, $today];
            $nav = ['group' => 'day', 'offset' => 1];
            break;
        case 'd7':
            $a = $today - 6;
            break;
        case 'd30':
            $a = $today - 29;
            break;
        case 'month':
            $nav = ['group' => 'month', 'offset' => 0];
            break;
        default:
            if (!preg_match('/^(day|month)_(\d{1,4})$/D', $period, $match)) {
                return null;
            }
            $offset = (int) $match[2];
            if ($match[1] === 'day') {
                [$a, $b] = [$today - $offset, $today - $offset + 1];
                $label = admin_label('report_period_buttons')['today'];
            } else {
                $label = admin_label('report_period_buttons')['month'];
            }
            $nav = ['group' => $match[1], 'offset' => $offset];
    }

    if (($nav['group'] ?? null) === 'month') {
        [$gy, $gm, $gd] = array_map('intval', explode('-', gmdate('Y-n-j', $today * 86400)));
        [$jy, $jm] = gregorian_to_jalali($gy, $gm, $gd);
        $month = $jy * 12 + $jm - 1 - $nav['offset'];
        $month_start = function (int $index): int {
            [$year, $month, $day] = jalali_to_gregorian(intdiv($index, 12), $index % 12 + 1, 1);
            return (int) floor(gmmktime(0, 0, 0, $month, $day, $year) / 86400);
        };
        $a = $month_start($month);
        $b = $nav['offset'] === 0 ? $today + 1 : $month_start($month + 1);
    }

    return ['period' => $period, 'a' => $a, 'b' => $b, 'from' => day_start($a), 'to' => day_start($b), 'label' => $label, 'nav' => $nav];
}

# money returned for partial orders: [order id => amount] (transactions "orders_back", the order id is in data.type)
function order_refunds(array $ids, int $since): array
{
    global $db;

    $out = [];
    if (!$ids) {
        return $out;
    }
    $wanted = array_fill_keys($ids, true);
    $result = $db->query("SELECT amount, data FROM <transactions> WHERE type = 'orders_back' AND date >= :s", [':s' => $since]);
    foreach ($result as $row) {
        $data = json_decode((string) $row['data'], true);
        $order_id = (string) ($data['type'] ?? '');
        if (isset($wanted[$order_id])) {
            $out[$order_id] = ($out[$order_id] ?? 0) + (float) $row['amount'];
        }
    }

    return $out;
}

# products sold below their cost price (price after the product discount, same units as the cost price)
function loss_products(int $limit = 10): array
{
    global $db;

    $rows = [];
    foreach ($db->select('products', '*', ['status' => 1, 'OR' => ['cost_price[>]' => 0, 'cost_amount[!]' => null]]) as $p) {
        $sell = price_percent(product_base_price($p), $p['discount'] ?? 0);
        $cost = num_calc(product_cost_base($p));
        if ($sell < $cost) {
            $rows[] = ['id' => $p['id'], 'name' => json_decode($p['name']), 'sell' => $sell, 'cost' => $cost, 'loss' => $cost - $sell];
        }
    }
    usort($rows, function ($x, $y) {
        return $y['loss'] <=> $x['loss'];
    });

    return ['count' => count($rows), 'rows' => array_slice($rows, 0, $limit)];
}

function report_partial_amounts(array $order, $logged_refund): ?array
{
    $provider = json_decode($order['provider_result'] ?? '', true);
    $remains = $provider['remains'] ?? null;
    $count = (float) $order['count'];
    $share = is_numeric($remains) && $remains >= 0 && $count > 0
        ? 1 - min($count, (float) $remains) / $count
        : null;

    $refund = $order['refund_amount'] ?? $logged_refund;
    if ($refund === null && $share === null) {
        return null;
    }
    $price = (float) $order['price'];
    $net = $price - min($price, max(0, (float) ($refund ?? order_refund_amount($order, $remains))));
    $cost_share = $share ?? ($price > 0 ? $net / $price : null);
    $cost = $order['full_cost'] === null || $cost_share === null ? null : (float) $order['full_cost'] * $cost_share;
    return ['revenue' => $net, 'cost' => $cost, 'estimated' => $refund === null || ($share === null && $cost !== null)];
}

function report_add_totals(array &$totals, array $row): void
{
    foreach (['orders', 'unknown'] as $key) {
        $totals[$key] += (int) $row[$key];
    }
    foreach (['revenue', 'known_revenue', 'cost'] as $key) {
        $totals[$key] += (float) $row[$key];
    }
}

function report_add_product(array &$products, array $row): void
{
    $product_id = (string) $row['pid'];
    $products[$product_id] ??= [
        'name' => $row['pname'] !== null ? json_decode($row['pname']) : ($product_id !== '' ? '#' . $product_id : 'محصول بدون شناسه'),
        'orders' => 0, 'revenue' => 0.0, 'profit' => 0.0,
    ];
    $products[$product_id]['orders'] += (int) $row['orders'];
    $products[$product_id]['revenue'] += (float) $row['revenue'];
    $products[$product_id]['profit'] += (float) $row['known_revenue'] - (float) $row['cost'];
}

function report_data(array $b): array
{
    global $db;

    $params = [':f' => $b['from'], ':t' => $b['to']];
    $period = 'o.date >= :f AND o.date < :t';
    $empty = ['orders' => 0, 'revenue' => 0.0, 'known_revenue' => 0.0, 'cost' => 0.0, 'unknown' => 0];
    $totals = $empty + [
        'by_status' => array_fill_keys(['completed', 'partial', 'in progress', 'queued'], $empty),
        'partial_estimated' => 0, 'partial_missing' => 0, 'products' => [],
    ];
    $rep = ['currencies' => ['irt' => $totals, 'usd' => $totals], 'legacy_currency' => 0, 'users' => []];

    // Orders store a positive rate only when the invoiced unit was USD.
    $snapshot = "(CASE WHEN JSON_VALID(o.extra_data) THEN o.extra_data ELSE '{}' END)";
    $rate = "CAST(JSON_EXTRACT($snapshot, '$.pricing.usd_rate') AS DECIMAL(30,10))";
    $native_usd = "JSON_UNQUOTE(JSON_EXTRACT($snapshot, '$.pricing.settlement')) = 'usd'";
    $unit = "(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT($snapshot, '$.pricing.report_currency')) = 'usd'
        OR (JSON_EXTRACT($snapshot, '$.pricing.report_currency') IS NULL AND ($native_usd OR $rate > 0)) THEN 'usd' ELSE 'irt' END)";
    $divisor = "COALESCE(CAST(JSON_EXTRACT($snapshot, '$.pricing.report_divisor') AS DECIMAL(40,18)), CASE WHEN $rate > 0 THEN $rate ELSE 1 END)";
    $legacy = "JSON_EXTRACT($snapshot, '$.pricing.currency') IS NULL";
    $from = 'FROM <orders> AS o LEFT JOIN <products> AS p ON p.id = o.product_id';
    $sql = "SELECT $unit AS currency, o.status, o.product_id AS pid, p.name AS pname, COUNT(*) AS `orders`,
        SUM(1.0 * o.price / $divisor) AS revenue,
        SUM(CASE WHEN o.cost IS NOT NULL THEN 1.0 * o.price / $divisor ELSE 0 END) AS known_revenue,
        SUM(1.0 * o.cost / $divisor) AS cost,
        SUM(CASE WHEN o.cost IS NULL THEN 1 ELSE 0 END) AS `unknown`,
        SUM(CASE WHEN $legacy THEN 1 ELSE 0 END) AS legacy_currency
        $from WHERE $period AND o.status IN ('completed', 'in progress', 'pending', 'waiting', 'sending')
        GROUP BY currency, o.status, o.product_id, p.name";
    $result = $db->query($sql, $params);
    if ($result) {
        foreach ($result as $row) {
            $currency = $row['currency'];
            $bucket = array_key_exists($row['status'], $totals['by_status']) ? $row['status'] : 'queued';
            report_add_totals($rep['currencies'][$currency]['by_status'][$bucket], $row);
            if ($bucket === 'completed') {
                report_add_product($rep['currencies'][$currency]['products'], $row);
            }
            $rep['legacy_currency'] += (int) $row['legacy_currency'];
        }
    }

    $result = $db->query("SELECT o.id, o.user_id, o.product_id AS pid, p.name AS pname, o.price, o.count,
        o.refund_amount, o.provider_result, o.cost AS full_cost, $unit AS currency, $divisor AS fx, $legacy AS legacy_currency
        $from WHERE $period AND o.status = 'partial'", $params);
    $partials = $result ? $result->fetchAll(PDO::FETCH_ASSOC) : [];
    $legacy_ids = [];
    foreach ($partials as $order) {
        if ($order['refund_amount'] === null) {
            $legacy_ids[] = (string) $order['id'];
        }
    }
    // Older partial orders recorded their refunds only in the wallet ledger.
    $refunds = order_refunds($legacy_ids, $b['from']);
    $user_adjustments = [];
    foreach ($partials as $order) {
        $amounts = report_partial_amounts($order, $refunds[(string) $order['id']] ?? null);
        $cost = $amounts['cost'] ?? null;
        $revenue = $amounts['revenue'] ?? 0.0;
        $currency = $order['currency'];
        $divisor = (float) $order['fx'];
        $row = [
            'pid' => $order['pid'], 'pname' => $order['pname'], 'orders' => 1, 'revenue' => $revenue / $divisor,
            'known_revenue' => $cost === null ? 0.0 : $revenue / $divisor, 'cost' => ($cost ?? 0.0) / $divisor,
            'unknown' => $amounts !== null && $cost === null ? 1 : 0,
        ];
        report_add_totals($rep['currencies'][$currency]['by_status']['partial'], $row);
        $rep['currencies'][$currency]['partial_missing'] += (int) ($amounts === null);
        $rep['currencies'][$currency]['partial_estimated'] += (int) ($amounts['estimated'] ?? false);
        $rep['legacy_currency'] += (int) $order['legacy_currency'];
        if ($amounts !== null) {
            report_add_product($rep['currencies'][$currency]['products'], $row);
        }

        $price = (float) $order['price'];
        $baseline = $price - min($price, max(0, (float) $order['refund_amount']));
        if ($revenue < $baseline || $amounts === null) {
            $user_id = $order['user_id'];
            $adjustment = $user_adjustments[$user_id] ?? ['spent' => 0.0, 'orders' => 0];
            $adjustment['spent'] += $baseline - $revenue;
            $adjustment['orders'] += (int) ($amounts === null);
            $user_adjustments[$user_id] = $adjustment;
        }
    }
    foreach ($rep['currencies'] as &$group) {
        report_add_totals($group, $group['by_status']['completed']);
        report_add_totals($group, $group['by_status']['partial']);
        usort($group['products'], static fn ($a, $b) => $b['profit'] <=> $a['profit']);
        $group['products'] = array_slice($group['products'], 0, 5);
    }
    unset($group);

    $refund = "(CASE WHEN o.refund_amount > o.price THEN o.price WHEN o.refund_amount > 0 THEN o.refund_amount ELSE 0 END)";
    $net = "(o.price - CASE WHEN o.status = 'partial' THEN $refund ELSE 0 END)";
    $rank_limit = 5 + count($user_adjustments);
    $result = $db->query("SELECT o.user_id, COUNT(*) AS n, SUM($net) AS s FROM <orders> AS o
        WHERE $period AND o.status IN ('completed', 'partial') GROUP BY o.user_id ORDER BY s DESC LIMIT $rank_limit", $params);
    foreach ($result ? $result->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        $adjustment = $user_adjustments[$row['user_id']] ?? ['spent' => 0.0, 'orders' => 0];
        $count = (int) $row['n'] - $adjustment['orders'];
        if ($count > 0) {
            $rep['users'][] = ['user_id' => $row['user_id'], 'orders' => $count, 'spent' => (float) $row['s'] - $adjustment['spent']];
        }
    }
    usort($rep['users'], static fn ($a, $b) => $b['spent'] <=> $a['spent']);
    $rep['users'] = array_slice($rep['users'], 0, 5);

    $result = $db->query("SELECT COUNT(*) AS n, SUM(amount) AS s FROM <transactions> WHERE type IN ('payment', 'payment_offline') AND status = 1 AND date >= :f AND date < :t", $params);
    $row = $result ? $result->fetch(PDO::FETCH_ASSOC) : [];
    $rep['charged'] = (float) ($row['s'] ?? 0);
    $rep['charged_count'] = (int) ($row['n'] ?? 0);

    $rep['new_users'] = (int) $db->count('users_information', ['join_date[>=]' => $b['from'], 'join_date[<]' => $b['to']]);

    # last_msg only knows the last day of a user: periods that end today are exact, yesterday comes from the saved daily numbers
    $rep['active_users'] = null;
    if ($b['b'] === day_index() + 1) {
        $rep['active_users'] = active_users_since($b['from']);
    } elseif ($b['period'] === 'yesterday') {
        $rep['active_users'] = activity_snapshot()[$b['a']] ?? null;
    }

    $rep['loss'] = loss_products();

    return $rep;
}

# ---- orders list for the admins: stuck, old, by status, and a search ----

function orders_list_filters(): array
{
    return admin_label('order_filters');
}

function order_reference_number(string $reference): ?string
{
    $reference = convertnumber(trim($reference), true);
    return preg_match('/^#?(?:order_)?([0-9]+)$/iD', $reference, $match) ? $match[1] : null;
}

# where of the orders list; filter "s" is the search of $query (order id, user id, tracking code, link or product name)
function orders_list_where(string $filter, string $query = ''): array
{
    $open = ['pending', 'in progress', 'waiting', 'sending', 'send_failed', 'needs_review'];

    switch ($filter) {
        case 's':
            $q = trim($query);
            if ($q === '') {
                return [];
            }
            $number = order_reference_number($q);
            if ($number !== null) {
                if (str_starts_with($q, '#') || str_starts_with(strtolower($q), 'order_')) {
                    return ['id' => $number];
                }
                return ['OR' => ['id' => $number, 'user_id' => $number, 'code_api' => $q === $number ? $q : [$q, $number]]];
            }
            return ['OR' => ['link[~]' => $q, 'product[~]' => $q, 'code_api' => $q]];
        case 'stuck':
            $hours = max(1, (int) get_option('stuck_hours', 6));
            return ['AND' => ['status' => $open, 'date[<]' => time() - $hours * 3600]];
        case 'old':
            return ['AND' => ['status' => $open, 'date[<]' => time() - 86400]];
        case 'progress':
            return ['status' => 'in progress'];
        case 'issues':
            return ['status' => ['send_failed', 'needs_review', 'error', 'unknown', 'unknow']];
        case 'pending':
        case 'waiting':
        case 'partial':
        case 'error':
        case 'canceled':
        case 'completed':
            return ['status' => $filter];
    }
    return [];
}

# one page of the list: ['rows', 'ids', 'total', 'page', 'pages']
function orders_list_page(string $filter, int $page, string $query = ''): array
{
    global $db;

    $per_page = 8;
    $discount_buyers = null;
    if ($filter === 'discount') {
        $snapshot = "(CASE WHEN JSON_VALID(extra_data) THEN extra_data ELSE '{}' END)";
        $discount_where = "JSON_EXTRACT($snapshot, '$.order_code.code') IS NOT NULL
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT($snapshot, '$.order_code.discount')) AS DECIMAL(30,10)) > 0";
        $stats = $db->query("SELECT COUNT(*) AS total, COUNT(DISTINCT user_id) AS buyers FROM <orders> WHERE $discount_where")->fetch(PDO::FETCH_ASSOC);
        $total = (int) $stats['total'];
        $discount_buyers = (int) $stats['buyers'];
    } else {
        $where = orders_list_where($filter, $query);
        $total = $where ? (int) $db->count('orders', $where) : (int) $db->count('orders');
    }
    $pages = max(1, (int) ceil($total / $per_page));
    $page = max(0, min($page, $pages - 1));

    $columns = ['id', 'status', 'user_id', 'price', 'count', 'product', 'link', 'date', 'api', 'code_api', 'extra_data'];
    if ($filter === 'discount') {
        $offset = $page * $per_page;
        $rows = $db->query('SELECT <' . implode('>, <', $columns) . "> FROM <orders> WHERE $discount_where ORDER BY id DESC LIMIT $offset, $per_page")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $rows = $db->select('orders', $columns, $where + [
            'ORDER' => ['id' => 'DESC'],
            'LIMIT' => [$page * $per_page, $per_page],
        ]) ?: [];
    }

    return [
        'rows' => $rows,
        'ids' => array_map('intval', array_column($rows, 'id')),
        'total' => $total,
        'discount_buyers' => $discount_buyers,
        'page' => $page,
        'pages' => $pages,
    ];
}

function order_status_label($status): string
{
    return admin_label('order_status')[$status] ?? escapeHtml((string) $status);
}

# ---- invoice rounding panel: status, multiple and examples with random amounts ----

# amounts of different shapes (a little over a multiple, exact, a little under, smaller than the step, big) and what they become
function invoice_round_examples(float $step): array
{
    if ($step <= 0) {
        return [];
    }
    $cents = max(1, (int) floor($step * 100) - 1);
    $amounts = [
        random_int(2, 900) * $step + random_int(1, $cents) / 100,
        random_int(2, 900) * $step,
        random_int(2, 900) * $step - random_int(1, min($cents, 500)) / 100,
        max(0.01, round(random_int(1, 9999) / 10000 * $step, 2)),
        random_int(1000000, 90000000) + random_int(1, 99) / 100,
    ];
    shuffle($amounts);

    $rows = [];
    foreach ($amounts as $amount) {
        $amount = round($amount, 2);
        $total = round_up($amount, $step);
        $rows[] = ['amount' => $amount, 'total' => $total, 'diff' => round($total - $amount, 2)];
    }
    return $rows;
}

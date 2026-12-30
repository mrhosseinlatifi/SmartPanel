<?php

// fee = percent of amount, capped at max_fee (0 = no cap)
function calculateGatewayCommission($amount, $percent_fee, $max_fee = 0)
{
  if ($percent_fee <= 0) {
    return 0;
  }

  $commission = num_calc(num_calc($amount) * $percent_fee / 100);

  if ($max_fee > 0 && $commission > $max_fee) {
    $commission = $max_fee;
  }

  return $commission;
}

function calculateGatewayAmount($amount, $gatewayType, $percent_fee, $max_fee = 0)
{
  $chargedAmount = num_calc($amount) + calculateGatewayCommission($amount, $percent_fee, $max_fee);

  if (isIranianGatewayType($gatewayType)) {
    return normalizeIrtAmount($chargedAmount);
  }

  return $chargedAmount;
}

function isIranianGatewayType($gatewayType)
{
  $gatewayType = strtolower(trim((string) $gatewayType));

  return !in_array($gatewayType, ['crypto', 'usd', 'usdt'], true);
}

function normalizeIrtAmount($amount)
{
  return (int) floor(round((float) $amount, 6));
}

function markPaymentAsSuccessful($transactionId, $trackingCode, $paymentGateway)
{
  global $payment_credit_result, $result_payment;

  $payment_credit_result = settle_gateway_payment(
    (int) $transactionId,
    trim((string) $trackingCode),
    trim((string) $paymentGateway),
    gift_source_of_gateway($result_payment['type'])
  );
  return $payment_credit_result !== null && empty($payment_credit_result['pending']);
}

function select_gateway_payment_card(array $cards, string $gateway, int $code): ?string
{
  global $domin, $idbot;

  if (count($cards) <= 1) {
    return $cards[0] ?? null;
  }

  $selected = $_GET['card'] ?? null;
  $choices = [];
  foreach ($cards as $index => $card) {
    $token = payment_sign($gateway, $code, 'card:' . $card);
    if (is_string($selected) && hash_equals($token, $selected)) {
      return $card;
    }
    $label = 'کارت ' . ($index + 1) . ' با چهار رقم پایانی ' . substr($card, -4);
    $choices[$label] = payment_url($domin, $gateway, $code, 'get', ['card' => $token]);
  }

  payment_view('info', [
    'title' => 'انتخاب کارت پرداخت',
    'message' => 'کارتی را که با آن پرداخت می‌کنید انتخاب کنید.',
    'links' => $choices,
    'idbot' => $idbot,
  ]);
  exit;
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

# signature of a payment link: the invoice number alone is guessable, so links to payment/index.php carry sig=
function payment_sign($file, $code, $action)
{
    return substr(hash_hmac('sha256', $file . '|' . (int) $code . '|' . $action, hash_hmac('sha256', 'payment-link|' . Token, sec_code)), 0, 24);
}

function payment_url($domin, $file, $code, $action, array $extra = [])
{
    return 'https://' . $domin . '/payment/index.php?' . http_build_query(
        ['file' => $file, 'code' => (int) $code, 'action' => $action] + $extra + ['sig' => payment_sign($file, $code, $action)]
    );
}

# a link without a valid sig is accepted only for invoices made before payment_sig_since (set by update93.php)
function payment_link_valid($file, $code, $action, $sig)
{
    global $db;

    if (is_string($sig) && $sig !== '' && hash_equals(payment_sign($file, $code, $action), $sig)) {
        return true;
    }

    $since = (int) get_option('payment_sig_since', 0);
    $created = (int) $db->get('transactions', 'date', ['id' => (int) $code]);
    return $since > 0 && $created > 0 && $created < $since;
}

function payment_expiry_seconds(): int
{
    $minutes = filter_var(get_option('payment_expiry_minutes', 2880), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, 60)],
    ]);
    return ($minutes === false ? 2880 : $minutes) * 60;
}

function expire_unpaid_payments(?int $id = null): void
{
    global $db;

    $now = time();
    $where = ['type' => 'payment', 'status' => [2, 3], 'date[<]' => $now - payment_expiry_seconds()];
    if ($id !== null) {
        $where['id'] = $id;
    }

    $db->update('transactions', ['status' => 4, 's_date' => $now], $where);
}

function redirect_payment($url)
{
    global $idbot;

    if (!is_string($url) || !preg_match('#^https?://#i', $url) || !parse_url($url, PHP_URL_HOST)) {
        if (function_exists('payment_fail_page')) {
            payment_fail_page('error', 502);
        }
        http_response_code(502);
        return;
    }

    if (function_exists('payment_view')) {
        payment_view('redirect', ['url' => $url, 'idbot' => $idbot ?? '']);
        return;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }

    $scriptUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $htmlUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo "<!DOCTYPE html><meta charset='utf-8'>";
    echo '<script>window.location.href=' . $scriptUrl . ';</script>';
    echo "<noscript><meta http-equiv='refresh' content='0;url=" . $htmlUrl . "'/></noscript>";
}

# Balance to USD for crypto gateways. A zero rate keeps the wallet amount as entered.
function toman_to_usd($amount, $rate = null): ?string
{
    $rate = num_calc($rate ?? get_option('usd_rate', 0));
    if (num_calc($amount) <= 0) {
        return null;
    }
    $cents = floor(round(num_calc($amount) / ($rate > 0 ? $rate : 1) * 100, 6));
    return num_round(max(1, $cents) / 100, 2);
}

# ---- referral commission (the gift_payment %) ----

# Preserve the previous charge/order choice until the charge switch is explicitly set.
function referral_commission_switches(array $free): array
{
    return $free + [
        'gift_payment' => 0,
        'gift_order' => 0,
        'gift_payment_charge' => (int) empty($free['gift_order']),
        'gift_src_iran' => 1,
        'gift_src_crypto' => 1,
        'gift_src_starz' => 1,
        'gift_src_card' => 1,
    ];
}

function referral_commission_sources(?array $status = null): array
{
    $status ??= $GLOBALS['section_status'] ?? json_decode((string) get_option('section_status'), true);
    $free = referral_commission_switches($status['free'] ?? []);
    if (empty($status['main']['free']) || empty($free['gift_payment'])) {
        return [];
    }
    $sources = [];
    if ($free['gift_payment_charge']) {
        foreach (['iran', 'crypto', 'starz', 'card'] as $name) {
            if ($free['gift_src_' . $name]) {
                $sources[] = $name;
            }
        }
    }
    if (!empty($free['gift_order'])) {
        $sources[] = 'order';
    }
    return $sources;
}

# Use the previous shared setting until a separate value is saved for this option.
function referral_commission_option(string $option): float
{
    $is_cap = str_ends_with($option, '_max');
    $legacy = get_option($is_cap ? 'gift_payment_max' : 'gift_payment', $is_cap ? 0 : 5);
    return num_calc(get_option($option, $legacy));
}

function referral_commission_description(): string
{
    $sources = referral_commission_sources();
    $labels = [];
    if (array_diff($sources, ['order'])) {
        $labels['gift_payment_charge'] = 'شارژ حساب';
    }
    if (in_array('order', $sources, true)) {
        $labels['gift_order'] = 'سفارش تکمیل‌شده';
    }

    $descriptions = [];
    foreach ($labels as $key => $label) {
        $percent = nformat(referral_commission_option($key . '_percent'), 10);
        $max = referral_commission_option($key . '_max');
        $cap = $max > 0 ? ' (تا ' . nformat($max, 10) . ' تومان)' : '';
        $descriptions[] = "{$percent}٪ از مبلغ هر {$label} زیرمجموعه{$cap}";
    }
    return implode(' و ', $descriptions);
}

function gift_source_of_gateway($type): string
{
    return in_array(strtolower(trim((string) $type)), ['crypto', 'usd', 'usdt'], true) ? 'crypto' : 'iran';
}

# pays the commission of the user's referrer. $source: iran | crypto | starz | card for a charge, order for a completed order.
# Returns the paid amount (0 when nothing is due).
function record_referral_commission(array $user, $amount, string $source): ?array
{
    global $db;

    $fid = $user['user_id'];
    $referral_id = $user['referral_id'] ?? 0;
    if (!($referral_id > 0) || text_contains($referral_id, 'off') || $fid == $referral_id) {
        return null;
    }

    if (!in_array($source, referral_commission_sources(), true)) {
        return null;
    }

    $option = $source === 'order' ? 'gift_order' : 'gift_payment_charge';
    $gifi = num_calc(num_calc($amount) * referral_commission_option($option . '_percent') / 100);
    $max = referral_commission_option($option . '_max');
    if ($max > 0 && $gifi > $max) {
        $gifi = $max;
    }
    $referrer = $gifi > 0 ? wallet_user_for_update($referral_id) : null;
    if (!$referrer) {
        return null;
    }

    $old_balance = $referrer['gift'];
    $new_balance = num_calc($old_balance + $gifi);
    if (!insertTransaction('gift', $referral_id, $old_balance, $new_balance, $gifi, $source === 'order' ? 'GiftOrder' : 'GiftPayment')) {
        throw new RuntimeException(media_text('diagnostics.referral_record_failed'));
    }
    $db->update('users_information', ['gift[+]' => num_db($gifi), 'gift_payment[+]' => num_db($gifi)], ['user_id' => $referral_id]);

    return ['user' => $fid, 'referrer' => $referral_id, 'amount' => $amount, 'source' => $source, 'commission' => $gifi];
}

function notify_referral_commission(?array $entry, string $name = ''): void
{
    global $bot, $media;

    if (!$entry) {
        return;
    }
    $fid = $entry['user'];
    if ($name === '') {
        $name = $bot->getChatMember($fid)['user']['first_name'] ?? (string) $fid;
    }
    $bot->sm($entry['referrer'], $media->text($entry['source'] === 'order' ? 'refral_gift_order' : 'refral_gift_payment', [$fid, $name, $entry['amount'], $entry['commission']]));
}

function referral_commission(array $user, $amount, string $source, string $name = '')
{
    $entry = wallet_transaction(fn () => record_referral_commission($user, $amount, $source));
    notify_referral_commission($entry, $name);
    return $entry['commission'] ?? 0;
}

# call it right after a successful claim of the status change to completed, so it runs once per order
function referral_commission_order(array $order)
{
    global $db;

    if (!in_array('order', referral_commission_sources(), true)) {
        return 0;
    }
    $user = $db->get('users_information', '*', ['user_id' => $order['user_id']]);
    return $user ? referral_commission($user, $order['price'], 'order') : 0;
}

function normalize_payment_card($value): ?string
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $card = preg_replace('/[\s-]+/u', '', convertnumber((string) $value, true));
    return preg_match('/^[0-9]{16,19}$/D', $card ?? '') ? $card : null;
}

function require_payment_card_verification(array $user, bool $enabled, $amount = null): bool
{
    global $settings;

    if (!$enabled || normalize_payment_card($user['payment_card']) !== null) {
        return false;
    }
    if ($user['payment_card'] === 'wait') {
        sm_user(['wait_verify_card']);
        return true;
    }
    if ($amount === null || $amount < $settings['min_kyc']) {
        return false;
    }

    user_set_step('verify_card');
    sm_user(['verify_msg', $settings['text_kyc']], ['back']);
    return true;
}

function user_payment_cards(array $user): array
{
    $primary = normalize_payment_card($user['payment_card'] ?? null);
    if ($primary === null) {
        return [];
    }

    $extra = json_decode((string) get_user_setting((int) $user['user_id'], 'extra_payment_cards'), true);
    $cards = array_map('normalize_payment_card', is_array($extra) ? $extra : []);
    return array_values(array_unique(array_filter([$primary, ...$cards])));
}

function update_user_payment_card(int $id, string $card, bool $remove = false): bool
{
    global $db;

    return wallet_transaction(function () use ($db, $id, $card, $remove) {
        $user = $db->query('SELECT user_id, payment_card FROM <users_information> WHERE user_id = :id FOR UPDATE', [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return false;
        }

        unset($GLOBALS['meta_settings_cache']['user'][$id]);
        $cards = user_payment_cards($user);
        $exists = in_array($card, $cards, true);
        if ($remove !== $exists) {
            return false;
        }

        $cards = $remove ? array_values(array_diff($cards, [$card])) : [...$cards, $card];
        $db->update('users_information', ['payment_card' => $cards[0] ?? '0'], ['user_id' => $id]);
        $extra = array_slice($cards, 1);
        set_user_setting($id, 'extra_payment_cards', $extra ? json_encode($extra) : null);
        return true;
    });
}

function show_user_card_panel(int $id, ?string $feedback = null): void
{
    admin_data(['step' => 'userinfo_cards', 'data[JSON]' => ['user_id' => $id]]);
    if ($feedback !== null) {
        sm_admin([$feedback]);
    }
    sm_admin(['userinfo_cards', user_payment_cards(get_user($id) ?: [])], ['userinfo_cards']);
}

function user_phone_verified(array $user): bool
{
    $number = (string) ($user['number'] ?? '');
    return $number !== '' && $number !== '0' && !str_ends_with($number, 'off');
}

function user_needs_phone_verification(array $user, bool $enabled): bool
{
    $mode = get_user_setting((int) $user['user_id'], 'phone_verification');
    return $mode !== 'exempt' && ($enabled || $mode === 'required') && !user_phone_verified($user);
}

function user_kyc_status($user_id): array
{
    global $db;
    $row = $db->get('users_information', ['user_id', 'number', 'payment_card'], ['user_id' => $user_id]) ?: [];
    return [
        'number' => user_phone_verified($row),
        'card' => normalize_payment_card($row['payment_card'] ?? null) !== null,
    ];
}

function processReferral(string $referral_id, string $fid)
{
    global $section_status, $db, $settings;
    $giftReferral = $section_status['free']['gift_referral'];
    $gift_payment = !empty($section_status['free']['gift_payment']);
    $commission_enabled = (bool) referral_commission_sources($section_status);

    if ($giftReferral && $gift_payment) {

        $usResult = $db->get('users_information', '*', ['user_id' => $referral_id]);
        $old_balance = $usResult['gift'];
        $new_balance = num_calc($old_balance + $settings['gift_referral']);
        insertTransaction('gift', $referral_id, $old_balance, $new_balance, $settings['gift_referral'], 'GiftJoin');

        user_set_data(['gift[+]' => $settings['gift_referral'], 'referral[+]' => 1, 'gift_referral[+]' => $settings['gift_referral']], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'referral_id' => $referral_id, 'join_date' => time()]);
            StartGift($fid);
        } else {
            $db->update('users_information', ['referral_id' => $referral_id, 'join_date' => time()], ['user_id' => $fid]);
        }

        $notice = $commission_enabled
            ? ['gift', [1, $settings['gift_referral']]]
            : ['gift', [3, $settings['gift_referral']]];
        sm_user($notice, null, $referral_id);
    } elseif ($giftReferral) {

        $usResult = $db->get('users_information', '*', ['user_id' => $referral_id]);
        $old_balance = $usResult['gift'];
        $new_balance = num_calc($old_balance + $settings['gift_referral']);
        insertTransaction('gift', $referral_id, $old_balance, $new_balance, $settings['gift_referral'], 'GiftJoin');

        user_set_data(['gift[+]' => $settings['gift_referral'], 'referral[+]' => 1, 'gift_referral[+]' => $settings['gift_referral']], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'join_date' => time()]);
            StartGift($fid);
        }

        sm_user(['gift', [3, $settings['gift_referral']]], null, $referral_id);
    } elseif ($gift_payment) {
        user_set_data(['referral[+]' => 1], $referral_id);

        if (!$db->has('users_information', ['user_id' => $fid])) {
            $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'referral_id' => $referral_id, 'join_date' => time()]);
            StartGift($fid);
        } else {
            $db->update('users_information', ['referral_id' => $referral_id, 'join_date' => time()], ['user_id' => $fid]);
        }
        if ($commission_enabled) {
            sm_user(['gift', [2]], null, $referral_id);
        }
    }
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

function insertTransaction(string $type, $id, $old, $new, $amount, $type2, int $admin = 0)
{
    global $db;

    if (!is_numeric($id) || !is_numeric($amount) || !is_numeric($old) || !is_numeric($new)) {
        return false;
    }

    $amount = num_db($amount);

    $data = [
        'user_id' => (int)$id,
        'status' => 1,
        'type' => $type,
        'amount' => $amount,
        'data[JSON]' => [
            'old' => num_db($old),
            'new' => num_db($new),
            'amount' => $amount,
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
        error_log(media_text('diagnostics.transaction_insert_failed', ['error' => $e->getMessage()]));
        return false;
    }
}

function wallet_user_for_update($user_id): ?array
{
    global $db;

    $row = $db->query('SELECT * FROM <users_information> WHERE user_id = :id FOR UPDATE', [':id' => (int) $user_id])->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function confirm_admin_wallet_change(int $admin_id, int $user_id, string $pending_data, string $amount, bool $decrease): ?string
{
    global $db;

    return wallet_transaction(function () use ($db, $admin_id, $user_id, $pending_data, $amount, $decrease) {
        $claim = $db->update('admins', ['step' => 'userinfo_2', 'data[JSON]' => ['user_id' => $user_id]], [
            'user_id' => $admin_id, 'step' => 'userinfo_4', 'data' => $pending_data,
        ]);
        if (!$claim->rowCount()) {
            return null;
        }

        $user = wallet_user_for_update($user_id);
        if (!$user) {
            throw new RuntimeException('User disappeared before the balance adjustment.');
        }
        $operation = $decrease ? 'balance[-]' : 'balance[+]';
        $changed = $db->update('users_information', [$operation => $amount], ['user_id' => $user_id]);
        $balance = $db->get('users_information', 'balance', ['user_id' => $user_id]);
        $type = $decrease ? 'decrease' : 'increase';
        if (!$changed->rowCount() || !insertTransaction('managment', $user_id, $user['balance'], $balance, $amount, $type, $admin_id)) {
            throw new RuntimeException('The balance adjustment could not be recorded.');
        }
        return (string) $balance;
    });
}

function wallet_invoice_for_update($id): ?array
{
    global $db;

    $row = $db->query('SELECT * FROM <transactions> WHERE id = :id FOR UPDATE', [':id' => (int) $id])->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function wallet_record_movement(string $type, array $user, $amount, $reference): void
{
    $before = $user['balance'];
    $after = num_calc($before) + ($type === 'orders' ? -num_calc($amount) : num_calc($amount));
    if (!insertTransaction($type, $user['user_id'], $before, $after, $amount, $reference)) {
        throw new RuntimeException(media_text('diagnostics.wallet_movement_record_failed', ['type' => $type]));
    }
}

function wallet_payment_credit(array $invoice, array $user, $amount, array $details, array $changes = []): array
{
    global $db;

    $details['credited'] = num_db($amount);
    $details['old'] = num_db($user['balance']);
    $details['new'] = num_db(num_calc($user['balance']) + num_calc($amount));
    $status = ['status' => 1, 's_date' => time(), 'data[JSON]' => $details];
    $db->update('transactions', $status + $changes, ['id' => $invoice['id']]);
    $db->update('users_information', ['balance[+]' => num_db($amount), 'amount_paid[+]' => num_db($amount)], ['user_id' => $user['user_id']]);

    return ['user' => $user, 'amount' => $amount, 'balance' => $details['new']];
}

function settle_gateway_payment(int $transactionId, string $trackingCode, string $paymentGateway, string $source): ?array
{
    global $db;

    if ($transactionId <= 0 || $trackingCode === '' || $trackingCode === '0' || $paymentGateway === '') {
        return null;
    }

    $key = 'gateway:' . $paymentGateway . ':' . $trackingCode;
    $result = db_named_lock($key, 5, fn () => wallet_transaction(function () use ($db, $transactionId, $trackingCode, $paymentGateway, $source) {
        $invoice = wallet_invoice_for_update($transactionId);
        if (!$invoice || $invoice['type'] !== 'payment' || $invoice['getway'] !== $paymentGateway) {
            return null;
        }
        if ((int) $invoice['status'] === 1 && (string) $invoice['tracking_code'] === $trackingCode) {
            return ['duplicate' => true];
        }
        // A gateway can confirm a payment after its link has expired.
        if (!in_array((int) $invoice['status'], [3, 4], true) || $db->has('transactions', [
            'tracking_code' => $trackingCode, 'type' => 'payment', 'status' => 1,
            'getway' => $paymentGateway, 'id[!]' => $transactionId,
        ])) {
            return null;
        }

        $user = wallet_user_for_update($invoice['user_id']);
        if (!$user) {
            throw new RuntimeException(media_text('diagnostics.payment_wallet_missing', ['payment' => $transactionId]));
        }
        $details = json_decode($invoice['data'] ?? '', true) ?: [];
        $amount = num_calc($invoice['amount']);
        if (!empty($details['discount'])) {
            $gift = $db->get('gift_code', '*', ['status' => 1, 'code' => $details['discount'], 'type' => 'percent']);
            if ($gift && gift_code_use($gift, $user['user_id'])) {
                $rule = json_decode($gift['amount'], true) ?: [];
                $amount += min($amount * num_calc($rule['amount'] ?? 0) / 100, num_calc($rule['max'] ?? 0));
            }
        }

        $credit = wallet_payment_credit($invoice, $user, num_db($amount), $details, ['tracking_code' => $trackingCode]);
        $credit['commission'] = record_referral_commission($user, $invoice['amount'], $source);
        return $credit;
    }) ?? ['rejected' => true]);

    if ($result === null) {
        return ['pending' => true];
    }
    return !empty($result['rejected']) ? null : $result;
}

function settle_offline_payment($id, $admin, ?string $override = null): ?array
{
    return wallet_transaction(function () use ($id, $admin, $override) {
        $invoice = wallet_invoice_for_update($id);
        if (!$invoice || $invoice['type'] !== 'payment_offline') {
            return null;
        }
        $details = json_decode($invoice['data'] ?? '', true) ?: [];
        $legacy_edit = $override !== null && (int) $invoice['status'] === 1 && !empty($details['manual'])
            && (string) ($details['admin'] ?? '') === (string) $admin && !isset($details['old'], $details['new']);
        if ((int) $invoice['status'] !== 2 && !$legacy_edit) {
            return null;
        }
        $user = wallet_user_for_update($invoice['user_id']);
        if (!$user) {
            throw new RuntimeException(media_text('diagnostics.offline_payment_wallet_missing', ['payment' => $id]));
        }
        $amount = $override ?? $invoice['amount'];
        $details['admin'] = $admin;
        if ($override !== null) {
            $details['manual'] = 1;
            $details['old_amount'] = $invoice['amount'];
            $details['amountAdmin'] = $override;
        }
        $result = wallet_payment_credit($invoice, $user, $amount, $details, ['amount' => num_db($amount)]);
        $result['commission'] = record_referral_commission($user, $amount, 'card');
        return $result;
    });
}

function transaction_save_admin_messages($id, array $responses): void
{
    global $db;

    $messages = notice_message_refs($responses);
    if (!$messages) {
        return;
    }

    wallet_transaction(function () use ($db, $id, $messages) {
        $transaction = wallet_invoice_for_update($id);
        if ($transaction) {
            $details = json_decode($transaction['data'] ?? '', true) ?: [];
            $details['admin_messages'] = $messages + ($details['admin_messages'] ?? []);
            $db->update('transactions', ['data[JSON]' => $details], ['id' => $id]);
        }
    });

    // An admin may have decided while the bot was still sending the other copies.
    transaction_publish_admin_buttons($id);
}

function transaction_publish_admin_buttons($id, ?array $clicked = null, bool $all = true): void
{
    global $bot, $db, $media;

    $transaction = $db->get('transactions', ['type', 'status', 'data'], ['id' => $id]);
    if (!$transaction || !in_array((int) $transaction['status'], [0, 1], true)) {
        return;
    }
    $approved = (int) $transaction['status'] === 1;
    $keyboard = match ($transaction['type']) {
        'payment_offline' => media_admin_instance()->akeys('receipt_check', $approved ? 'OK' : 'NOK'),
        'gift_payout' => $media->akeys('gift_payouts', $approved ? 1 : 2),
        default => null,
    };
    if ($keyboard === null) {
        return;
    }

    $details = json_decode($transaction['data'] ?? '', true) ?: [];
    $messages = $all ? ($details['admin_messages'] ?? []) : [];
    if ($clicked !== null) {
        $messages[$clicked['chat'] . ':' . $clicked['message']] = $clicked;
    }
    foreach ($messages as $message) {
        $bot->edit_keyboard($message['chat'], $message['message'], $keyboard);
    }
}

function reject_offline_payment($id, $admin): bool
{
    global $db;

    return wallet_transaction(function () use ($db, $id, $admin) {
        $invoice = wallet_invoice_for_update($id);
        if (!$invoice || $invoice['type'] !== 'payment_offline' || (int) $invoice['status'] !== 2) {
            return false;
        }
        $details = json_decode($invoice['data'] ?? '', true) ?: [];
        $details['admin'] = $admin;
        $db->update('transactions', ['status' => 0, 's_date' => time(), 'data[JSON]' => $details], ['id' => $id]);
        return true;
    });
}

function record_offline_rejection_reason($id, $admin, string $reason): ?array
{
    global $db;

    return wallet_transaction(function () use ($db, $id, $admin, $reason) {
        $invoice = wallet_invoice_for_update($id);
        if (!$invoice || $invoice['type'] !== 'payment_offline' || (int) $invoice['status'] !== 0) {
            return null;
        }
        $details = json_decode($invoice['data'] ?? '', true) ?: [];
        if ((string) ($details['admin'] ?? '') !== (string) $admin || isset($details['rejection_reason'])) {
            return null;
        }
        $details['rejection_reason'] = $reason;
        $db->update('transactions', ['data[JSON]' => $details], ['id' => $id]);
        return $invoice;
    });
}

function settle_gift_payout($id, bool $approved): ?array
{
    global $db;

    return wallet_transaction(function () use ($db, $id, $approved) {
        $payout = wallet_invoice_for_update($id);
        if (!$payout || $payout['type'] !== 'gift_payout' || (int) $payout['status'] !== 2) {
            return null;
        }
        if (!$approved && !wallet_user_for_update($payout['user_id'])) {
            return null;
        }
        if (!$approved) {
            $db->update('users_information', ['gift[+]' => $payout['amount']], ['user_id' => $payout['user_id']]);
        }
        $db->update('transactions', ['status' => $approved ? 1 : 0, 's_date' => time()], ['id' => $id]);
        return $payout;
    });
}

function wallet_transfer(array $request, int $recipient_id, string $amount): array
{
    global $db;

    $sender_id = (int) $request['user_id'];
    if ($sender_id === $recipient_id || $amount <= 0) {
        return ['state' => 'stale'];
    }
    return wallet_transaction(function () use ($db, $request, $sender_id, $recipient_id, $amount) {
        $first = wallet_user_for_update(min($sender_id, $recipient_id));
        $second = wallet_user_for_update(max($sender_id, $recipient_id));
        [$sender, $recipient] = $sender_id < $recipient_id ? [$first, $second] : [$second, $first];
        if (!$sender || !$recipient || $sender['step'] !== 'move_3' || $sender['data'] !== $request['data']) {
            return ['state' => 'stale'];
        }
        if ($sender['balance'] < $amount) {
            $db->update('users_information', ['step' => 'none'], ['user_id' => $sender_id]);
            return ['state' => 'balance', 'balance' => $sender['balance']];
        }
        $db->update('users_information', ['balance[-]' => $amount, 'step' => 'none'], ['user_id' => $sender_id]);
        $db->update('users_information', ['balance[+]' => $amount], ['user_id' => $recipient_id]);
        if (!insertTransaction('send_balance', $sender_id, $sender['balance'], num_calc($sender['balance']) - num_calc($amount), $amount, $recipient_id)
            || !insertTransaction('receive_balance', $recipient_id, $recipient['balance'], num_calc($recipient['balance']) + num_calc($amount), $amount, $sender_id)) {
            throw new RuntimeException(media_text('diagnostics.wallet_transfer_record_failed'));
        }
        return ['state' => 'sent'];
    });
}

function wallet_redeem_charge_code($user_id, array $code): ?string
{
    global $db;

    return wallet_transaction(function () use ($db, $user_id, $code) {
        $user = wallet_user_for_update($user_id);
        if (!$user || $user['step'] !== 'charge_1' || !gift_code_use($code, $user_id)) {
            return null;
        }
        $details = json_decode($code['amount'], true) ?: [];
        $amount = num_db($details['amount'] ?? 0);
        $db->update('users_information', ['balance[+]' => $amount, 'step' => 'none'], ['user_id' => $user_id]);
        wallet_record_movement('gift_code', $user, $amount, 'charge');
        return $amount;
    });
}

function admin_gift_code_preview(array $gift, array $source): void
{
    admin_data(['step' => 'cr_code_confirm', 'data[JSON]' => ['gift' => $gift, 'source' => $source]]);
    sm_admin(['preview_discount_code', $gift], ['confirm_discount_code']);
}

# All confirmations for the same code share the lock, including retries of one preview.
function save_gift_code(array $gift, bool $random): array|string
{
    global $db;

    $lock_name = hash('sha256', db_name . ':' . prefix . ':gift_code:' . strtolower($gift['code']));
    try {
        $lock = $db->query('SELECT GET_LOCK(:name, 3)', [':name' => $lock_name]);
        if (!$lock) {
            return 'order_code_save_failed';
        }
        $acquired = (int) $lock->fetchColumn() === 1;
        $lock->closeCursor();
        if (!$acquired) {
            return 'order_code_save_failed';
        }

        try {
            $where = ['code' => $gift['code']];
            if (!$random) {
                $where['status'] = 1;
            }
            if ($db->has('gift_code', $where)) {
                return 'edit_code_error_2';
            }
            $saved = $db->insert('gift_code', $gift);
            if ($saved && $saved->rowCount() === 1) {
                return $db->get('gift_code', '*', ['id' => $db->id()]) ?: 'order_code_save_failed';
            }
            return 'order_code_save_failed';
        } finally {
            try {
                $release = $db->query('SELECT RELEASE_LOCK(:name)', [':name' => $lock_name]);
                if ($release) {
                    $release->closeCursor();
                }
            } catch (Throwable $e) {
                error_log(media_text('diagnostics.gift_code_unlock_failed', ['error' => $e->getMessage()]));
            }
        }
    } catch (Throwable $e) {
        error_log(media_text('diagnostics.gift_code_save_failed', ['error' => $e->getMessage()]));
        return 'order_code_save_failed';
    }
}

# uses a discount code once for a user; false = already used by this user or no uses left ($gift = gift_code row)
# count -1 = no limit on the number of uses, once 0 = a user can use the code more than once
function gift_code_use(array $gift, $user_id): bool
{
    global $db;

    $user_id = (int)$user_id;
    $once = (int)($gift['once'] ?? 1) === 1;
    $unlimited = (int)$gift['count'] < 0;

    # users saved in the old ids column
    $legacy = json_decode($gift['ids'] ?? '', true) ?: [];
    if ($once && in_array($user_id, array_map('intval', $legacy), true)) {
        return false;
    }

    $where = [
        'id' => $gift['id'],
        'status' => 1,
        ($unlimited ? 'count[<]' : 'count[>]') => 0,
    ];
    if (($gift['type'] ?? '') === 'order') {
        $now = time();
        $where['start_date[<=]'] = $now;
        $where['OR'] = ['end_date' => 0, 'end_date[>=]' => $now];
    }
    $claim = $db->update('gift_code', $unlimited ? ['used[+]' => 1] : ['count[-]' => 1, 'used[+]' => 1], $where);
    if (!$claim || $claim->rowCount() < 1) {
        return false;
    }

    if ($once) {
        $insert = $db->query('INSERT IGNORE INTO <gift_code_users> (gift_id, user_id, date) VALUES (:gift_id, :user_id, :date)', [
            ':gift_id' => (int)$gift['id'],
            ':user_id' => $user_id,
            ':date' => time(),
        ]);
        if (!$insert || $insert->rowCount() < 1) {
            # same user twice: give the use back
            gift_code_restore_claim($gift, false);
            return false;
        }
    }

    if (!$unlimited) {
        $db->update('gift_code', ['status' => 0], ['id' => $gift['id'], 'count' => 0, 'status' => 1]);
    }
    return true;
}

function gift_code_restore_claim(array $gift, bool $reactivate): void
{
    global $db;

    $where = ['id' => $gift['id']];
    if ((int) $gift['count'] >= 0) {
        $restore = ['count[+]' => 1, 'used[-]' => 1];
        if ($reactivate) {
            $restore['status'] = 1;
        }
        $restored = $db->update('gift_code', $restore, $where + ['count[>=]' => 0]);
        if ($restored && $restored->rowCount() > 0) {
            return;
        }
        # A code switched to unlimited after the claim keeps its negative count.
        $where['count[<]'] = 0;
    }
    $db->update('gift_code', ['used[-]' => 1], $where);
}

function gift_code_release(array $gift, $user_id): void
{
    global $db;

    gift_code_restore_claim($gift, true);
    if ((int)($gift['once'] ?? 1) === 1) {
        $db->delete('gift_code_users', ['gift_id' => $gift['id'], 'user_id' => (int)$user_id]);
    }
}

# true = the user used this code before (gift_code_users or the old ids column)
function gift_code_used_by(array $gift, $user_id): bool
{
    global $db;

    $legacy = json_decode($gift['ids'] ?? '', true) ?: [];
    if (in_array((int)$user_id, array_map('intval', $legacy), true)) {
        return true;
    }
    return $db->has('gift_code_users', ['gift_id' => $gift['id'], 'user_id' => (int)$user_id]);
}

# discount of a purchase code (type order) on an invoice; amount = {"mode": "percent"|"fix", "amount", "max" (0 = no cap)}
function order_code_discount(array $gift, $price): float
{
    $price = num_calc($price);
    $amount = json_decode($gift['amount'] ?? '', true) ?: [];
    $value = num_calc($amount['amount'] ?? 0);

    if (($amount['mode'] ?? 'percent') === 'percent') {
        $discount = num_calc($price * $value / 100);
        $max = num_calc($amount['max'] ?? 0);
        if ($max > 0) {
            $discount = min($discount, $max);
        }
    } else {
        $discount = $value;
    }

    return num_calc(max(0, min($discount, $price)));
}

const ORDER_CODE_TARGET_PAGE_SIZE = 20;

function order_code_target_table(string $type): ?string
{
    return match ($type) {
        'product' => 'products',
        'category' => 'categories',
        default => null,
    };
}

function order_code_targets(string $type, int $offset = 0): array
{
    global $db;

    $table = order_code_target_table($type);
    $count = $db->count($table);
    $page = ORDER_CODE_TARGET_PAGE_SIZE;
    $last_offset = intdiv(max(0, $count - 1), $page) * $page;
    $offset = min(max(0, $offset), $last_offset);
    $targets = $db->select($table, ['id', 'name'], ['ORDER' => ['id' => 'ASC'], 'LIMIT' => [$offset, $page]]);

    return [$type, $targets ?: [], $count, $offset];
}

function order_code_scope_label(array $amount): string
{
    global $db;

    $scope = $amount['scope'] ?? [];
    $type = $scope['type'] ?? 'all';
    if ($type === 'all') {
        return media_text('admin.discount_all_products');
    }

    $id = (int) ($scope['id'] ?? 0);
    $table = order_code_target_table($type);
    $name = $table ? json_decode((string) $db->get($table, 'name', ['id' => $id]), true) : null;
    $label = $type === 'product' ? media_text('admin.discount_product') : media_text('admin.discount_category');

    if (!$name) {
        return media_text('admin.discount_scope_deleted', ['kind' => $label, 'id' => $id]);
    }
    return media_text('admin.discount_scope', ['kind' => $label, 'id' => $id, 'name' => escapeHtml((string) $name)]);
}

# Older purchase codes have no scope and remain valid for every product.
function order_code_matches_product(array $gift, array $product): bool
{
    global $db;
    static $parents = [];

    $amount = json_decode($gift['amount'] ?? '', true) ?: [];
    $scope = $amount['scope'] ?? [];
    $id = (int) ($scope['id'] ?? 0);
    switch ($scope['type'] ?? 'all') {
        case 'all':
            return true;
        case 'product':
            return $id > 0 && $id === (int) ($product['id'] ?? 0);
        case 'category':
            $category = (int) ($product['category_id'] ?? 0);
            $visited = [];
            while ($category > 0 && !isset($visited[$category])) {
                if ($category === $id) {
                    return true;
                }
                $visited[$category] = true;
                $parents[$category] ??= (int) $db->get('categories', 'category_id', ['id' => $category]);
                $category = $parents[$category];
            }
            return false;
        default:
            return false;
    }
}

function order_code_enabled(): bool
{
    global $section_status;

    return (bool) ($section_status['buy']['order_code'] ?? 1);
}

# purchase code on a user's invoice: ['gift' => row, 'discount' => amount, 'final' => price to pay] or the name of the error text
function order_code_check($code, $user_id, $price, array $product)
{
    global $db;

    if (!order_code_enabled()) {
        return 'order_code_disabled';
    }
    $gift = $db->get('gift_code', '*', ['code' => trim((string)$code), 'type' => 'order', 'status' => 1]);
    if (!$gift) {
        return 'order_code_wrong';
    }
    if (!order_code_matches_product($gift, $product)) {
        return 'order_code_wrong_scope';
    }
    $now = time();
    if ($gift['start_date'] > 0 && $now < $gift['start_date']) {
        return 'order_code_not_started';
    }
    if ($gift['end_date'] > 0 && $now > $gift['end_date']) {
        return 'order_code_expired';
    }
    if ((int)$gift['count'] == 0) {
        return 'order_code_finished';
    }
    if ((int)$gift['once'] === 1 && gift_code_used_by($gift, $user_id)) {
        return 'order_code_used';
    }
    $discount = order_code_discount($gift, $price);
    if ($discount <= 0) {
        return 'order_code_zero';
    }

    return ['gift' => $gift, 'discount' => $discount, 'final' => num_calc(num_calc($price) - $discount)];
}

function add_tranaction(string $type, string $id, $amount, array $data = [])
{
    global $db;
    $db->insert('transactions', [
        'user_id' => $id,
        'status' => 2,
        'type' => $type,
        'amount' => num_db($amount),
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

    if (normalize_payment_card($payment_card) !== null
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
                $daily_total += num_calc($transaction['amount']);
            }
        }
    }

    $daily_total = num_calc($daily_total);
    $amount = num_calc($amount);
    $daily_limit = num_calc($daily_limit);

    $new_total = num_calc($daily_total + $amount);
    $allowed = $new_total <= $daily_limit;
    $remaining = num_calc(max(0, $daily_limit - $daily_total));

    return [
        'allowed' => $allowed,
        'daily_total' => $daily_total,
        'limit' => $daily_limit,
        'remaining' => $remaining,
        'new_total' => $new_total
    ];
}

# state of the sms verification of a user (user_settings: sms_last, sms_code), shaped like the old last_sms column
function user_sms_state($user_id): array
{
    $s = get_user_settings((int) $user_id);

    return ['last_sms' => (int) ($s['sms_last'] ?? 0), 'c' => (string) ($s['sms_code'] ?? '0')];
}

function user_sms_set($user_id, string $code): void
{
    set_user_setting((int) $user_id, 'sms_last', (string) time());
    set_user_setting((int) $user_id, 'sms_code', $code);
}

<?php

return function (array $state): bool {
    $fid = $state['fid'];
    [$payer, $quoted_rate] = array_pad(explode(':', (string) $state['invoice_payload'], 2), 2, null);
    $rate = $quoted_rate === null ? num_db(get_option('starz_rate', 0)) : parse_amount($quoted_rate);
    $valid = $payer === (string) $fid && $rate !== null && $rate > 0;
    if ($state['pre_checkout_status']) {
        $params = ['pre_checkout_query_id' => $state['id'], 'ok' => $valid];
        if (!$valid) {
            $params['error_message'] = media_text('payment.stars_invalid_payload');
        }
        $state['bot']->bot('answerPreCheckoutQuery', $params);
        return true;
    }
    if (!$state['payment_status']) {
        return false;
    }

    $charge = $state['update']['message']['successful_payment']['telegram_payment_charge_id'] ?? '';
    if (!$valid || $charge === '') {
        return true;
    }

    $db = $state['db'];
    $total = $state['total_amount'];
    $amount = num_db(num_calc($total) * num_calc($rate));
    $credit = db_named_lock('stars:' . $charge, 5, fn () => wallet_transaction(function () use ($db, $fid, $charge, $rate, $total, $amount) {
        if ($db->has('transactions', ['tracking_code' => $charge, 'getway' => 'starz'])) {
            return null;
        }
        $user = wallet_user_for_update($fid);
        if (!$user) {
            throw new RuntimeException(media_text('diagnostics.stars_wallet_missing'));
        }
        $db->insert('transactions', [
            'status' => 1, 'user_id' => $fid, 'type' => 'payment', 'amount' => $amount,
            'data[JSON]' => ['starz_rate' => $rate, 'starz_amount' => $total, 'amount' => $amount,
                'credited' => $amount, 'old' => num_db($user['balance']), 'new' => num_db(num_calc($user['balance']) + num_calc($amount))],
            'date' => time(), 's_date' => time(), 'tracking_code' => $charge, 'getway' => 'starz',
        ]);
        $db->update('users_information', ['balance[+]' => $amount, 'amount_paid[+]' => $amount], ['user_id' => $fid]);
        return ['user' => $user, 'commission' => record_referral_commission($user, $amount, 'starz')];
    }));
    if ($credit) {
        $name = $state['first_name'];
        notify_referral_commission($credit['commission'], $name);
        $payment = ['tracking_code' => $charge, 'amount' => $amount, 'data' => json_encode(['ip' => 0])];
        sm_channel('channel_transaction', ['admin_ok_payment', 'starz', $name, $credit['user'], $payment, 0]);
        sm_user(['starz_payment_ok', $total, $amount, $credit['user']]);
    }
    return true;
};

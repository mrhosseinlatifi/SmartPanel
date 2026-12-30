<?php

define('BITPAY_REQUEST_URL', 'https://bitpay.ir/payment/gateway-send');
define('BITPAY_VERIFY_URL', 'https://bitpay.ir/payment/gateway-result-second');
define('BITPAY_PAYMENT_URL', 'https://bitpay.ir/payment/gateway-NUMBER-get');

$paymentEn = 'bitpay';
$base_url = payment_fail_url('error');

if ($type === 'get') {
    switch ($step) {
        case 2:
            $url = BITPAY_REQUEST_URL;

            $data_transaction = [
                "api"         => $result_payment['code'],
                "amount"      => $amount * 10,
                "redirect"    => payment_url($domin, $paymentEn, $code, 'back'),
                "factorId"    => $code,
                "name"        => $name,
                "description" => $media->text('desc_payment', [$fid, $name, $result_payment['name']])
            ];

            $result = sendCurlRequest($url, $data_transaction);

            if ($result['error']) {
                sm_channel('channel_errors', ['error_getway_get', $paymentEn, $result['error']]);
                redirect(payment_fail_url('error'));
            } else {
                if (is_numeric($result['response']) && $result['response'] > 0) {
                    $tracking_code = $result['response'];
                    $decode_data['ip'] = getip();
                    $decode_data['payment'] = $paymentEn;
                    $saved = $db->update('transactions', [
                        'status' => 3,
                        'data[JSON]' => $decode_data,
                        'tracking_code' => (string) $tracking_code,
                        'getway' => $paymentEn,
                    ], $invoice_where + ['status' => 2, 'date[>=]' => time() - $ttl]);
                    if (!$saved || !$saved->rowCount()) {
                        return false;
                    }

                    $url = str_replace('NUMBER', $tracking_code, BITPAY_PAYMENT_URL);
                    redirect_payment($url);
                    exit;
                } else {
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, json_encode($result['response'])]);
                    redirect(payment_fail_url('error'));
                }
            }
            break;

        case 3:
            if ($payment['getway'] === $paymentEn) {
                $url = str_replace('NUMBER', $payment['tracking_code'], BITPAY_PAYMENT_URL);
                redirect_payment($url);
                exit;
            } else {
                redirect(payment_fail_url('gateway'));
            }
            break;

        default:
            redirect($base_url);
            break;
    }
} elseif ($type === 'back') {
    $callbackId = $_REQUEST['id_get'] ?? '';
    $callbackTransaction = $_REQUEST['trans_id'] ?? '';
    if (!is_scalar($callbackId) || !is_scalar($callbackTransaction) || $payment['tracking_code'] !== (string) $callbackId) {
        redirect(payment_fail_url('tracking'));
    }

    $data_transaction = [
        "api"      => $result_payment['code'],
        "id_get"   => (string) $callbackId,
        "trans_id" => (string) $callbackTransaction,
        "json"     => 1
    ];

    $result = sendCurlRequest(BITPAY_VERIFY_URL, $data_transaction);

    if ($result['error']) {
        sm_channel('channel_errors', ['error_getway_get', $paymentEn, $result['error']]);
        redirect(payment_fail_url('error'));
    }

    $response = $result['response'];

    if (!isset($response->status) || $response->status != 1) {
        $db->update('transactions', ['status' => 0], ['id' => $code, 'type' => 'payment', 'status' => 3]);
        $bot->sm($fid, $media->text('error_payment'));
        redirect(payment_fail_url('canceled'));
    }

    if (isset($response->amount) && (float) $response->amount != ($amount * 10)) {
        sm_channel('channel_errors', ['error_getway_get', $paymentEn, 'amount mismatch: expected ' . ($amount * 10) . ' got ' . $response->amount]);
        $db->update('transactions', ['status' => 0], ['id' => $code, 'type' => 'payment', 'status' => 3]);
        redirect(payment_fail_url('amount'));
        exit;
    }

    $tracking_code = (string) $callbackTransaction;
    $card = $response->cardNum ?? 0;

    $cards = user_payment_cards($user);
    if ($cards) {
        $full_card = normalize_payment_card($card);
        $matches = $full_card !== null && in_array($full_card, $cards, true);
        if ($full_card === null && preg_match('/^([0-9]{6})[^0-9]+([0-9]{4})$/D', (string) $card, $parts)) {
            foreach ($cards as $allowed_card) {
                if (substr($allowed_card, 0, 6) === $parts[1] && substr($allowed_card, -4) === $parts[2]) {
                    $matches = true;
                    break;
                }
            }
        }
        if (!$matches) {
            $db->update('transactions', ['status' => 0], ['id' => $code, 'status' => 3]);
            $bot->sm($fid, $media->text('not_pay_payment_card'));
            redirect(payment_fail_url('card'));
            exit;
        }
    }

    if (markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
        $result_ok = true;
    } elseif (!empty($payment_credit_result['pending'])) {
        $result_ipn = true;
    } else {
        redirect(payment_fail_url('duplicate'));
    }
}


function sendCurlRequest($url, $data)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_POSTFIELDS => is_array($data) ? http_build_query($data) : $data,
    ]);
    $result = curl_exec($ch);
    $err = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'response' => is_string($result) ? json_decode($result) : null,
        'error' => $err,
        'http_code' => $http_code,
    ];
}

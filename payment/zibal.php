<?php

define('ZIBAL_REQUEST_URL', 'https://gateway.zibal.ir/v1/request');
define('ZIBAL_VERIFY_URL', 'https://gateway.zibal.ir/v1/verify');
define('ZIBAL_PAYMENT_URL', 'https://gateway.zibal.ir/start/');

$paymentEn = 'zibal';
$base_url = payment_fail_url('error');

if ($type === 'get') {

    switch ($step) {
        case 2:
            $url = ZIBAL_REQUEST_URL;
            $data_transaction = [
                "merchant" => $result_payment['code'],
                "amount" => $amount * 10,
                "callbackUrl" => payment_url($domin, $paymentEn, $code, 'back'),
                "description" => $media->text('desc_payment', [$fid, $name, $result_payment['name']]),
                "orderId" => $code
            ];

            $cards = user_payment_cards($user);
            if ($cards) {
                $data_transaction['allowedCards'] = $cards;
            }

            if ($number) {
                $data_transaction['mobile'] = $number;
            }

            $result = sendCurlRequest($url, $data_transaction);
            if ($result['error']) {
                sm_channel('channel_errors', ['curl_payment_error', $paymentEn, $result['error']]);
                redirect($base_url);
            } else {
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                if (($response['result'] ?? null) == 100 && !empty($response['trackId'])) {
                    $trackid = (string) $response['trackId'];

                    $decode_data['ip'] = $ip;;
                    $decode_data['payment'] = $paymentEn;

                    $saved = $db->update('transactions', [
                        'status' => 3,
                        'data[JSON]' => $decode_data,
                        'tracking_code' => (string) $trackid,
                        'getway' => $paymentEn,
                    ], $invoice_where + ['status' => 2, 'date[>=]' => time() - $ttl]);
                    if (!$saved || !$saved->rowCount()) {
                        return false;
                    }
                    redirect_payment(ZIBAL_PAYMENT_URL . $trackid);
                } else {
                    $msg = htmlentities($response['message'] ?? 'Invalid gateway response', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, $msg]);
                    redirect($base_url);
                }
            }
            break;

        case 3:
            if ($payment['getway'] == $paymentEn) {
                $trackid = $payment['tracking_code'];
                redirect_payment(ZIBAL_PAYMENT_URL . $trackid);
            } else {
                $base_url = payment_fail_url('gateway');
                redirect($base_url);
            }
            break;

        default:
            redirect($base_url);
            break;
    }
} elseif ($type === 'back') {

    $url = ZIBAL_VERIFY_URL;
    $data_transaction = [
        "merchant" => $result_payment['code'],
        "trackId" => $payment['tracking_code']
    ];

    $result = sendCurlRequest($url, $data_transaction);

    if ($result['error']) {
        sm_channel('channel_errors', ['curl_payment_error', $paymentEn, $result['error']]);
        redirect($base_url);
    } else {
        $response = is_array($result['response'] ?? null) ? $result['response'] : [];
        $tracking_code = (string) ($response['refNumber'] ?? '');
        $paidAmount = (float) ($response['amount'] ?? 0);
        if (($response['result'] ?? null) == 100 && $paidAmount == ($amount * 10) && $tracking_code !== '') {
            $card = $response['cardNumber'] ?? 0;
            if (markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
                $result_ok = true;
            }
        } elseif (($response['result'] ?? null) == 100) {
            sm_channel('channel_errors', ['curl_payment_error', $paymentEn, 'amount mismatch: expected ' . ($amount * 10) . ' got ' . $paidAmount]);
        }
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
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($data),
    ]);
    $result = curl_exec($ch);
    $err = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'response' => is_string($result) ? json_decode($result, true) : null,
        'error' => $err,
        'http_code' => $http_code,
    ];
}

<?php

define('ZARINPAL_REQUEST_URL', 'https://api.zarinpal.com/pg/v4/payment/request.json');
define('ZARINPAL_VERIFY_URL', 'https://api.zarinpal.com/pg/v4/payment/verify.json');
define('ZARINPAL_PAYMENT_URL', 'https://www.zarinpal.com/pg/StartPay/');

$paymentEn = 'zarinpal';
$base_url = payment_fail_url('error');

if ($type === 'get') {

    switch ($step) {
        case 2:
            $url = ZARINPAL_REQUEST_URL;

            $data_transaction = [
                "merchant_id" => $result_payment['code'],
                "currency" => "IRT",
                "amount" => $amount,
                "callback_url" => payment_url($domin, $paymentEn, $code, 'back'),
                "description" => $media->text('desc_payment', [$fid, $name, $result_payment['name']]),
            ];

            if ($selected_payment_card !== null) {
                $data_transaction['metadata']['card_pan'] = [$selected_payment_card];
            }

            if ($number) {
                $data_transaction['metadata']['mobile'] = $number;
            }

            $result = sendCurlRequest($url, $data_transaction);

            if ($result['error']) {
                sm_channel('channel_errors',['curl_payment_error', $paymentEn, $result['error']]);

                redirect($base_url);
            } else {
                
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseData = is_array($response['data'] ?? null) ? $response['data'] : [];
                if (($responseData['code'] ?? null) == 100 && !empty($responseData['authority'])) {
                    $trackid = (string) $responseData['authority'];
                    $decode_data['ip'] = $ip; ; 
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

                    redirect_payment(ZARINPAL_PAYMENT_URL . $trackid);
                } else {
                    $msg = $response['errors']['message'] ?? 'Invalid gateway response';
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, $msg]);

                    redirect($base_url);
                }
            }
            break;

        case 3:
            if ($payment['getway'] == $paymentEn) {
                $trackid = $payment['tracking_code'];
                redirect_payment(ZARINPAL_PAYMENT_URL . $trackid);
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
    $url = ZARINPAL_VERIFY_URL;
    $authority = $_GET['Authority'] ?? '';
    $status = $_GET['Status'] ?? '';
    if (is_string($authority) && $payment['tracking_code'] === $authority) {
        if ($status === 'OK') {

            $data_transaction = [
                "merchant_id" => $result_payment['code'],
                "amount" => $amount,
                "authority" => $payment['tracking_code']
            ];

            $result = sendCurlRequest($url, $data_transaction);

            if ($result['error']) {
                sm_channel('channel_errors',['curl_payment_error', $paymentEn, $result['error']]);

                redirect($base_url);
            } else {
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseData = is_array($response['data'] ?? null) ? $response['data'] : [];
                if (($responseData['code'] ?? null) == 100 && !empty($responseData['ref_id'])) {
                    $tracking_code = (string) $responseData['ref_id'];
                    $card = $responseData['card_pan'] ?? 0;
                    if (markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
                        $result_ok = true;
                    }
                }
            }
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

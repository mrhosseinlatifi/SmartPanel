<?php

define('CRYPTOMUS_PAYMENT_URL', 'https://api.cryptomus.com/v1/payment');
define('CRYPTOMUS_INFO_URL', 'https://api.cryptomus.com/v1/payment/info');

$paymentEn = 'cryptomus';
$base_url = payment_fail_url('error');

if ($type === 'get') {

    switch ($step) {
        case 2:
            $payment_key = $result_payment['code'];
            $ex = explode('|', $payment_key, 2);
            $cryptomus_key  = $ex[0] ?? '';
            $cryptomus_ipn  = $ex[1] ?? '';

            $amount = toman_to_usd($amount);
            if ($amount === null) {
                sm_channel('channel_errors', ['error_getway_get', $paymentEn, 'Invalid payment amount']);
                redirect($base_url);
            }
            $decode_data['price_amount'] = $amount;

            $life = 12 * 60 * 60;

            $data_transaction = [
                'amount' => $amount,
                'currency' => 'USD',
                'order_id' => $code,
                'url_return' => payment_url($domin, $paymentEn, $code, 'back'),
                'url_success' => payment_url($domin, $paymentEn, $code, 'back', ['status' => 'OK']),
                'url_callback' => payment_url($domin, $paymentEn, $code, 'back'),
                'lifetime' => $life,
                'accuracy_payment_percent ' => 5,
                'success_invoice_url  ' => payment_url($domin, $paymentEn, $code, 'back', ['status' => 'OK']),
                'fail_invoice_url  ' => payment_url($domin, $paymentEn, $code, 'back', ['status' => 'NOK']),
                'redirect_to_invoice  ' => payment_url($domin, $paymentEn, $code, 'back'),
                'is_payment_multiple' => false,
                'is_refresh' => true
            ];

            $jsonData = json_encode($data_transaction);
            $sign = md5(base64_encode($jsonData) . $cryptomus_ipn);


            $result = sendCurlRequest(CRYPTOMUS_PAYMENT_URL, $data_transaction,$cryptomus_key,$sign);

            if ($result['error']) {
                sm_channel('channel_errors', ['curl_payment_error', $paymentEn, $result['error']]);

                redirect($base_url);
            } else {

                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseResult = is_array($response['result'] ?? null) ? $response['result'] : [];
                if (($response['state'] ?? null) == 0 && !empty($responseResult['url']) && !empty($responseResult['uuid'])) {
                    $trackid = (string) $responseResult['uuid'];
                    $decode_data['ip'] = $ip;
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

                    redirect_payment($responseResult['url']);
                } else {
                    $msg = $response['errors']['message'] ?? 'Invalid gateway response';
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, $msg]);

                    redirect($base_url);
                }
            }
            break;

        case 3:
            if ($payment['getway'] == $paymentEn) {
                $ex = explode('|', $result_payment['code'], 2);
                $params = ['uuid' => $payment['tracking_code'], 'order_id' => (string) $payment['id']];
                $sign = md5(base64_encode(json_encode($params)) . ($ex[1] ?? ''));

                $result = sendCurlRequest(CRYPTOMUS_INFO_URL, $params, $ex[0] ?? '', $sign);
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseResult = is_array($response['result'] ?? null) ? $response['result'] : [];
                if (($response['state'] ?? null) == 0 && !empty($responseResult['url'])) {
                    redirect_payment($responseResult['url']);
                } else {
                    redirect($base_url);
                }
            } else {
                redirect(payment_fail_url('gateway'));
            }
            break;

        default:
            redirect($base_url);
            break;
    }
} elseif ($type === 'back') {
    $payment_key = $result_payment['code'];
    $ex = explode('|', $payment_key, 2);
    $cryptomus_key  = $ex[0] ?? '';
    $cryptomus_ipn  = $ex[1] ?? '';

    if (!empty(file_get_contents('php://input'))) {
        $result_ipn = true;
        switch ($step) {
            case 1:
                break;
            case 3:
                $update_in = file_get_contents('php://input');
                $update_in_de = json_decode($update_in, true);
                $sign = is_array($update_in_de) && is_string($update_in_de['sign'] ?? null)
                    ? $update_in_de['sign']
                    : '';
                if (!is_array($update_in_de) || $sign === '') {
                    break;
                }
                unset($update_in_de['sign']);
                $hash = md5(base64_encode(json_encode($update_in_de, JSON_UNESCAPED_UNICODE)) . $cryptomus_ipn);

                if (hash_equals($hash, $sign)) {

                    $tracking_code = $update_in_de['uuid'];
                    $order_id = $update_in_de['order_id'];
                    $status_get = $update_in_de['status'];

                    if ((string) $order_id !== (string) $code) {
                        break;
                    }

                    $paid_amount = $update_in_de['amount'] ?? null;
                    $expected_amount = $decode_data['price_amount'] ?? null;
                    if ($paid_amount !== null && $expected_amount !== null && abs((float) $paid_amount - (float) $expected_amount) > 0.000001) {
                        break;
                    }

                    switch ($status_get) {
                        case 'paid':
                        case 'paid_over':
                            $card = 0;
                            if ($tracking_code !== '' && markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
                                $result_ok = true;
                            }
                            break;
                        case 'wrong_amount':
                            break;
                        default:
                            $check_array = ['process', 'confirm_check', 'check', 'wrong_amount_waiting', 'locked'];
                            if (in_array($status_get, $check_array)) {
                                $result_ipn = true;
                            }
                            break;
                    }
                }
                break;
        }
    } else {
        switch ($step) {
            case 1:
                break;
            case 3:
                $params = array(
                    'uuid' => $payment['tracking_code'],
                    'order_id' => (string) $payment['id'],
                );
                
                $jsonData = json_encode($params);
                $sign = md5(base64_encode($jsonData) . $cryptomus_ipn);
                
                $result = sendCurlRequest(CRYPTOMUS_INFO_URL, $params,$cryptomus_key,$sign);
                
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseResult = is_array($response['result'] ?? null) ? $response['result'] : [];
                if (($response['state'] ?? null) == 0) {
                    if (($responseResult['uuid'] ?? null) == $payment['tracking_code']) {
                        
                        $status_get = $responseResult['status'] ?? '';
                        $tracking_code = (string) ($responseResult['uuid'] ?? '');
                        $paid_amount = $responseResult['amount'] ?? null;
                        $expected_amount = $decode_data['price_amount'] ?? null;

                        if ($paid_amount !== null && $expected_amount !== null && abs((float) $paid_amount - (float) $expected_amount) > 0.000001) {
                            break;
                        }

                        switch ($status_get) {
                            case 'paid':
                            case 'paid_over':
                                $card = 0;
                                if (markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
                                    $result_ok = true;
                                }
                                break;
                            case 'wrong_amount':
                                break;
                            default:
                                $check_array = ['process', 'confirm_check', 'check', 'wrong_amount_waiting', 'locked'];
                                if (in_array($status_get, $check_array)) {
                                    $result_ipn = true;
                                }
                                break;
                        }
                    }
                }
                break;
        }
    }
}

function sendCurlRequest($url, $data, $key, $sign)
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
            'merchant: ' . $key,
            'sign: ' . $sign,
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

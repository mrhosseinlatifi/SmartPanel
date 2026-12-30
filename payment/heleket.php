<?php
define('HELEKET_CREATE_URL', 'https://api.heleket.hk/v1/payment');
define('HELEKET_INFO_URL', 'https://api.heleket.hk/v1/payment/info');
define('HELEKET_PAYMENT_URL', 'https://pay.heleket.hk/pay/');


$paymentEn = 'heleket';
$base_url = payment_fail_url('error');

if ($type === 'get') {
    switch ($step) {
        case 2:
            $payment_key = $result_payment['code'];
            $ex = explode('|', $payment_key, 2);
            $key = $ex[0] ?? '';
            $ipn = $ex[1] ?? '';

            define('HELEKET_IPN', $ipn);
            define('HELEKET_API_KEY', $key);

            $amount_usd = toman_to_usd($amount);
            if ($amount_usd === null) {
                sm_channel('channel_errors', ['error_getway_get', $paymentEn, 'Invalid payment amount']);
                redirect($base_url);
            }


            $data_transaction = [
                'amount' => $amount_usd,
                'currency' => 'USD',
                'order_id' => $code,
                'url_callback' => payment_url($domin, $paymentEn, $code, 'back', ['status' => 'ipn']),
                'url_return' => payment_url($domin, $paymentEn, $code, 'back', ['status' => 'check']),
            ];

            $result = sendCurlRequest(HELEKET_CREATE_URL, $data_transaction);

            if ($result['error']) {
                sm_channel('channel_errors', ['curl_payment_error', $paymentEn, $result['error']]);
                redirect($base_url);
            } else {
                $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                $responseResult = is_array($response['result'] ?? null) ? $response['result'] : [];
                if (($response['state'] ?? null) == '0' && !empty($responseResult['uuid'])) {
                    $trackid = (string) $responseResult['uuid'];
                    $payment_url = HELEKET_PAYMENT_URL . $trackid;

                    $decode_data['ip'] = $ip;
                    $decode_data['payment'] = $paymentEn;
                    $decode_data['price_amount'] = $amount_usd;

                    $saved = $db->update('transactions', [
                        'status' => 3,
                        'data[JSON]' => $decode_data,
                        'tracking_code' => (string) $trackid,
                        'getway' => $paymentEn,
                    ], $invoice_where + ['status' => 2, 'date[>=]' => time() - $ttl]);
                    if (!$saved || !$saved->rowCount()) {
                        return false;
                    }

                    redirect_payment($payment_url);
                } else {
                    $msg = $response['message'] ?? $response['error'] ?? 'Unknown error';
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, $msg]);
                    redirect($base_url);
                }
            }
            break;

        case 3:
            if ($payment['getway'] == $paymentEn) {
                $trackid = $payment['tracking_code'];
                $payment_url = HELEKET_PAYMENT_URL . $trackid;
                redirect_payment($payment_url);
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
    $payment_key = $result_payment['code'];
    $ex = explode('|', $payment_key, 2);
    $key = $ex[0] ?? '';
    $ipn = $ex[1] ?? '';

    define('HELEKET_IPN', $ipn);
    define('HELEKET_API_KEY', $key);

    if (isset($_GET['status'])) {
        $status = $_GET['status'];

        switch ($status) {
            case 'ipn':
                $result_ipn = true;

                $request_json = file_get_contents('php://input');
                $request_data = json_decode($request_json, true);

                if (!empty($request_json) && !empty($request_data)) {
                    $received_signature = $request_data['sign'] ?? '';

                    $data_for_hash = $request_data;
                    unset($data_for_hash['sign']);

                    $sorted_json = json_encode($data_for_hash, JSON_UNESCAPED_UNICODE);
                    $calculated_signature = md5(base64_encode($sorted_json) . HELEKET_IPN);

                    if (hash_equals($calculated_signature, $received_signature) && $step == '3') {
                        $payment_status = $request_data['status'] ?? '';
                        $tracking_code = $request_data['uuid'] ?? '';
                        $paid_amount = $request_data['amount'] ?? null;
                        $expected_amount = $decode_data['price_amount'] ?? null;

                        if ($payment_status === 'paid'
                            && (string) ($request_data['order_id'] ?? '') === (string) $code
                            && ($paid_amount === null || $expected_amount === null || abs((float) $paid_amount - (float) $expected_amount) <= 0.000001)
                            && $tracking_code !== ''
                            && markPaymentAsSuccessful($code, $tracking_code, $paymentEn)
                        ) {
                                $result_ok = true;
                        } else {
                            $result_ipn = true;
                        }
                    } else {
                        $result_ipn = true;
                    }
                }
                break;

            case 'check':
                if ($step == '3') {
                    $payment_id = $payment['tracking_code'];

                    if (!empty($payment_id)) {
                        $data_transaction = [
                            'uuid' => $payment_id
                        ];
                        $result = sendCurlRequest(HELEKET_INFO_URL, $data_transaction);
                        $response = is_array($result['response'] ?? null) ? $result['response'] : [];
                        $responseResult = is_array($response['result'] ?? null) ? $response['result'] : [];
                        if (isset($response['state']) && !empty($responseResult)) {
                            $payment_status = $responseResult['status'] ?? '';
                            $tracking_code = $responseResult['uuid'] ?? '';
                            $paid_amount = $responseResult['amount'] ?? null;
                            $expected_amount = $decode_data['price_amount'] ?? null;

                            if ($payment_status === 'paid'
                                && $tracking_code === (string) $payment['tracking_code']
                                && ($paid_amount === null || $expected_amount === null || abs((float) $paid_amount - (float) $expected_amount) <= 0.000001)
                                && markPaymentAsSuccessful($code, $tracking_code, $paymentEn)
                            ) {
                                    $result_ok = true;
                            } else {
                                $check_array = ['process', 'confirm_check', 'check', 'wrong_amount_waiting', 'locked'];
                                if (in_array($payment_status, $check_array)) {
                                    $result_ipn = true;
                                }
                            }
                        } else {
                        }
                    }
                } else {
                    if ($step == '1') {
                        header('Location: https://' . $domin . '/payment/show.php?OK&code=' . $payment['tracking_code'] . '&idbot=' . $idbot);
                        exit;
                    }
                }
                break;
        }
    }
}

function sendCurlRequest($url, $data = [], $method = 'POST')
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE);
    $headers = [
        'Accept: application/json',
        'merchant: ' . HELEKET_API_KEY,
        'sign: ' . md5(base64_encode($body) . HELEKET_IPN),
    ];

    $ch = curl_init();
    if ($method === 'GET') {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        if (!empty($data) && is_array($data)) {
            $url .= '?' . http_build_query($data);
        }
    } else {
        curl_setopt($ch, CURLOPT_POST, true);
        if (!empty($data)) {
            $headers[] = 'Content-Type: application/json;charset=UTF-8';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
    }

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $result = curl_exec($ch);
    $err = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code >= 400) {
        $err = $err ?: 'HTTP Error: ' . $http_code;
    }

    return [
        'response' => is_string($result) ? json_decode($result, true) : null,
        'error' => $err,
        'http_code' => $http_code,
    ];
}

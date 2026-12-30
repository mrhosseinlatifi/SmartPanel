<?php

define('AQAYEPARDAKHT_CREATE_URL', 'https://panel.aqayepardakht.ir/api/v2/create');
define('AQAYEPARDAKHT_VERIFY_URL', 'https://panel.aqayepardakht.ir/api/v2/verify');
define('AQAYEPARDAKHT_PAYMENT_URL', 'https://panel.aqayepardakht.ir/startpay/');

$paymentEn = 'aqayepardakht';
$base_url = payment_fail_url('error');

if ($type === 'get') {

    switch ($step) {
        case 2:
            $url = AQAYEPARDAKHT_CREATE_URL;

            $data_transaction = [
                "pin" => $result_payment['code'],
                "invoice_id" => $code,
                "amount" => $amount,
                "callback" => payment_url($domin, $paymentEn, $code, 'back'),
                "description" => $media->text('desc_payment', [$fid, $name, $result_payment['name']]),
            ];

            if ($selected_payment_card !== null) {
                $data_transaction['card_number'] = $selected_payment_card;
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
                if (($response['status'] ?? null) === 'success' && !empty($response['transid'])) {
                    $trackid = (string) $response['transid'];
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
                    redirect_payment(AQAYEPARDAKHT_PAYMENT_URL . $trackid);
                } else {
                    $msg = $response['code'] ?? 'Invalid gateway response';
                    sm_channel('channel_errors', ['error_getway_get', $paymentEn, $msg]);
                    redirect($base_url);
                }
            }
            break;

        case 3:
            if ($payment['getway'] == $paymentEn) {
                $trackid = $payment['tracking_code'];
                redirect_payment(AQAYEPARDAKHT_PAYMENT_URL . $trackid);
            } else {
                redirect(payment_fail_url('gateway'));
            }
            break;

        default:
            redirect($base_url);
            break;
    }
} elseif ($type === 'back') {

    $url = AQAYEPARDAKHT_VERIFY_URL;

    $data_transaction = [
        "pin" => $result_payment['code'],
        "transid" => $payment['tracking_code'],
        "amount" => $amount,
    ];

    $result = sendCurlRequest($url, $data_transaction);

    if ($result['error']) {
        sm_channel('channel_errors', ['curl_payment_error', $paymentEn, $result['error']]);
        redirect($base_url);
    } else {
        $response = is_array($result['response'] ?? null) ? $result['response'] : [];
        if (($response['status'] ?? null) === 'success') {
            $tracking_code = (string) $payment['tracking_code'];
            $card = is_string($_POST['cardnumber'] ?? null) ? substr(preg_replace('/\D/', '', $_POST['cardnumber']), 0, 19) : '';

            if (markPaymentAsSuccessful($code, $tracking_code, $paymentEn)) {
                $result_ok = true;
            }
        }
    }
}

function sendCurlRequest($url, $data)
{
    $data = json_encode($data);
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
            'Content-Length: ' . strlen($data),
        ],
        CURLOPT_POSTFIELDS => $data,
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

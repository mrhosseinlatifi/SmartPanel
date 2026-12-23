<?php

require_once dirname(__DIR__) . '/media/messages.php';

function sendsms($username, $password, $pattern_code, $from, $tonumber, $value = 'code')
{
    $code = random_int(11111, 99999);
    $recipient = (string) $tonumber;
    if (preg_match('/^98[0-9]{10}$/D', $recipient)) {
        $recipient = '+' . $recipient;
    }

    [$status, $response, $error] = sms_edge_request('https://edge.ippanel.com/v1/api/send', $username, [
        'sending_type' => 'pattern',
        'code' => $pattern_code,
        'from_number' => $from,
        'recipients' => [$recipient],
        'params' => [$value => $code],
    ]);
    if ($error !== '') {
        error_log(media_text('diagnostics.sms_failed', ['error' => $error]));
        return ['result' => 'false', 'error' => $error];
    }
    if ($status >= 200 && $status < 300 && ($response['meta']['status'] ?? false) === true) {
        return ['result' => 'OK', 'code' => $code];
    }
    return ['result' => 'false', 'error' => $response ?: "HTTP $status"];
}

function sms_credit($username, $password)
{
    [$status, $response, $error] = sms_edge_request('https://edge.ippanel.com/v1/api/payment/credit/mine', $username);
    $credit = $response['data']['credit'] ?? null;
    if ($status >= 200 && $status < 300 && ($response['meta']['status'] ?? false) === true && is_numeric($credit)) {
        return ['result' => 'OK', 'credit' => (float) $credit];
    }
    if ($error !== '') {
        error_log(media_text('diagnostics.sms_credit_failed', ['error' => $error]));
        return ['result' => 'false', 'error' => $error];
    }
    if (!in_array($status, [401, 403], true) || empty($password)) {
        return ['result' => 'false', 'error' => $response['meta']['message'] ?? "HTTP $status"];
    }

    // Accounts still configured with a username and password can use the legacy credit API.
    $curl = curl_init("https://ippanel.com/services.jspd");
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(['uname' => $username, 'pass' => $password, 'op' => 'credit']));
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);
    if ($err) {
        error_log(media_text('diagnostics.sms_credit_failed', ['error' => $err]));
        return ['result' => 'false', 'error' => $err];
    }
    $res = json_decode($response, true);
    if (is_array($res) && isset($res[0], $res[1]) && $res[0] == 0 && is_numeric($res[1])) {
        return ['result' => 'OK', 'credit' => (float)$res[1]];
    }
    return ['result' => 'false', 'error' => is_array($res) ? ($res[1] ?? $response) : $response];
}

function sms_edge_request(string $url, string $apiKey, ?array $payload = null): array
{
    $options = [
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: ' . $apiKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ];
    if ($payload !== null) {
        $json = json_encode($payload);
        if ($json === false) {
            return [0, null, json_last_error_msg()];
        }
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $json;
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    return [$status, $response === false ? null : (json_decode($response, true) ?? $response), $error];
}

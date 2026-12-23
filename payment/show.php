<?php
// Result page the payer lands on after the gateway: ?OK&code=<tracking code>&idbot=<bot> or ?NOK&idbot=<bot>&reason=<code>
define('BASE_DIR', dirname(__DIR__));
require_once __DIR__ . '/view.php';

$idbot = $_GET['idbot'] ?? '';
$idbot = is_string($idbot) && preg_match('/^[a-zA-Z0-9_]{1,64}$/', $idbot) ? $idbot : '';

# amount from the database (DECIMAL text) without trailing zeros: 50000.0000000000 -> 50,000
function payment_money($value): string
{
    $text = rtrim(rtrim(number_format((float) $value, 10, '.', ','), '0'), '.');
    return $text === '' ? '0' : $text;
}

# the paid invoice of a tracking code, null when the database cannot be read, false when there is none
function payment_lookup(string $trackingCode)
{
    global $db;

    try {
        require_once BASE_DIR . '/config.php';
        require_once ROOTPATH . '/include/db.php';
        require_once ROOTPATH . '/include/jdf.php';

        $row = $db->get('transactions', ['amount', 'data', 'date', 'getway'], [
            'tracking_code' => $trackingCode,
            'type' => 'payment',
            'status' => 1,
            'ORDER' => ['id' => 'DESC'],
        ]);
        if (!$row) {
            return false;
        }

        $data = json_decode($row['data'] ?? '', true);
        $data = is_array($data) ? $data : [];
        $credited = $data['credited'] ?? $row['amount'];
        $gateway = $db->get('payment_gateways', 'name', ['file' => $row['getway']]);

        if (!defined('DIFF_TIME')) {
            define('DIFF_TIME', (int) $db->get('setting_options', 'option_value', ['option_key' => 'DIFF_TIME']));
        }

        $rows = ['مبلغ شارژ شده' => payment_money($credited) . ' تومان'];
        if ($gateway) {
            $rows['درگاه'] = $gateway;
        }
        if ((int) $row['date'] > 0) {
            $rows['تاریخ فاکتور'] = jdate('Y/m/d - H:i', (int) $row['date']);
        }
        return $rows;
    } catch (Throwable $e) {
        return null;
    }
}

if (isset($_GET['OK'])) {
    $code = $_GET['code'] ?? '';
    $code = is_string($code) && preg_match('/^[A-Za-z0-9._-]{1,64}$/', $code) ? $code : '';

    if ($code === '') {
        payment_view('failed', ['reason' => 'invalid', 'idbot' => $idbot, 'http' => 400]);
    } else {
        $rows = payment_lookup($code);
        if ($rows === false) {
            payment_view('info', ['reason' => 'notfound', 'idbot' => $idbot, 'http' => 404]);
        } else {
            payment_view('success', ['idbot' => $idbot, 'rows' => ['کد پیگیری' => $code] + ($rows ?: [])]);
        }
    }
} elseif (isset($_GET['NOK'])) {
    $reason = $_GET['reason'] ?? 'canceled';
    $reasons = payment_reasons();
    $reason = is_string($reason) && isset($reasons[$reason]) ? $reason : 'canceled';

    payment_view('failed', ['reason' => $reason, 'idbot' => $idbot]);
} else {
    payment_view('failed', ['reason' => 'invalid', 'idbot' => $idbot, 'http' => 400]);
}

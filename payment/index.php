<?php
define('BASE_DIR', dirname(__DIR__));

require_once BASE_DIR . '/config.php';
require_once ROOTPATH . "/bot_file/function/function_tel.php";
require_once ROOTPATH . '/include/db.php';
require_once ROOTPATH . '/media/index.php';
require_once ROOTPATH . "/include/hkbot.php";
require_once ROOTPATH . "/include/domin.php";
require_once __DIR__ . '/view.php';

$bot = new hkbot(Token);
$getBotInfo = $bot->me();
$numberId = $getBotInfo['result']['id'];
$idbot = $getBotInfo['result']['username'];

$gatewayFile = $_GET['file'] ?? '';
$code = $_GET['code'] ?? '';
$action = $_GET['action'] ?? '';
$allowedPaymentFiles = [
  'aqayepardakht',
  'bitpay',
  'cryptomus',
  'heleket',
  'nowpayments',
  'zarinpal',
  'zibal',
];
if (!in_array($gatewayFile, $allowedPaymentFiles, true)) {
  payment_fail_page('invalid', 404);
}
if (!is_string($code) || !ctype_digit($code) || !in_array($action, ['get', 'back'], true)) {
  payment_fail_page('invalid', 400);
}
if (!payment_link_valid($gatewayFile, $code, $action, $_GET['sig'] ?? '')) {
  payment_fail_page('invalid', 403);
}

$invoice_where = ['id' => $code, 'type' => 'payment'];
$ttl = payment_expiry_seconds();
$payment = $db->get('transactions', '*', $invoice_where);
if (
  $payment && in_array((int) $payment['status'], [2, 3], true)
  && (int) $payment['date'] < time() - $ttl
) {
  expire_unpaid_payments((int) $code);
  $payment = $db->get('transactions', '*', $invoice_where);
}
$status = (int) ($payment['status'] ?? 0);
if ($status === 4 && ($action === 'get' || $payment['getway'] !== $gatewayFile)) {
  payment_fail_page('expired', 410);
}

$result_payment = $db->get('payment_gateways', '*', ['file' => $gatewayFile]);
if (!$result_payment) {
  payment_fail_page('invalid', 404);
}

$section_status = json_decode(get_option('section_status'), true);
if (empty($section_status['main']['payment']) || !$result_payment['status']) {
  payment_fail_page('off');
}
$ip = getip() ?? 0;
if ($result_payment['ip'] && strtolower(ip_info($ip)) !== 'iran') {
  payment_fail_page('iran_ip');
}

if ($action === 'back' && $status === 1) {
  header('Location: https://' . $domin . '/payment/show.php?OK&code=' . $payment['tracking_code'] . '&idbot=' . $idbot);
  exit;
}
if (($action === 'get' && !in_array($status, [2, 3], true))
  || ($action === 'back' && !in_array($status, [3, 4], true))
) {
  payment_fail_page('time');
}
if ($action === 'back' && $payment['getway'] !== $gatewayFile) {
  payment_fail_page('gateway');
}

$settings = [];
get_settings($settings);
$media = new media;
$fid = $payment['user_id'];
$user = $db->get('users_information', '*', ['user_id' => $fid]);
if (!$user || $user['block']) {
  payment_fail_page('time');
}

$original_amount = $payment['amount'];
$number = user_phone_verified($user) ? $user['number'] : '';
$name = $bot->getChatMember($fid)['user']['first_name'];
$decode_data = json_decode($payment['data'] ?? '', true);
$decode_data = is_array($decode_data) ? $decode_data : [];
$gateway_data = json_decode($result_payment['data'] ?? '', true);
$percent_fee = (float) ($gateway_data['percent_fee'] ?? 0);
$max_fee = (float) ($gateway_data['max_fee'] ?? 0);
$type = $action;

if ($action === 'get') {
  $step = $status;
  $amount = $decode_data['charged_amount'] ?? null;
  if ($step === 2) {
    $amount = calculateGatewayAmount($original_amount, $result_payment['type'], $percent_fee, $max_fee);
    $decode_data['charged_amount'] = $amount;

    if (in_array($gatewayFile, ['aqayepardakht', 'zarinpal', 'zibal', 'bitpay'], true)) {
      if (user_needs_phone_verification($user, !empty($section_status['payment']['number']))) {
        payment_fail_page('phone');
      }
      if (
        !check_daily_payment_limit($fid, $original_amount, $user['payment_card'])['allowed']
        || (!empty($section_status['payment']['verify_card']) && normalize_payment_card($user['payment_card']) === null && $original_amount >= $settings['min_kyc'])
      ) {
        payment_fail_page('card_required');
      }
    }
    if (in_array($gatewayFile, ['aqayepardakht', 'zarinpal'], true)) {
      $selected_payment_card = select_gateway_payment_card(user_payment_cards($user), $gatewayFile, (int) $code);
    }
  }

  if ((include __DIR__ . '/' . $gatewayFile . '.php') === false) {
    expire_unpaid_payments((int) $code);
    if ($db->has('transactions', $invoice_where + ['status' => 4])) {
      payment_fail_page('expired', 410);
    }
    payment_fail_page('time');
  }
  return;
}

$step = 3;
$tracking_code = null;
$card = null;
if (isset($decode_data['charged_amount']) && is_numeric($decode_data['charged_amount'])) {
  $amount = $decode_data['charged_amount'];
  if (isIranianGatewayType($result_payment['type'])) {
    $amount = normalizeIrtAmount($amount);
    $decode_data['charged_amount'] = $amount;
  }
} else {
  $amount = calculateGatewayAmount($original_amount, $result_payment['type'], $percent_fee, $max_fee);
  $decode_data['charged_amount'] = $amount;
  $db->update('transactions', ['data[JSON]' => $decode_data], $invoice_where + ['status' => [3, 4]]);
}

$result_ok = false;
$result_ipn = false;
$payment_credit_result = null;
include __DIR__ . '/' . $gatewayFile . '.php';
if ($result_ok) {
  if (empty($payment_credit_result['duplicate'])) {
    $user = $payment_credit_result['user'];
    notify_referral_commission($payment_credit_result['commission'], $name);
    $original_amount = $payment_credit_result['amount'];

    sm_user(['ok_payment', $tracking_code, $original_amount, $user['balance'], $result_payment['name'], $settings['channel_main']], null, $fid);
    $payment['tracking_code'] = $tracking_code;
    $payment['amount'] = num_db($original_amount);
    sm_channel('channel_transaction', ['admin_ok_payment', $result_payment['file'], $name, $user, $payment, $card]);
  }
  header('Location: https://' . $domin . '/payment/show.php?OK&code=' . rawurlencode((string) $tracking_code) . '&idbot=' . rawurlencode((string) $idbot));
  exit;
}

if ($status === 4 || $db->has('transactions', $invoice_where + ['status' => 4])) {
  payment_fail_page('expired', 410);
}
if ($result_ipn || !empty($payment_credit_result['pending'])) {
  payment_view('pending', ['reason' => 'pending', 'idbot' => $idbot]);
} else {
  $db->update('transactions', ['status' => 0], $invoice_where + ['status' => 3]);
  $bot->sm($fid, $media->text('cancel_payment', $result_payment['file']));
  redirect(payment_fail_url('canceled'));
}

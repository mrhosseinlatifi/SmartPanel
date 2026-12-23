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

@$section_status = json_decode(get_option('section_status'), 1);
@$media = new media;
if (isset($_GET['file']) && is_string($_GET['file']) && preg_match('/^[a-zA-Z0-9_-]+$/', $_GET['file'])) {
  $gatewayFile = $_GET['file'];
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
  $result_payment = $db->get('payment_gateways', '*', ['file' => $gatewayFile]);
  if ($result_payment) {
    $settings = [];
    get_settings($settings);
    $ttl = (int) get_option('payment_link_ttl', 3600);
    $ip = getip() ?? 0;
    if ($result_payment['ip']) {
      $country = strtolower(ip_info($ip));
    } else {
      $country = 'iran';
    }

    if ($section_status['main']['payment'] && $result_payment['status']) {
      if ($country == 'iran') {
        if (isset($_GET['code']) && ctype_digit((string) $_GET['code'])) {
          if (isset($_GET['action']) && $_GET['action']) {
            if (!payment_link_valid($gatewayFile, $_GET['code'], (string) $_GET['action'], $_GET['sig'] ?? '')) {
              payment_fail_page('invalid', 403);
            }
            switch ($_GET['action']) {
              case 'get':
                $code = $_GET['code'];
                $payment = $db->get('transactions', '*', ['id' => $code, 'type' => 'payment', 'status' => [2, 3]]);
                if (!$payment) {
                  payment_fail_page('time');
                  exit;
                }
                $fid = $payment['user_id'];
                $user = $db->get('users_information', '*', ['user_id' => $fid]);
                if (!$user) {
                  payment_fail_page('time');
                }
                $original_amount = $payment['amount'];
                $number = user_phone_verified($user) ? $user['number'] : '';
                $step = $payment['status'];
                $date = $payment['date'];
                $name = $bot->getChatMember($fid)['user']['first_name'];
                $decode_data = json_decode($payment['data'] ?? '', true);
                $decode_data = is_array($decode_data) ? $decode_data : [];

                $gateway_data = json_decode($result_payment['data'] ?? '', true);
                $gateway_data = is_array($gateway_data) ? $gateway_data : [];
                $percent_fee = isset($gateway_data['percent_fee']) ? floatval($gateway_data['percent_fee']) : 0;
                $max_fee = isset($gateway_data['max_fee']) ? floatval($gateway_data['max_fee']) : 0;
                $amount = $decode_data['charged_amount'] ?? null;
                if ((int) $step === 2) {
                  $amount = calculateGatewayAmount($original_amount, $result_payment['type'], $percent_fee, $max_fee);
                  $decode_data['charged_amount'] = $amount;
                }

                if ($date + $ttl >= time()) {

                  if (!$user['block']) {
                    if ((int) $step === 2 && in_array($gatewayFile, ['aqayepardakht', 'zarinpal', 'zibal', 'bitpay'], true)) {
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
                    if ((int) $step === 2 && in_array($gatewayFile, ['aqayepardakht', 'zarinpal'], true)) {
                      $selected_payment_card = select_gateway_payment_card(user_payment_cards($user), $gatewayFile, (int) $code);
                    }
                    $type = 'get';
                    include ROOTPATH . '/payment/' . $result_payment['file'] . '.php';
                  } else {
                    payment_fail_page('time');
                  }
                } else {
                  $db->update('transactions', ['status' => 0], ['id' => $code, 'type' => 'payment', 'status' => [2, 3]]);
                  payment_fail_page('time');
                }

                break;
              case 'back':
                $code = $_GET['code'];
                $tracking_code = null;
                $card = null;
                $payment = $db->get('transactions', '*', ['id' => $code, 'type' => 'payment', 'status' => [1, 3]]);
                if (!$payment) {
                  payment_fail_page('time');
                  exit;
                }
                if ($payment['status'] == 1) {
                  header('Location: https://' . $domin . '/payment/show.php?OK&code=' . $payment['tracking_code'] . '&idbot=' . $idbot);
                  exit;
                }
                $fid = $payment['user_id'];
                $user = $db->get('users_information', '*', ['user_id' => $fid]);
                $original_amount = $payment['amount'];
                if (!$user) {
                  payment_fail_page('time');
                }
                $number = user_phone_verified($user) ? $user['number'] : '';
                $step = $payment['status'];
                $date = $payment['date'];
                $name = $bot->getChatMember($fid)['user']['first_name'];
                $decode_data = json_decode($payment['data'] ?? '', true);
                $decode_data = is_array($decode_data) ? $decode_data : [];

                $gateway_data = json_decode($result_payment['data'] ?? '', true);
                $gateway_data = is_array($gateway_data) ? $gateway_data : [];
                $percent_fee = isset($gateway_data['percent_fee']) ? floatval($gateway_data['percent_fee']) : 0;
                $max_fee = isset($gateway_data['max_fee']) ? floatval($gateway_data['max_fee']) : 0;
                if (isset($decode_data['charged_amount']) && is_numeric($decode_data['charged_amount'])) {
                  $amount = $decode_data['charged_amount'];
                  if (isIranianGatewayType($result_payment['type'])) {
                    $amount = normalizeIrtAmount($amount);
                    $decode_data['charged_amount'] = $amount;
                  }
                } else {
                  $amount = calculateGatewayAmount($original_amount, $result_payment['type'], $percent_fee, $max_fee);
                  $decode_data['charged_amount'] = $amount;
                  $db->update('transactions', ['data[JSON]' => $decode_data], ['id' => $code, 'status' => 3]);
                }

                if ($date + $ttl >= time()) {
                  if (!$user['block']) {
                    $type = 'back';
                    $result_ok = false;
                    $result_ipn = false;
                    $payment_credit_result = null;
                    if ($payment['getway'] != $result_payment['file']) {
                      payment_fail_page('gateway');
                    } else {
                      include ROOTPATH . '/payment/' . $result_payment['file'] . '.php';
                      if ($result_ok) {
                        if (!empty($payment_credit_result['duplicate'])) {
                          header('Location: https://' . $domin . '/payment/show.php?OK&code=' . rawurlencode((string) $tracking_code) . '&idbot=' . rawurlencode((string) $idbot));
                          exit;
                        }
                        $user = $payment_credit_result['user'];
                        notify_referral_commission($payment_credit_result['commission'], $name);
                        $original_amount = $payment_credit_result['amount'];

                        sm_user(['ok_payment', $tracking_code, $original_amount, $user['balance'], $result_payment['name'], $settings['channel_main']], null, $fid);
                        $payment['tracking_code'] = $tracking_code;
                        $payment['amount'] = num_db($original_amount);
                        sm_channel('channel_transaction', ['admin_ok_payment', $result_payment['file'], $name, $user, $payment, $card]);
                        header('Location: https://' . $domin . '/payment/show.php?OK&code=' . rawurlencode((string) $tracking_code) . '&idbot=' . rawurlencode((string) $idbot));
                        exit;
                      } else {
                        if ($result_ipn || !empty($payment_credit_result['pending'])) {
                          payment_view('pending', ['reason' => 'pending', 'idbot' => $idbot]);
                        } else {
                          $db->update('transactions', ['status' => 0], ['id' => $code, 'type' => 'payment', 'status' => 3]);

                          $bot->sm($fid, $media->text('cancel_payment', $result_payment['file']));
                          redirect(payment_fail_url('canceled'));
                        }
                      }
                    }
                  } else {
                    payment_fail_page('time');
                  }
                } else {
                  $db->update('transactions', ['status' => 0], ['id' => $code, 'type' => 'payment', 'status' => 3]);
                  payment_fail_page('time');
                }

                break;
              default:
                payment_fail_page('invalid');
            }
          } else {
            payment_fail_page('invalid');
          }
        } else {
          payment_fail_page('invalid');
        }
      } else {
        payment_fail_page('iran_ip');
      }
    } else {
      payment_fail_page('off');
    }
  } else {
    payment_fail_page('invalid', 404);
  }
} else {
  payment_fail_page('invalid', 400);
}

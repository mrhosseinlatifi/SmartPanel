<?php

function admin_text()
{
    extract($GLOBALS);
    switch ($text) {
        case $key['panel_admin']:
        case $key_admin['back_admin']:
        case '/panel':
        case '/start':
            admin_data(['step' => 'none', 'data' => 'none']);
            user_set_step('admin');
            sm_admin(['start_panel'], ['home', $access]);
            break;
        case $key_admin['stats']:
            show_admin_stats_summary();
            break;
        case $key_admin['status']:
            check_allow('status');
            sm_admin(['status'], ['status', $section_status['main'], $section_status]);
            break;
        case $key_admin['sendall']:
            check_allow('sendall');
            show_broadcast_panel();
            break;
        case $key_admin['userinfo']:
            check_allow('userinfo');
            admin_data(['step' => 'userinfo', 'data' => 'none']);
            sm_admin(['userinfo_1'], ['back_panel_all']);
            break;
        case $key_admin['settings']:
            check_allow('settings');
            admin_step('settings');
            sm_admin(['settings_1'], ['settings', in_array($fid, admins)]);
            break;
        case $key_admin['apis']:
            check_allow('apis');
            admin_step('apis');
            sm_admin(['apis_1'], ['api_panel']);
            break;
        case $key_admin['products']:
            check_allow('products');
            admin_step('products');
            sm_admin(['products_1'], ['products_panel']);
            break;
        case $key_admin['payments']:
            check_allow('payments');
            admin_step('payments');
            sm_admin(['payments_1'], ['payment_key']);
            break;
        case $key_admin['channels']:
            check_allow('channels');
            admin_step('ch_idle');

            sm_admin(['dot_text'], ['back_panel_all']);
            sm_admin(['channels_panel'], ['channels_panel']);

            break;
        case $key_admin['referral']:
            check_allow('referral');
            admin_step('referral');
            sm_admin(['referral_1'], ['referral_key']);
            break;
        case $key_admin['text']:
            check_allow('text');
            admin_step('text');
            sm_admin(['text_1'], ['text_key']);
            break;
        case '/last_cron':
        case '/cron':
            $cron = jdate('Y/m/d , H:i', $settings['last_cron_send']);
            $cron_done = jdate('Y/m/d , H:i', $settings['last_cron_orders']);
            $cron_auto = jdate('Y/m/d , H:i', $settings['cron_auto_last']);
            sm_admin(['last_cron', $cron, $cron_done, $cron_auto]);
            break;
        case '/cron_link':
            $tok = get_cron_token(true);
            if ($tok === '') {
                sm_admin(['cron_link_busy']);
                break;
            }
            $se  = 'https://' . $domin . '/send.php?token=' . $tok;
            $se2 = 'https://' . $domin . '/orders.php?token=' . $tok;
            $se3 = 'https://' . $domin . '/cron.php?token=' . $tok;
            sm_admin(['cron_link', $se, $se2, $se3]);
            break;
        case '/access':
            sm_admin(['access_tx'], ['show_access_admin', $access, $fid, true]);
            break;
        case $key_admin['back_user']:
            handleStart('start');
            break;
        default:
            sm_admin(['error_text_admin_home'], ['home', $access]);
            break;
    }
}

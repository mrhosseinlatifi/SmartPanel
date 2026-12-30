<?php
define('maindir', __DIR__);
require_once maindir . "/config.php";

require_once ROOTPATH . "/bot_file/function/function_tel.php";
require_once ROOTPATH . "/include/db.php";
require_once ROOTPATH . "/include/hkbot.php";
require_once ROOTPATH . "/include/jdf.php";
require_once ROOTPATH . "/api/api.php";
require_once ROOTPATH . "/include/domin.php";
require_once ROOTPATH . '/media/index.php';

check_cron_token(true);

$bot = new hkbot(Token);
media_admin_instance();
$api = new api;

define('DIFF_TIME', get_DIFF_TIME());

if (get_option('cron_auto_lock', 0)) {
    $last = (int) get_option('cron_auto_last', 0);
    if (time() - $last < 120) {
        exit(media_text('jobs.locked'));
    }
    update_option('cron_auto_lock', 0);
}

update_option('cron_auto_lock', 1);
update_option('cron_auto_last', time());

try {
    expire_unpaid_payments();
} catch (\Throwable $e) {
    error_log(media_text('diagnostics.cron_payment_expiry_failed', ['error' => $e->getMessage()]));
}

run_auto_usd_rate_update($bot, $db);

update_option('cron_auto_lock', 0);

ignore_user_abort(true);
@set_time_limit(300);

if (time() - (int) get_option('auto_update_lock', 0) >= 600) {
    update_option('auto_update_lock', (string) time());

    $due_api = null;
    $due_since = PHP_INT_MAX;
    foreach ($db->select('auto_updates', ['api_id', 'interval_min', 'last_run'], ['status' => 1]) ?: [] as $row) {
        $next = (int) $row['last_run'] + max(60, (int) $row['interval_min']) * 60;
        if ($next <= time() && $next < $due_since) {
            $due_api = (int) $row['api_id'];
            $due_since = $next;
        }
    }

    if ($due_api && ($rule = auto_update_get($due_api))) {
        try {
            run_auto_update($rule);
        } catch (\Throwable $e) {
            error_log(media_text('diagnostics.cron_auto_update_failed', ['error' => $e->getMessage()]));
        }
    }

    update_option('auto_update_lock', '0');
}

if (day_index() !== (int) get_option('daily_job_day', 0) && (time() + 12600) % 86400 >= 600) {
    update_option('daily_job_day', (string) day_index());
    try {
        housekeeping_daily();
        $report_bounds = report_bounds('yesterday');
        $report = report_data($report_bounds);
        foreach ($db->select('admins', ['user_id', 'access']) ?: [] as $row) {
            $access = json_decode((string) $row['access'], true) ?: [];
            if (!empty(admin_allowed_notifications($access, $row['user_id'])['notification_report'])) {
                sm_rich_admin(['report', $report, $report_bounds], null, (string) $row['user_id']);
            }
        }
    } catch (\Throwable $e) {
        error_log(media_text('diagnostics.cron_daily_job_failed', ['error' => $e->getMessage()]));
    }
}

activity_snapshot();

cron_health_check();

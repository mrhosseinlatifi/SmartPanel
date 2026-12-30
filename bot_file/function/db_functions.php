<?php

function get_cron_token(bool $initialize_if_missing = false): string
{
    global $db;

    $row = $db->get('setting_options', ['option_value'], ['option_key' => 'cron_token']);
    $token = $row['option_value'] ?? '';
    if ($token !== '' || !$initialize_if_missing) {
        return $token;
    }

    return db_named_lock('cron_token', 5, static function () use ($db): string {
        // Another request may have created the token while this request waited for the lock.
        $row = $db->get('setting_options', ['option_value'], ['option_key' => 'cron_token']);
        $token = $row['option_value'] ?? '';
        $store = &option_store();
        $store['rows']['cron_token'] = $row ? $token : false;

        if ($token === '') {
            $token = bin2hex(random_bytes(20));
            update_option('cron_token', $token);
        }

        return $token;
    }) ?? '';
}

function check_cron_token(bool $initialize_if_missing = false): void
{
    $token = get_cron_token($initialize_if_missing);
    $given = $_GET['token'] ?? '';
    if ($token === '' || !is_string($given) || !hash_equals($token, $given)) {
        header('Content-Type: text/plain; charset=utf-8');
        exit(media_text('jobs.access_denied'));
    }
}

function check_allow(string $type, string $main = 'main')
{
    global $access, $call_back_id;

    if (isset($access[$main][$type]) && $access[$main][$type]) {
        return;
    }

    if (!empty($call_back_id)) {
        alert_admin(['not_access']);
    } else {
        sm_admin(['not_access']);
    }
    exit;
}

# personal notification preferences, independent of the permissions granted by an owner
function admin_self_defaults(): array
{
    return ['notification_price' => 1, 'notification_update' => 1, 'notification_report' => 1];
}

function admin_allowed_notifications(?array $access, int|string $admin_id): array
{
    $owner = in_array($admin_id, admins);
    return array_filter(admin_self_settings($access), static function (string $setting) use ($access, $owner): bool {
        return ($owner || !empty($access['notifications'][$setting]))
            && ($setting !== 'notification_update' || !empty($access['main']['products']));
    }, ARRAY_FILTER_USE_KEY);
}

# self settings of an admin as [key => 0|1]; old admins kept them in access['sub']
function admin_self_settings(?array $access): array
{
    $self = [];
    foreach (admin_self_defaults() as $key => $default) {
        $self[$key] = (int) ($access['self'][$key] ?? $access['sub'][$key] ?? $default);
    }
    return $self;
}

function admin_step($step = 'none')
{
    global $fid, $db;
    $db->update('admins', ['step' => $step], ['user_id' => $fid]);
}

function admin_data(array $data)
{
    global $fid, $db;
    $db->update('admins', $data, ['user_id' => $fid]);
}

function get_admin(int|string|null $id, string $type = 'user_id')
{
    global $db;
    if ($id === null) {
        return null;
    }
    return $db->get('admins', '*', [$type => $id]);
}

# per-request option cache: rows[key] = value or false (missing); complete = all rows loaded
function &option_store()
{
    static $store = ['rows' => [], 'complete' => false];
    return $store;
}

function get_option(string $option, $defult = 0)
{
    global $db;
    $store = &option_store();

    if (!array_key_exists($option, $store['rows'])) {
        if ($store['complete']) {
            return $defult;
        }
        $get = $db->get('setting_options', ['option_value'], ['option_key' => $option]);
        $store['rows'][$option] = $get ? $get['option_value'] : false;
    }

    return $store['rows'][$option] === false ? $defult : $store['rows'][$option];
}

function update_option(string $option, ?string $value)
{
    global $db;
    $value = $value ?? '';
    $store = &option_store();

    if (!array_key_exists($option, $store['rows']) && !$store['complete']) {
        $get = $db->get('setting_options', ['option_value'], ['option_key' => $option]);
        $store['rows'][$option] = $get ? $get['option_value'] : false;
    }
    $exists = ($store['rows'][$option] ?? false) !== false;
    $old = $exists ? $store['rows'][$option] : null;

    if ($exists) {
        $db->update('setting_options', ['option_value' => $value], ['option_key' => $option]);
    } else {
        $db->insert('setting_options', ['option_value' => $value, 'option_key' => $option]);
    }

    $store['rows'][$option] = $value;
    if (function_exists('apcu_enabled') && apcu_enabled() && !in_array($option, webhook_live_settings(), true)) {
        $key = webhook_settings_cache_key() . ':version';
        if (apcu_inc($key) === false) {
            apcu_add($key, 1);
        }
    }
    admin_log_option($option, $old, $value);
}

# per-item settings (key/value) for categories, products and users: category_settings, product_settings, user_settings

# entity => [settings table, id column, source table, id column of the source table]
function meta_settings_config(string $entity): array
{
    $config = [
        'category' => ['table' => 'category_settings', 'column' => 'category_id', 'source' => 'categories', 'source_id' => 'id'],
        'product' => ['table' => 'product_settings', 'column' => 'product_id', 'source' => 'products', 'source_id' => 'id'],
        'user' => ['table' => 'user_settings', 'column' => 'user_id', 'source' => 'users_information', 'source_id' => 'user_id'],
    ];
    return $config[$entity];
}

function get_meta_settings(string $entity, int $id): array
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if (!isset($meta_settings_cache[$entity][$id])) {
        $rows = $db->select($c['table'], ['setting_key', 'setting_value'], [$c['column'] => $id]);
        $meta_settings_cache[$entity][$id] = array_column($rows ?: [], 'setting_value', 'setting_key');
    }

    return $meta_settings_cache[$entity][$id];
}

function get_meta_setting(string $entity, int $id, string $key, $default = null)
{
    return get_meta_settings($entity, $id)[$key] ?? $default;
}

# null or '' removes the setting (= back to default)
function set_meta_setting(string $entity, int $id, string $key, $value): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    if ($value === null || $value === '') {
        $db->delete($c['table'], [$c['column'] => $id, 'setting_key' => $key]);
    } else {
        # no <...> after UPDATE: Medoo raw treats "UPDATE <name>" as a table and adds the prefix
        $db->query(
            "INSERT INTO <{$c['table']}> (<{$c['column']}>, <setting_key>, <setting_value>) VALUES (:id, :setting_key, :setting_value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [':id' => $id, ':setting_key' => $key, ':setting_value' => (string) $value]
        );
    }

    unset($meta_settings_cache[$entity][$id]);
}

function delete_meta_settings(string $entity, int $id, ?string $key = null): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    $where = [$c['column'] => $id];
    if ($key !== null) {
        $where['setting_key'] = $key;
    }
    $db->delete($c['table'], $where);

    unset($meta_settings_cache[$entity][$id]);
}

# remove settings of items that no longer exist (call after deleting categories/products)
function cleanup_meta_settings(string $entity): void
{
    global $db, $meta_settings_cache;
    $c = meta_settings_config($entity);

    $db->query("DELETE FROM <{$c['table']}> WHERE <{$c['column']}> NOT IN (SELECT <{$c['source_id']}> FROM <{$c['source']}>)");
    $meta_settings_cache[$entity] = [];
}

function get_category_settings(int $category_id): array
{
    return get_meta_settings('category', $category_id);
}

function get_category_setting(int $category_id, string $key, $default = null)
{
    return get_meta_setting('category', $category_id, $key, $default);
}

function set_category_setting(int $category_id, string $key, $value): void
{
    set_meta_setting('category', $category_id, $key, $value);
}

function delete_category_settings(int $category_id, ?string $key = null): void
{
    delete_meta_settings('category', $category_id, $key);
}

function cleanup_category_settings(): void
{
    cleanup_meta_settings('category');
}

function get_product_settings(int $product_id): array
{
    return get_meta_settings('product', $product_id);
}

function get_product_setting(int $product_id, string $key, $default = null)
{
    return get_meta_setting('product', $product_id, $key, $default);
}

function set_product_setting(int $product_id, string $key, $value): void
{
    set_meta_setting('product', $product_id, $key, $value);
}

function delete_product_settings(int $product_id, ?string $key = null): void
{
    delete_meta_settings('product', $product_id, $key);
}

function cleanup_product_settings(): void
{
    cleanup_meta_settings('product');
}

function get_user_settings(int $user_id): array
{
    return get_meta_settings('user', $user_id);
}

function get_user_setting(int $user_id, string $key, $default = null)
{
    return get_meta_setting('user', $user_id, $key, $default);
}

function set_user_setting(int $user_id, string $key, $value): void
{
    set_meta_setting('user', $user_id, $key, $value);
}

function delete_user_settings(int $user_id, ?string $key = null): void
{
    delete_meta_settings('user', $user_id, $key);
}

function cleanup_user_settings(): void
{
    cleanup_meta_settings('user');
}

function updateBlockBotStatus(string $oldStatus, string $newStatus, string $tc)
{
    if (($oldStatus == 'member' && $newStatus == 'kicked' || $oldStatus == 'kicked' && $newStatus == 'member') && $tc == 'private') {
        user_set_data(['step' => 'none', 'block_bot' => ($newStatus == 'member' ? 0 : 1)]);
    }
}

// Network calls belong after commit. All operations in a callback use the same connection.
function wallet_transaction(callable $work)
{
    global $db;

    $connection = $db->pdo;
    $connection->beginTransaction();
    $GLOBALS['wallet_after_commit'] = [];
    try {
        $result = $work();
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    } finally {
        $after_commit = $GLOBALS['wallet_after_commit'];
        unset($GLOBALS['wallet_after_commit']);
    }
    foreach ($after_commit as $callback) {
        $callback();
    }
    return $result;
}

function db_named_lock(string $name, int $timeout, callable $work)
{
    return db_with_lock('smartpanel_' . md5(db_name . ':' . prefix . ':' . $name), $timeout, $work);
}

function db_with_lock(string $name, int $timeout, callable $work)
{
    global $db;

    $lock = $db->query('SELECT GET_LOCK(:name, :timeout)', [':name' => $name, ':timeout' => $timeout]);
    $acquired = (int) $lock->fetchColumn();
    $lock->closeCursor();
    if (!$acquired) {
        return null;
    }
    try {
        return $work();
    } finally {
        $db->query('SELECT RELEASE_LOCK(:name)', [':name' => $name])->closeCursor();
    }
}

function get_user(int|string|null $id, string $type = 'user_id')
{
    global $db;
    if ($id === null) {
        return null;
    }
    return $db->get('users_information', '*', [$type => $id]);
}

function user_set_step(string $step = 'none', ?string $id = null)
{
    global $db, $fid;
    $fid = ($id == null) ? $fid : $id;
    $db->update('users_information', ['step' => $step], ['user_id' => $fid]);
}

function user_set_data(array $data, ?string $id = null)
{
    global $db, $fid;
    $userId = ($id === null) ? $fid : $id;

    if (!is_numeric($userId)) {
        return false;
    }

    if (!is_array($data) || empty($data)) {
        return false;
    }

    try {
        if (!$db->update('users_information', $data, ['user_id' => $userId])) {
            return false;
        }
    } catch (Exception $e) {
        error_log(media_text('diagnostics.user_data_save_failed', ['error' => $e->getMessage()]));
        return false;
    }
}

function get_DIFF_TIME()
{
    return (get_option('DIFF_TIME', 0) * 60 * 60);
}

function webhook_settings_cache_key(): string
{
    return 'smartpanel_settings:' . md5(db_name . ':' . prefix);
}

function webhook_live_settings(): array
{
    return ['section_status', 'cron_health_checked', 'cron_late_alerts', 'last_cron_send', 'last_cron_orders', 'cron_auto_last',
        'daily_job_day', 'activity_daily', 'activity_snapshot_at', 'auto_update_lock', 'cron_order_lock', 'cron_auto_lock',
        'usd_rate_last_update', 'bot_username', 'usd_rate', 'starz_rate', 'join_cache_ttl'];
}

function get_settings(&$settings, bool $shared_cache = false)
{
    global $db;
    $store = &option_store();
    $use_cache = $shared_cache && function_exists('apcu_enabled') && apcu_enabled();
    $cached = false;
    if ($use_cache) {
        $key = webhook_settings_cache_key();
        $version = (int) apcu_fetch($key . ':version');
        $cache_key = $key . ':' . $version;
        $cached = apcu_fetch($cache_key);
    }

    $columns = ['option_key', 'option_value'];
    if (is_array($cached)) {
        $live = $db->select('setting_options', $columns, ['option_key' => webhook_live_settings()]);
        $settings = array_column($live, 'option_value', 'option_key') + $cached + $settings;
    } else {
        $all = array_column($db->select('setting_options', $columns), 'option_value', 'option_key');
        $settings = $all + $settings;
        if ($use_cache) {
            apcu_add($cache_key, array_diff_key($all, array_fill_keys(webhook_live_settings(), true)), 60);
        }
    }
    $store['rows'] = $settings;
    $store['complete'] = !$use_cache;
}

# ---- activity of users: the column last_msg of users_information ----
# one number: the time of the last message plus the anti spam delay (a user who spams gets a negative number = blocked until its absolute value)

# [time, blocked] of a last_msg value; the old format was JSON {"last_msg": time, "block": 0|1}
function last_msg_state($raw): array
{
    if (is_string($raw) && $raw !== '' && $raw[0] === '{') {
        $old = json_decode($raw, true) ?: [];
        return [(int) ($old['last_msg'] ?? 0), !empty($old['block'])];
    }
    $value = (int) $raw;

    return [abs($value), $value < 0];
}

# users whose last message is newer than $since (an index scan of last_msg)
function active_users_since(int $since): int
{
    global $db;

    return (int) $db->count('users_information', ['OR' => ['last_msg[>=]' => $since, 'last_msg[<=]' => -$since]]);
}

# number of active users of every day is saved (option activity_daily) because last_msg only knows the last day of a user:
# it is refreshed every 5 minutes by cron.php, so yesterday's number is the one of the last refresh before midnight
function activity_snapshot(bool $force = false): array
{
    $today = day_index();
    $data = json_decode((string) get_option('activity_daily', ''), true) ?: [];

    if ($force || time() - (int) get_option('activity_snapshot_at', 0) >= 300) {
        $data[$today] = active_users_since(day_start($today));
        foreach (array_keys($data) as $day) {
            if ($day < $today - 120) {
                unset($data[$day]);
            }
        }
        update_option('activity_daily', json_encode($data));
        update_option('activity_snapshot_at', (string) time());
    }

    return $data;
}

# per day of the last $days days (newest first): active users, new users, orders, sales, charged money
function activity_days(int $days): array
{
    global $db;

    $days = max(1, min(90, $days));
    $today = day_index();
    $first = $today - $days + 1;
    $from = day_start($first);
    $to = day_start($today + 1);

    $group = function (string $sql, array $map) use ($db) {
        $out = [];
        $result = $db->query($sql, $map);
        foreach ($result ? $result->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $out[(int) $row['d']] = $row;
        }
        return $out;
    };

    $joined = $group('SELECT FLOOR((join_date + 12600) / 86400) AS d, COUNT(*) AS n FROM <users_information> WHERE join_date >= :f AND join_date < :t GROUP BY d', [':f' => $from, ':t' => $to]);
    $orders = $group("SELECT FLOOR((date + 12600) / 86400) AS d, COUNT(*) AS n, SUM(price - COALESCE(refund_amount, 0)) AS s FROM <orders> WHERE date >= :f AND date < :t AND status NOT IN ('canceled', 'error', 'send_failed', 'needs_review', 'unknown', 'unknow') GROUP BY d", [':f' => $from, ':t' => $to]);
    $paid = $group("SELECT FLOOR((date + 12600) / 86400) AS d, COUNT(*) AS n, SUM(amount) AS s FROM <transactions> WHERE type IN ('payment', 'payment_offline') AND status = 1 AND date >= :f AND date < :t GROUP BY d", [':f' => $from, ':t' => $to]);

    $saved = activity_snapshot(true);

    $rows = [];
    for ($d = $today; $d >= $first; $d--) {
        $rows[] = [
            'ts' => day_start($d) + 43200,
            # a day before the first snapshot is unknown
            'active' => $saved[$d] ?? null,
            'new' => (int) ($joined[$d]['n'] ?? 0),
            'orders' => (int) ($orders[$d]['n'] ?? 0),
            'sales' => (float) ($orders[$d]['s'] ?? 0),
            'charged' => (float) ($paid[$d]['s'] ?? 0),
        ];
    }

    $month_start = day_start($today - 29);
    $inactive = (int) $db->count('users_information', ['AND' => ['last_msg[<]' => $month_start, 'last_msg[>]' => -$month_start]]);

    return [
        'rows' => $rows,
        'days' => $days,
        'today' => active_users_since(day_start($today)),
        'week' => active_users_since(day_start($today - 6)),
        'month' => active_users_since($month_start),
        'inactive' => $inactive,
        'total_users' => (int) $db->count('users_information'),
        'tracked_since' => $saved ? day_start((int) min(array_keys($saved))) + 43200 : null,
    ];
}

# ---- admin log: what the admins changed (table admin_logs, only stored, never sent) ----

# true while the request is an admin working in the panel (or pressing buttons in a channel/group)
function admin_log_active(): bool
{
    if (empty($GLOBALS['admin']) || empty($GLOBALS['fid'])) {
        return false;
    }

    return ($GLOBALS['step'] ?? '') === 'admin' || in_array($GLOBALS['tc'] ?? '', ['channel', 'supergroup', 'group'], true);
}

# queue an entry; the queue is written when the request ends (a write in the middle would change $db->id())
function admin_log(string $action, $target = null, $details = null, ?int $admin_id = null): void
{
    static $queue = [];
    static $registered = false;

    if ($action === '') {
        return;
    }
    if (is_array($details)) {
        $details = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
    $queue[] = [
        'admin_id' => $admin_id ?? (int) ($GLOBALS['fid'] ?? 0),
        'action' => mb_substr($action, 0, 80),
        'target' => $target === null ? null : mb_substr((string) $target, 0, 120),
        'details' => $details === null ? null : mb_substr((string) $details, 0, 4000),
        'created_at' => time(),
    ];

    if (!$registered) {
        $registered = true;
        register_shutdown_function(function () use (&$queue) {
            global $db;
            try {
                if ($queue && isset($db)) {
                    foreach ($queue as $entry) {
                        $db->insert('admin_logs', $entry);
                    }
                }
            } catch (\Throwable $e) {
                error_log(media_text('diagnostics.admin_log_failed', ['error' => $e->getMessage()]));
            }
            $queue = [];
        });
    }
}

# values of a log entry: long text is cut and secrets are hidden
function admin_log_value($key, $value): string
{
    if (preg_match('/pass|pas_|token|secret|api_key|license|^code$/i', (string) $key)) {
        return '***';
    }
    if (is_array($value)) {
        $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    return mb_substr((string) $value, 0, 200);
}

# called by the database layer (include/db.php) after every insert/update/delete
function admin_log_db(string $op, string $table, $data, $where): void
{
    static $watch = [
        'products', 'categories', 'apis', 'payment_gateways', 'admins', 'gift_code', 'pattern', 'jobs',
        'orders', 'transactions', 'users_information', 'bot_groups', 'auto_updates',
    ];

    if (!in_array($table, $watch, true) || !admin_log_active()) {
        return;
    }
    if (is_array($data) && isset($data[0]) && is_array($data[0])) {
        $data = $data[0];
    }
    $cols = is_array($data) ? array_map(function ($k) {
        return preg_replace('/\[.*\]$/', '', (string) $k);
    }, array_keys($data)) : [];

    # the step of the admin himself, user registrations and balance records are not admin work
    if ($op === 'update' && $table === 'admins' && !array_diff($cols, ['step', 'data'])) {
        return;
    }
    if ($table === 'users_information' && ($op !== 'update' || !array_intersect($cols, ['balance', 'block', 'discount', 'number', 'referral_id', 'payment_card', 'gift', 'gift_referral', 'gift_payment', 'amount_paid', 'amount_spent']))) {
        return;
    }
    if ($table === 'transactions' && $op === 'insert') {
        return;
    }
    if ($table === 'jobs') {
        unset($data['info'], $data['info[JSON]']);
    }

    $set = [];
    foreach ((array) $data as $k => $v) {
        $set[$k] = admin_log_value(preg_replace('/\[.*\]$/', '', (string) $k), $v);
    }
    $target = null;
    if (is_array($where)) {
        $target = $where['id'] ?? $where['user_id'] ?? $where['chat_id'] ?? null;
        if (is_array($target)) {
            $target = null;
        }
    }
    admin_log('db.' . $op . '.' . $table, $target, ['set' => $set, 'where' => $where === null ? null : mb_substr(json_encode($where, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 300)]);
}

# called by update_option(): changed settings; JSON settings (like section_status) are logged as the changed parts only
function admin_log_option(string $option, $old, string $new): void
{
    if (!admin_log_active() || $old === $new || preg_match('/^(last_cron_|cron_auto_|auto_update_|ul_cleanup|bot_username|usd_rate_last|daily_job_|join_cache|cron_health_|cron_late_|activity_)/', $option)) {
        return;
    }

    $details = null;
    $a = is_string($old) ? json_decode($old, true) : null;
    $b = json_decode($new, true);
    if (is_array($a) && is_array($b)) {
        $flat = function ($arr, $prefix = '') use (&$flat) {
            $out = [];
            foreach ($arr as $k => $v) {
                is_array($v) ? ($out += $flat($v, $prefix . $k . '.')) : ($out[$prefix . $k] = $v);
            }
            return $out;
        };
        $fa = $flat($a);
        $fb = $flat($b);
        $changes = [];
        foreach ($fb + $fa as $k => $_) {
            if (($fa[$k] ?? null) !== ($fb[$k] ?? null)) {
                $changes[$k] = [admin_log_value($k, $fa[$k] ?? null), admin_log_value($k, $fb[$k] ?? null)];
            }
        }
        if (!$changes) {
            return;
        }
        $details = ['changes' => $changes];
    } else {
        $details = ['old' => $old === null || $old === false ? null : admin_log_value($option, $old), 'new' => admin_log_value($option, $new)];
    }

    admin_log('option.' . $option, $option, $details);
}

function housekeeping_daily(): void
{
    global $db;

    $db->query('DELETE FROM <admin_logs> WHERE created_at < :t', [':t' => time() - 365 * 86400]);
    group_topics_check();
}

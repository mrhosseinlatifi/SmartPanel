<?php
if (!file_exists(__DIR__ . '/config-new.php')) {
    exit('<h1 style="text-align: center;margin-top:30px">فایل تنظیمات اولیه یافت نشد</h1>');
}

define('DIR', __DIR__);

function installRequirements()
{
    $rows = [];
    $rows[] = ['PHP 8.1 یا بالاتر', version_compare(PHP_VERSION, '8.1.0', '>='), true, 'نسخه‌ی فعلی: ' . PHP_VERSION];

    $extensions = [
        'curl' => 'ارتباط با تلگرام، وب‌سرویس‌ها و درگاه‌ها',
        'pdo_mysql' => 'اتصال به دیتابیس',
        'mbstring' => 'کار با متن فارسی',
        'openssl' => 'رمزنگاری لایسنس',
        'json' => 'خواندن و ساخت داده‌های تلگرام',
        'ctype' => 'بررسی ورودی‌ها',
    ];
    foreach ($extensions as $name => $why) {
        $rows[] = ['افزونه‌ی ' . $name, extension_loaded($name), true, $why];
    }
    $rows[] = ['ionCube Loader', extension_loaded('ionCube Loader'), true, 'برای اجرای فایل‌های رمزگذاری‌شده؛ نسخه‌ی لودر باید با نسخه‌ی PHP یکی باشد'];

    $rootWritable = is_writable(DIR);
    $rows[] = ['نوشتن در پوشه‌ی اصلی', $rootWritable, true, 'ساخت فایل‌های تنظیمات و لایسنس'];
    $rows[] = ['نوشتن در پوشه‌ی فایل‌های موقت', is_dir(DIR . '/temp') ? is_writable(DIR . '/temp') : $rootWritable, true, 'فایل‌های موقت و کوکی وب‌سرویس‌ها'];
    $rows[] = ['نوشتن در فایل ثبت خطا', file_exists(DIR . '/errors.log') ? is_writable(DIR . '/errors.log') : $rootWritable, false, 'ثبت خطاهای ربات'];

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    $rows[] = ['HTTPS فعال', $https, true, 'تلگرام وب‌هوک را فقط روی https قبول می‌کند'];
    $rows[] = ['fsockopen', function_exists('fsockopen'), false, 'نمایش پینگ هاست به تلگرام در همین صفحه'];
    $rows[] = ['curl_multi', function_exists('curl_multi_init') && function_exists('curl_multi_exec'), false, 'درخواست‌های موازی؛ بدون آن کندتر کار می‌کند'];
    $rows[] = ['APCu', function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN), false, 'کش سریع؛ بدون آن کش فایلی استفاده می‌شود'];
    $rows[] = ['OPcache', function_exists('opcache_get_status') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN), false, 'سرعت اجرای PHP'];

    $limit = trim((string) ini_get('memory_limit'));
    $bytes = (int) $limit;
    $unit = strtolower(substr($limit, -1));
    if ($unit === 'g') {
        $bytes *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $bytes *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $bytes *= 1024;
    }
    $rows[] = ['memory_limit حداقل 128M', $limit === '-1' || $bytes >= 128 * 1024 * 1024, false, 'مقدار فعلی: ' . $limit];

    return $rows;
}

function installBlockers()
{
    $blockers = [];
    foreach (installRequirements() as $row) {
        if ($row[2] && !$row[1]) {
            $blockers[] = $row[0];
        }
    }
    return $blockers;
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (isset($_GET['ping'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (!function_exists('fsockopen')) {
        exit('fsockopen غیرفعال است');
    }
    $start = microtime(true);
    $socket = @fsockopen('api.telegram.org', 443, $errno, $errstr, 8);
    exit($socket ? round((microtime(true) - $start) * 1000) . ' ms' : 'اتصال به تلگرام برقرار نشد');
}

if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    exit('<h1 style="text-align: center;margin-top:30px">نسخه‌ی PHP باید 8.1 یا بالاتر باشد (نسخه‌ی فعلی: ' . e(PHP_VERSION) . ')</h1>');
}

require DIR . '/config-new.php';
require_once ROOTPATH . '/include/Medoo.php';
require ROOTPATH . '/include/schema_tools.php';

function getDomain()
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/D', $host)) {
        return '';
    }
    $path = preg_replace('#[^A-Za-z0-9_\-./]#', '', $_SERVER['SCRIPT_NAME'] ?? '/installer.php');
    return $host . rtrim(str_replace('\\', '/', dirname($path)), '/.');
}

function connectDatabase($config)
{
    return new Medoo\Medoo([
        'type' => 'mysql',
        'host' => $config['host'],
        'database' => $config['database'],
        'username' => $config['username'],
        'password' => $config['password'],
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_general_ci',
        'prefix' => $config['prefix'],
        'option' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_CASE => PDO::CASE_NATURAL,
        ]
    ]);
}

function installDefaults($db, array $adminIds): void
{
    $accessConfig = [
        "main" => array_fill_keys([
            "status",
            "sendall",
            "userinfo",
            "settings",
            "apis",
            "products",
            "payments",
            "channels",
            "referral",
            "text"
        ], 1),
        "sub" => array_fill_keys(["ch_order", "support", "card", "payout", "verifyreceipt"], 1),
        "self" => array_fill_keys(["notification_price", "notification_update"], 1)
    ];
    foreach ($adminIds as $adminId) {
        $db->insert('admins', ['user_id' => $adminId, 'access[JSON]' => $accessConfig]);
    }

    $db->insert('pattern', [
        'type' => 'default',
        'pattern' => "/^[a-zA-Z0-9$-\/:-?@{-~!'^_`\[\] ]+$/",
        'text' => 'لینک مورد نظر خود را وارد کنید'
    ]);

    $db->insert('payment_gateways', [
        'name' => 'زرین پال',
        'code' => 'zarinpal',
        'file' => 'zarinpal',
        'status' => 1
    ]);

    $options = array_replace(bot_options(), ['cron_auto_last' => time()]);
    foreach ($options as $key => $value) {
        $db->insert('setting_options', ['option_key' => $key, 'option_value' => $value]);
    }
}

function setupWebhook($bot, $random_code)
{
    $url = 'https://' . getDomain() . '/index.php';
    return $bot->bot('setwebhook', [
        'url' => $url,
        'drop_pending_updates' => true,
        'secret_token' => $random_code,
        'allowed_updates' => json_encode([
            "message",
            "edited_message",
            "channel_post",
            "edited_channel_post",
            "callback_query",
            "chat_member",
            "my_chat_member",
            "pre_checkout_query"
        ])
    ]);
}

function input($data)
{
    return trim($data);
}

function installAdminIds($raw)
{
    $raw = strtr((string) $raw, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

    return array_values(array_unique(preg_split('/[\s,،;؛]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY)));
}

function installConfigContents(string $template, array $constants): string
{
    $offset = strpos($template, 'define("ROOTPATH", __DIR__);');
    if ($offset === false) {
        throw new RuntimeException('قالب config-new.php با نصب‌کنندهٔ ۹.۳ هماهنگ نیست.');
    }
    $config = "<?php\n\n";
    foreach ($constants as $name => $value) {
        $config .= 'define(' . var_export($name, true) . ', ' . var_export($value, true) . ");\n";
    }
    $timezone = 'date_default_timezone_set(' . var_export(date_default_timezone_get(), true) . ");\n";
    return $config . "\n" . $timezone . substr($template, $offset);
}

function installValues()
{
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $get = function ($name, $default) use ($post) {
        if (!$post || !isset($_POST[$name])) {
            return $default;
        }
        if (!is_string($_POST[$name])) {
            return '';
        }
        return $name === 'db_password' ? $_POST[$name] : input($_POST[$name]);
    };

    $configuredPrefix = prefix === '*PERFIX*' ? '' : prefix;
    if (str_ends_with($configuredPrefix, '_')) {
        $configuredPrefix = substr($configuredPrefix, 0, -1);
    }

    return [
        'Token' => $get('Token', Token),
        'BOT' => strtolower(ltrim($get('BOT', $configuredPrefix), '@')),
        'admin' => $get('admin', implode(',', admins)),
        'lic' => $get('lic', license),
        'db_name' => $get('db_name', db_name),
        'db_username' => $get('db_username', db_username),
        'db_password' => $get('db_password', db_password),
    ];
}

function installValidate($values)
{
    $errors = [];
    if (!preg_match('/^\d{5,}:[A-Za-z0-9_-]{20,39}$/', $values['Token'])) {
        $errors['Token'] = 'توکن را کامل و بدون فاصله وارد کنید؛ مثل 123456789:AAH...';
    }
    if ($values['BOT'] !== '' && !preg_match('/^[a-z0-9_]{1,40}$/', $values['BOT'])) {
        $errors['BOT'] = 'فقط حروف انگلیسی، عدد و _ (حداکثر 40 کاراکتر)';
    }
    $adminIds = installAdminIds($values['admin']);
    if (!$adminIds) {
        $errors['admin'] = 'آیدی عددی ادمین را وارد کنید.';
    } else {
        foreach ($adminIds as $adminId) {
            if (!preg_match('/^\d{4,15}$/', $adminId)) {
                $errors['admin'] = 'آیدی ادمین‌ها را فقط با عدد وارد کنید و با کاما از هم جدا کنید.';
                break;
            }
        }
    }
    if ($values['lic'] === '') {
        $errors['lic'] = 'لایسنس را وارد کنید.';
    }
    if ($values['db_name'] === '') {
        $errors['db_name'] = 'نام دیتابیس را وارد کنید.';
    }
    if ($values['db_username'] === '') {
        $errors['db_username'] = 'یوزر دیتابیس را وارد کنید.';
    }
    return $errors;
}

function installRun($values)
{
    $fail = function ($field, $message) {
        return [$field === '' ? [] : [$field => $message], $field === '' ? $message : '', [], '', '', false];
    };

    if (getDomain() === '') {
        return $fail('', 'نام دامنه معتبر نیست.');
    }
    $template = fopen(ROOTPATH . '/config-new.php', 'rb');
    if (!$template || !flock($template, LOCK_EX)) {
        if ($template) {
            fclose($template);
        }
        return $fail('', 'دسترسی به فایل تنظیمات اولیه ممکن نیست. دوباره تلاش کنید.');
    }

    $pendingConfig = null;
    $created = [];
    $db = null;
    $schema = null;
    try {
        clearstatcache(true, ROOTPATH . '/config.php');
        if (is_file(ROOTPATH . '/config.php')) {
            return $fail('', 'ربات قبلاً در این پوشه نصب شده است.');
        }
        require_once ROOTPATH . '/include/hkbot.php';
        require_once ROOTPATH . '/bot_file/function/function_tel.php';

        $bot = new hkbot($values['Token']);
        $getBotInfo = $bot->bot('getMe');
        if (empty($getBotInfo['ok'])) {
            return $fail('Token', 'توکن نامعتبر است یا ارتباط با تلگرام برقرار نشد.');
        }
        $username = $getBotInfo['result']['username'];

        $type_license = strpos($values['lic'], '-') !== false ? 2 : 1;
        require_once ROOTPATH . '/bot_file/function/function.php';
        if (!validateLicense($username, $values['lic'], $type_license, safe_host(), exitOnFailure: false)) {
            return $fail('lic', 'لایسنس برای این ربات و دامنه معتبر نیست یا ارتباط با سرور لایسنس برقرار نشد.');
        }

        $prefix = ($values['BOT'] !== '' ? $values['BOT'] : strtolower(preg_replace('/[^A-Za-z0-9_]/', '', $username))) . '_';
        $dbConfig = [
            'host' => localhost,
            'database' => $values['db_name'],
            'username' => $values['db_username'],
            'password' => $values['db_password'],
            'prefix' => $prefix,
        ];

        try {
            $db = connectDatabase($dbConfig);
            $db->query('SELECT 1')->closeCursor();
        } catch (PDOException $e) {
            return $fail('', 'اتصال به دیتابیس برقرار نشد. نام دیتابیس، یوزر و رمز را بررسی کنید. (' . $e->getMessage() . ')');
        }

        $schema = new BotSchema($db->pdo, $prefix);
        if ($schema->snapshot()) {
            return $fail('BOT', 'جدول‌هایی با این پیشوند وجود دارند. برای نصب تازه یک پیشوند خالی انتخاب کنید.');
        }
        $adminIds = installAdminIds($values['admin']);
        $cronToken = bin2hex(random_bytes(20));
        $random_code = random_code(rand(32, 64));
        $configTemplate = stream_get_contents($template);
        if (!$configTemplate) {
            throw new RuntimeException('فایل تنظیمات اولیه خوانده نشد.');
        }
        $config = installConfigContents($configTemplate, [
            'license' => $values['lic'],
            'Token' => $values['Token'],
            'admins' => $adminIds,
            'localhost' => $dbConfig['host'],
            'db_name' => $dbConfig['database'],
            'db_username' => $dbConfig['username'],
            'db_password' => $dbConfig['password'],
            'WEBHOOK_MODE' => defined('WEBHOOK_MODE') ? WEBHOOK_MODE : 'direct',
            'prefix' => $prefix,
            'type_licenece' => (string) $type_license,
            'sec_code' => md5($random_code),
        ]);
        $pendingConfig = ROOTPATH . '/.install-' . bin2hex(random_bytes(12)) . '.php';
        if (file_put_contents($pendingConfig, $config, LOCK_EX) !== strlen($config)) {
            throw new RuntimeException('نوشتن فایل تنظیمات کامل نشد.');
        }
        @chmod($pendingConfig, 0600);

        foreach (array_keys($schema->definitions) as $table) {
            $db->pdo->exec($schema->createSql($table));
            $created[] = $table;
        }
        $db->pdo->beginTransaction();
        installDefaults($db, $adminIds);
        $db->insert('setting_options', ['option_key' => 'site_domain', 'option_value' => getDomain()]);
        $db->insert('setting_options', ['option_key' => 'cron_token', 'option_value' => $cronToken]);
        $db->pdo->commit();
        if (!rename($pendingConfig, ROOTPATH . '/config.php')) {
            throw new RuntimeException('انتشار فایل تنظیمات ناموفق بود.');
        }
        $pendingConfig = null;
    } catch (Throwable $e) {
        if ($db && $db->pdo->inTransaction()) {
            $db->pdo->rollBack();
        }
        $remaining = [];
        foreach (array_reverse($created) as $table) {
            try {
                $db->pdo->exec('DROP TABLE ' . $schema->table($table));
            } catch (Throwable $cleanupError) {
                $remaining[] = $prefix . $table;
            }
        }
        $message = 'راه‌اندازی کامل نشد. ' . $e->getMessage();
        if ($remaining) {
            $message .= ' این جدول‌های ایجادشده در همین تلاش نیاز به بررسی دارند. ' . implode('، ', $remaining);
        }
        return $fail('', $message);
    } finally {
        if ($pendingConfig !== null && is_file($pendingConfig)) {
            @unlink($pendingConfig);
        }
        fclose($template);
    }

    $warnings = [];
    try {
        $webhook = setupWebhook($bot, $random_code);
    } catch (Throwable $e) {
        $webhook = [];
    }
    $webhookReady = !empty($webhook['ok']);
    if (!$webhookReady) {
        $warnings[] = 'وب‌هوک تلگرام تنظیم نشد' . (isset($webhook['description']) ? ' (' . $webhook['description'] . ')' : '') . '. برای تکمیل راه‌اندازی، وب‌هوک را دوباره ثبت کنید.';
    } else {
        foreach ($adminIds as $adminId) {
            try {
                $bot->sm($adminId, "ربات با موفقیت نصب شد\n/start را ارسال کنید");
            } catch (Throwable $e) {
                $warnings[] = 'ارسال پیام راه‌اندازی برای ادمین ' . $adminId . ' ناموفق بود.';
            }
        }
    }

    foreach (['config-new.php', 'installer.php'] as $file) {
        if (!@unlink(ROOTPATH . '/' . $file)) {
            $warnings[] = 'فایل ' . $file . ' حذف نشد. آن را به صورت دستی پاک کنید.';
        }
    }

    return [[], '', $warnings, $username, $cronToken, $webhookReady];
}

function installPage($view, $data = [])
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');

    $errors = $data['errors'] ?? [];
    $values = $data['values'] ?? [];
    $general = $data['general'] ?? '';
    $csrf = $data['csrf'] ?? '';
    $requirements = installRequirements();
    $blockers = installBlockers();
    $domain = getDomain();

    $field = function ($name, $label, $hint = '', $extra = []) use ($errors, $values) {
        $type = $extra['type'] ?? 'text';
        $error = $errors[$name] ?? '';
        $html = '<div class="field' . ($error ? ' has-error' : '') . '"><label for="f-' . $name . '">' . e($label) . (!empty($extra['optional']) ? ' <span class="opt">(اختیاری)</span>' : '') . '</label>';
        $html .= '<div class="control' . ($type === 'password' ? ' pwd' : '') . '"><input id="f-' . $name . '" name="' . $name . '" type="' . $type . '" dir="ltr"'
            . ' value="' . ($type === 'password' ? '' : e($values[$name] ?? '')) . '"'
            . (empty($extra['optional']) ? ' required' : '')
            . ' autocomplete="' . ($extra['autocomplete'] ?? 'off') . '" autocapitalize="off" spellcheck="false"'
            . (isset($extra['inputmode']) ? ' inputmode="' . $extra['inputmode'] . '"' : '')
            . ($error ? ' aria-invalid="true"' : '') . ' aria-describedby="h-' . $name . '">';
        if ($type === 'password') {
            $html .= '<button type="button" class="toggle" data-toggle="f-' . $name . '" aria-label="نمایش یا مخفی کردن رمز">نمایش</button>';
        }
        $html .= '</div><small id="h-' . $name . '" class="' . ($error ? 'error' : 'hint') . '">' . e($error ?: $hint) . '</small></div>';
        return $html;
    };

    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="robots" content="noindex"><title>نصب ربات</title><style>'
        . ':root{--primary:#920dbb;--focus:#337ab7;--error:#d9534f;--ok:#259337;--warn:#b7791f;--text:#1a1a1a;--muted:#6b6b6b;--line:#d6d6d6}'
        . '*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}'
        . 'body{margin:0;min-height:100vh;padding:24px 16px;color:var(--text);font-family:Tahoma,"Segoe UI",system-ui,-apple-system,sans-serif;line-height:1.7;'
        . 'background:rgb(63,94,251);background:radial-gradient(circle,rgba(63,94,251,1) 0%,rgba(252,70,107,1) 100%) fixed}'
        . '.card{max-width:600px;margin:0 auto;background:#fff;border-radius:6px;box-shadow:0 1px 3px rgba(0,0,0,.12),0 1px 2px rgba(0,0,0,.24)}'
        . '.card:focus-within{box-shadow:0 14px 28px rgba(0,0,0,.25),0 10px 10px rgba(0,0,0,.22)}'
        . '.head{padding:28px 24px 8px;text-align:center}h1{margin:0;font-size:1.5rem}.head p{margin:8px 0 0;font-size:.9rem;color:var(--muted)}.head a{color:var(--focus)}'
        . 'form,.pad{padding:8px 24px 24px}fieldset{border:0;margin:0;padding:0;min-width:0}'
        . 'legend{display:flex;align-items:center;gap:8px;padding:0;margin:22px 0 4px;font-weight:700;font-size:1.05rem}'
        . 'legend .n{display:inline-flex;width:26px;height:26px;border-radius:50%;background:var(--primary);color:#fff;font-size:.85rem;align-items:center;justify-content:center}'
        . '.field{margin-top:14px}label{display:block;font-size:.9rem;margin-bottom:4px}.opt{color:var(--muted);font-size:.8rem}'
        . '.control{position:relative}input{width:100%;height:46px;padding:8px 12px;font:inherit;font-size:16px;color:var(--text);background:#fff;border:1px solid var(--line);border-radius:6px;outline:0;transition:border-color .2s,box-shadow .2s}'
        . 'input:focus{border-color:var(--focus);box-shadow:0 0 0 3px rgba(51,122,183,.2)}'
        . '.has-error input{border-color:var(--error)}.has-error label{color:var(--error)}'
        . '.pwd input{padding-left:70px}.toggle{position:absolute;top:50%;left:6px;transform:translateY(-50%);border:0;background:transparent;color:var(--focus);font:inherit;font-size:.85rem;padding:6px 8px;cursor:pointer}'
        . 'small{display:block;margin-top:4px;font-size:.78rem}.hint{color:var(--muted)}.error{color:var(--error)}'
        . '.alert{margin:16px 0 0;padding:12px 14px;border-radius:6px;font-size:.92rem;border:1px solid;overflow-wrap:anywhere}'
        . '.alert.err{color:#8a1f1c;background:#fdf0ef;border-color:#f2c3c1}.alert.ok{color:#17602a;background:#eef9f0;border-color:#bfe3c8}.alert.warn{color:#7a5313;background:#fff8e6;border-color:#f0dba6}'
        . 'details{margin-top:16px;border:1px solid var(--line);border-radius:6px}summary{cursor:pointer;padding:12px 14px;font-weight:700;list-style:none;display:flex;align-items:center;gap:8px}'
        . 'summary::-webkit-details-marker{display:none}summary::after{content:"▾";margin-inline-start:auto;color:var(--muted)}details[open] summary::after{content:"▴"}'
        . '.req{list-style:none;margin:0;padding:0 14px 8px}.req li{display:flex;gap:10px;padding:8px 0;border-top:1px solid #eee;font-size:.88rem}'
        . '.req .t{font-weight:700}.req small{margin:0;color:var(--muted)}.req .bad .t{color:var(--error)}.req .soft .t{color:var(--warn)}.req .mark{flex:none;width:1.4em;text-align:center}'
        . '.info{margin:0;padding:0;list-style:none;font-size:.88rem}.info li{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-top:1px solid #eee}'
        . '.info li:first-child{border-top:0}.info span:first-child{color:var(--muted);flex:none}.info span:last-child{direction:ltr;text-align:left;overflow-wrap:anywhere;font-weight:700}'
        . '.btn{display:block;width:100%;margin-top:22px;padding:13px 16px;border:0;border-radius:6px;background:var(--primary);color:#fff;font:inherit;font-size:1rem;font-weight:700;text-align:center;text-decoration:none;cursor:pointer;transition:filter .2s,transform .2s}'
        . '.btn:hover,.btn:focus-visible{filter:brightness(1.15)}.btn:active{transform:translateY(1px)}.btn[disabled]{opacity:.55;cursor:not-allowed;filter:none}'
        . '.reset{display:block;margin:12px auto 0;border:0;background:transparent;color:#d00;font:inherit;font-size:.85rem;cursor:pointer}'
        . '.note{margin:18px 0 0;font-size:.82rem;color:var(--muted);text-align:center}'
        . '.done{text-align:center;padding:12px 0}.done .big{width:72px;height:72px;margin:0 auto 12px;border-radius:50%;background:var(--ok);color:#fff;display:flex;align-items:center;justify-content:center;font-size:2.2rem}'
        . '.steps{text-align:right;margin:16px 0 0;padding-inline-start:22px;font-size:.92rem}'
        . '.sec{margin:22px 0 4px;font-size:1.05rem}.cron{margin-top:12px;font-size:.88rem}.cron-extra{margin-top:16px}.cron-extra .box,.cron .box{margin:8px 0}.cron-extra p{margin:0 14px}'
        . '.box{display:flex;gap:8px;align-items:center;border:1px solid var(--line);border-radius:6px;padding:8px 10px}.box code{flex:1;min-width:0;direction:ltr;text-align:left;overflow-wrap:anywhere;font-size:.78rem}'
        . '.copy{flex:none;border:1px solid var(--line);background:#fff;border-radius:6px;padding:4px 12px;font:inherit;font-size:.8rem;cursor:pointer}'
        . '[hidden]{display:none!important}'
        . '@media(max-width:420px){body{padding:12px 8px}.head{padding:22px 16px 4px}form,.pad{padding:4px 16px 20px}h1{font-size:1.3rem}.req li{flex-direction:column;gap:0}}'
        . '</style></head><body><div class="card">'
        . '<div class="head"><h1>راه‌اندازی ربات</h1><p>برای دریافت آخرین اخبار و آپدیت‌ها عضو کانال <a href="tg://resolve?domain=SourceHK">@SourceHK</a> شوید.</p></div>';

    if ($view === 'installed') {
        echo '<div class="pad"><div class="alert ok">ربات نصب شده است. برای امنیت، فایل نصب‌کننده را از سرور پاک کنید.</div></div>';
    } elseif ($view === 'success') {
        $webhookReady = $data['webhook_ready'];
        echo '<div class="pad"><div class="done"><h2 style="margin:0">'
            . ($webhookReady ? 'ربات با موفقیت نصب شد' : 'دیتابیس آماده است. ثبت وب‌هوک لازم است.') . '</h2></div>';
        foreach ($data['warnings'] ?? [] as $warning) {
            echo '<div class="alert warn">' . e($warning) . '</div>';
        }
        $webhookUrl = 'https://' . getDomain() . '/set.php?token=' . rawurlencode($data['cron']);
        echo '<ol class="steps">'
            . ($webhookReady ? '' : '<li><a href="' . e($webhookUrl) . '">ثبت مجدد وب‌هوک</a></li>')
            . '<li>پس از ثبت وب‌هوک، در تلگرام برای ربات پیام <b>/start</b> را بفرستید.</li>'
            . '<li>کرون‌جاب‌های زیر را تنظیم کنید (بدون آن‌ها ارسال همگانی، پیگیری سفارش‌ها و بروزرسانی خودکار نرخ دلار کار نمی‌کند).</li>'
            . '<li>اگر فایل‌های نصب‌کننده و تنظیمات اولیه هنوز روی سرور هستند، آن‌ها را پاک کنید.</li></ol>';

        $cronUrls = [
            'send.php' => 'ارسال همگانی',
            'orders.php' => 'پیگیری سفارش‌ها',
            'cron.php' => 'بروزرسانی خودکار نرخ دلار و کارهای دوره‌ای',
        ];
        echo '<h3 class="sec">کرون‌جاب‌ها</h3><p class="hint">هر سه را هر یک دقیقه اجرا کنید. این توکن را بعداً هم با دستور <b>/cron_link</b> در ربات می‌بینید؛ آن را جایی منتشر نکنید.</p>';
        foreach ($cronUrls as $script => $title) {
            $url = 'https://' . getDomain() . '/' . $script . '?token=' . ($data['cron'] ?? '');
            echo '<div class="cron"><b>' . e($title) . '</b>'
                . '<div class="box"><code id="u-' . e($script) . '">' . e($url) . '</code><button type="button" class="copy" data-copy="u-' . e($script) . '">کپی</button></div></div>';
        }
        echo '<details class="cron-extra"><summary>دستور کرون برای ترمینال یا DirectAdmin</summary>'
            . '<p class="hint">در cPanel گزینه‌ی «Cron Jobs» را با زمان‌بندی <code>* * * * *</code> (هر دقیقه) انتخاب کنید و یکی از دستورها را وارد کنید.</p>';
        foreach (array_keys($cronUrls) as $script) {
            $url = 'https://' . getDomain() . '/' . $script . '?token=' . ($data['cron'] ?? '');
            echo '<div class="box"><code id="c-' . e($script) . '">* * * * * curl -fsS -m 55 -o /dev/null "' . e($url) . '"</code><button type="button" class="copy" data-copy="c-' . e($script) . '">کپی</button></div>';
        }
        echo '</details><div id="exposed" class="alert warn" hidden></div>';
        if (!empty($data['username'])) {
            echo '<a class="btn" href="https://t.me/' . e($data['username']) . '">باز کردن ربات در تلگرام</a>';
        }
        echo '<script>(function(){'
            . 'document.querySelectorAll("[data-copy]").forEach(function(b){b.addEventListener("click",function(){var t=document.getElementById(b.dataset.copy).textContent;'
            . 'function ok(){b.textContent="کپی شد";setTimeout(function(){b.textContent="کپی"},1500)}'
            . 'if(navigator.clipboard){navigator.clipboard.writeText(t).then(ok,function(){})}else{var r=document.createRange();r.selectNode(document.getElementById(b.dataset.copy));var g=getSelection();g.removeAllRanges();g.addRange(r);try{document.execCommand("copy");ok()}catch(x){}}})});'
            . 'var files=JSON.parse(atob("' . base64_encode(json_encode(['errors.log', 'temp/index.php', 'include/db.php', 'bot_file/index.php', 'config.php', 'CUSTOM.md'])) . '")),open=[];'
            . 'Promise.all(files.map(function(f){return fetch(f,{cache:"no-store"}).then(function(r){if(r.status===200){open.push(f)}}).catch(function(){})})).then(function(){'
            . 'if(open.length){var a=document.getElementById("exposed");a.hidden=false;a.textContent="بعضی فایل‌های ربات از بیرون قابل دسترسی هستند. دسترسی مستقیم به پوشه‌ی ربات را ببندید یا از پشتیبانی راهنمایی بگیرید."}});'
            . '})();</script></div>';
    } else {
        $missing = count($blockers);
        $soft = 0;
        foreach ($requirements as $row) {
            $soft += !$row[1] && !$row[2] ? 1 : 0;
        }
        echo '<form method="post" action="' . e($_SERVER['PHP_SELF']) . '" id="install-form" novalidate>'
            . '<input type="hidden" name="install" value="install"><input type="hidden" name="csrf" value="' . e($csrf) . '">';

        if ($general) {
            echo '<div class="alert err" role="alert">' . e($general) . '</div>';
        } elseif ($errors) {
            echo '<div class="alert err" role="alert">برخی فیلدها نیاز به اصلاح دارند.</div>';
        }

        echo '<fieldset><legend><span class="n">1</span>اطلاعات ربات</legend>'
            . $field('Token', 'توکن ربات', 'از @BotFather دریافت کنید.', ['autocomplete' => 'off'])
            . $field('BOT', 'آیدی ربات', 'بدون @؛ اگر خالی بماند از روی توکن ساخته می‌شود و پیشوند جدول‌ها می‌شود.', ['optional' => true])
            . $field('admin', 'آیدی عددی ادمین', 'آیدی عددی خودتان؛ از @userinfobot می‌توانید بگیرید. برای چند ادمین، آیدی‌ها را با کاما جدا کنید.')
            . $field('lic', 'لایسنس', 'برای دریافت لایسنس تیکت ارسال کنید.')
            . '</fieldset><fieldset><legend><span class="n">2</span>اطلاعات دیتابیس</legend>'
            . $field('db_name', 'نام دیتابیس')
            . $field('db_username', 'یوزر دیتابیس')
            . $field('db_password', 'رمز دیتابیس', ($errors || $general ? 'برای امنیت، رمز دوباره پر نمی‌شود؛ آن را دوباره وارد کنید. ' : '') . 'آدرس سرور دیتابیس localhost است؛ در صورت نیاز از پشتیبانی راهنمایی بگیرید.', ['type' => 'password', 'optional' => true, 'autocomplete' => 'new-password'])
            . '</fieldset><fieldset><legend><span class="n">3</span>اطلاعات سرور</legend><ul class="info">'
            . '<li><span>آدرس سورس</span><span>' . e($domain) . '</span></li>'
            . '<li><span>آدرس وب‌هوک</span><span>https://' . e($domain) . '/index.php</span></li>'
            . '<li><span>پینگ هاست تا تلگرام</span><span id="ping">در حال بررسی…</span></li></ul>'
            . '<small class="hint">برای تغییر آدرس سورس از پشتیبانی راهنمایی بگیرید.</small></fieldset>';

        echo '<details><summary>'
            . ($missing ? '❌ ' . $missing . ' پیش‌نیاز ناقص است' : ($soft ? '⚠️ پیش‌نیازها آماده است (' . $soft . ' مورد پیشنهادی)' : '✅ همه‌ی پیش‌نیازها آماده است'))
            . '</summary><ul class="req">';
        foreach ($requirements as $row) {
            $class = $row[1] ? '' : ($row[2] ? 'bad' : 'soft');
            echo '<li class="' . $class . '"><span class="mark">' . ($row[1] ? '✅' : ($row[2] ? '❌' : '⚠️')) . '</span><span><span class="t">'
                . e($row[0]) . ($row[1] || $row[2] ? '' : ' (پیشنهادی)') . '</span><br><small>' . e($row[3]) . '</small></span></li>';
        }
        echo '</ul></details>';

        echo '<button class="btn" type="submit" id="submit"' . ($blockers ? ' disabled title="پیش‌نیازهای ❌ را برطرف کنید"' : '') . '>نصب ربات</button>'
            . '<button class="reset" type="reset">پاک کردن اطلاعات</button>'
            . '<p class="note">در صورت نیاز به راهنمایی تیکت ارسال کنید. پس از نصب حتماً فایل نصب‌کننده را پاک کنید.</p></form>';

        echo '<script>(function(){'
            . 'var f=document.getElementById("install-form"),b=document.getElementById("submit");'
            . 'document.querySelectorAll("[data-toggle]").forEach(function(t){t.addEventListener("click",function(){var i=document.getElementById(t.dataset.toggle);var s=i.type==="password";i.type=s?"text":"password";t.textContent=s?"مخفی":"نمایش"})});'
            . 'var bot=document.getElementById("f-BOT");bot.addEventListener("input",function(){bot.value=bot.value.replace(/^@/,"").toLowerCase()});'
            . 'f.addEventListener("submit",function(e){var bad=null;f.querySelectorAll("input[required]").forEach(function(i){var v=i.value.trim();i.value=i.type==="password"?i.value:v;var h=document.getElementById("h-"+i.name);'
            . 'var wrap=i.closest(".field");if(!v){wrap.classList.add("has-error");i.setAttribute("aria-invalid","true");h.className="error";h.textContent="این فیلد را پر کنید.";bad=bad||i}else{wrap.classList.remove("has-error");i.removeAttribute("aria-invalid")}});'
            . 'if(bad){e.preventDefault();bad.focus();return}b.disabled=true;b.textContent="در حال نصب… لطفاً صبر کنید"});'
            . 'fetch("?ping=1",{cache:"no-store"}).then(function(r){return r.text()}).then(function(t){document.getElementById("ping").textContent=t}).catch(function(){document.getElementById("ping").textContent="نامشخص"});'
            . '})();</script>';
    }

    echo '</div></body></html>';
}

$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$installing = isset($_GET['install']) || ($isPost && isset($_POST['install']));

if (file_exists(ROOTPATH . '/config.php')) {
    installPage('installed');
    exit;
}

$csrf = $_COOKIE['installer_csrf'] ?? '';
if (!is_string($csrf) || !preg_match('/^[a-f0-9]{32}$/', $csrf)) {
    $csrf = bin2hex(random_bytes(16));
    setcookie('installer_csrf', $csrf, ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}

if (!$installing) {
    installPage('form', ['values' => ['Token' => '', 'BOT' => '', 'admin' => '', 'lic' => '', 'db_name' => '', 'db_username' => '', 'db_password' => ''], 'csrf' => $csrf]);
    exit;
}

$values = installValues();
$errors = installValidate($values);
$general = '';

if ($isPost && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
    $general = 'نشست فرم معتبر نیست. صفحه را دوباره باز کنید و فرم را پر کنید (کوکی مرورگر باید فعال باشد).';
} elseif (!$isPost && ($values['Token'] === '*TOKEN*' || $values['Token'] === '')) {
    $general = 'نصب با آدرس ?install فقط وقتی کار می‌کند که اطلاعات فایل تنظیمات اولیه پر شده باشد.';
}

if (!$general && !$errors) {
    if (installBlockers()) {
        $general = 'پیش‌نیازهای نصب کامل نیست: ' . implode(' ، ', installBlockers());
    } else {
        [$errors, $general, $warnings, $username, $cronToken, $webhookReady] = installRun($values);
        if (!$errors && !$general) {
            installPage('success', ['warnings' => $warnings, 'username' => $username, 'cron' => $cronToken, 'webhook_ready' => $webhookReady]);
            exit;
        }
    }
}

installPage('form', ['values' => $values, 'errors' => $errors, 'general' => $general, 'csrf' => $csrf]);

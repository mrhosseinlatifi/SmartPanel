<?php

function log_diagnostic_once(string $key, string $message): void
{
    static $logged = [];
    if (isset($logged[$key])) {
        return;
    }
    $logged[$key] = true;
    error_log(mb_strcut(str_replace(["\r", "\n"], ' ', $message), 0, 500, 'UTF-8'));
}

// Only the actual connection peer is used; forwarded client headers cannot prove a local request.
function webhook_request_from_same_host(array $server): bool
{
    $normalize = static function ($ip) {
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $packed = inet_pton($ip);
        return strlen($packed) === 4 ? str_repeat(chr(0), 10) . chr(255) . chr(255) . $packed : $packed;
    };

    $peer = $normalize($server['REMOTE_ADDR'] ?? null);
    if ($peer === false) {
        return false;
    }
    foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $key) {
        $local = $normalize($server[$key] ?? null);
        if ($local !== false && $peer === $local) {
            return true;
        }
    }

    // IPv4 loopback (including IPv4-mapped IPv6) and IPv6 loopback.
    return substr($peer, 0, 13) === str_repeat(chr(0), 10) . chr(255) . chr(255) . chr(127)
        || $peer === inet_pton('::1');
}

function ip_in_cidrs($ip, array $cidrs): bool
{
    $long = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? ip2long($ip) : false;
    if ($long === false) {
        return false;
    }

    foreach ($cidrs as $cidr) {
        [$range, $bits] = array_pad(explode('/', (string) $cidr, 2), 2, '32');
        $base = ip2long($range);
        $bits = (int) $bits;
        if ($base === false || $bits < 0 || $bits > 32) {
            continue;
        }
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
        if (($long & $mask) === ($base & $mask)) {
            return true;
        }
    }

    return false;
}

# money columns are DECIMAL(30,10): numbers are handled as plain decimal strings (no exponent, no float noise)

# plain decimal string of a number-like value; invalid = "0"
function num_plain($number): string
{
    if (is_int($number)) {
        return (string) $number;
    }

    if (is_float($number)) {
        if (!is_finite($number)) {
            return '0';
        }
        # a double holds ~15 digits: do not print its binary noise
        $abs = abs($number);
        $int_digits = $abs >= 1 ? (int) floor(log10($abs)) + 1 : 1;
        $s = sprintf('%.' . max(0, min(10, 15 - $int_digits)) . 'F', $number);
    } elseif (is_string($number) || is_numeric($number)) {
        $s = trim((string) $number);
        if ($s === '') {
            return '0';
        }
        if (!preg_match('/^[+-]?\d+(\.\d+)?$/', $s)) {
            if (!is_numeric($s) || !is_finite((float) $s)) {
                return '0';
            }
            return num_plain((float) $s);
        }
    } else {
        return '0';
    }

    $neg = $s[0] === '-';
    $s = ltrim($s, '+-');
    [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
    $int = ltrim($int, '0');
    $int = $int === '' ? '0' : $int;
    $frac = rtrim($frac, '0');
    $res = $int . ($frac !== '' ? '.' . $frac : '');

    return ($neg && $res !== '0') ? '-' . $res : $res;
}

# round half away from zero to $dp decimals (string math), trailing zeros removed
function num_round($number, int $dp = 10): string
{
    $s = num_plain($number);
    $neg = $s[0] === '-';
    $s = ltrim($s, '-');
    [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
    $dp = max(0, $dp);

    if (strlen($frac) > $dp) {
        $up = $frac[$dp] >= '5';
        $frac = substr($frac, 0, $dp);

        if ($up) {
            $digits = $int . $frac;
            $i = strlen($digits) - 1;
            while ($i >= 0) {
                if ($digits[$i] === '9') {
                    $digits[$i] = '0';
                    $i--;
                } else {
                    $digits[$i] = chr(ord($digits[$i]) + 1);
                    break;
                }
            }
            if ($i < 0) {
                $digits = '1' . $digits;
            }
            $int = substr($digits, 0, strlen($digits) - $dp);
            $frac = $dp > 0 ? substr($digits, -$dp) : '';
        }
    }

    $int = ltrim($int, '0');
    $int = $int === '' ? '0' : $int;
    $frac = rtrim($frac, '0');
    $res = $int . ($frac !== '' ? '.' . $frac : '');

    return ($neg && $res !== '0') ? '-' . $res : $res;
}

# value for DB / JSON / math: max 10 decimals (the DB scale)
function num_db($number): string
{
    return num_round($number, 10);
}

function num_calc($number): float
{
    return (float) num_round($number, 10);
}

// Telegram strips boundary whitespace from reply-button text. Preserve spacing within a name.
function trim_catalog_name($name): string
{
    if (!is_scalar($name)) {
        return '';
    }
    return preg_replace('/\A[\p{Z}\s\x{0085}\x{200B}\x{200C}\x{FEFF}]+|[\p{Z}\s\x{0085}\x{200B}\x{200C}\x{FEFF}]+\z/u', '', (string) $name) ?? '';
}

function catalog_name($name, ?int $limit = null): string
{
    $name = trim_catalog_name(is_scalar($name) ? strip_tags((string) $name) : '');
    return $limit === null ? $name : trim_catalog_name(mb_substr($name, 0, $limit));
}

function catalog_display_name($encoded): string
{
    return trim_catalog_name(json_decode((string) $encoded));
}

# user input => plain positive decimal string or null (persian/arabic digits accepted)
function parse_amount($text, bool $allow_decimal = true): ?string
{
    if (!is_scalar($text) || is_bool($text)) {
        return null;
    }

    $s = trim((string) $text);
    $s = strtr($s, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '٫' => '.', '٬' => ',', '،' => ',',
    ]);

    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
        $s = str_replace(',', '', $s);
    }

    if (!preg_match('/^\d{1,20}(\.\d{1,10})?$/', $s)) {
        return null;
    }

    $res = num_plain($s);
    if (!$allow_decimal && strpos($res, '.') !== false) {
        return null;
    }

    return $res;
}

# display format: rounds to number_float decimals, trims zeros; a non-zero value that would show as 0 keeps its first digits
function nformat($number, $number_float = null, $decimal = '.', $thousands = ',')
{
    static $panel_dp = null;
    if ($number_float === null) {
        $panel_dp ??= get_option('number_float', 0);
    }
    $dp = $number_float ?? $panel_dp;
    $dp = min(10, max(0, (int) $dp));

    $exact = num_round($number, 10);
    $result = num_round($exact, $dp);

    if ($dp < 10 && $result === '0' && $exact !== '0') {
        $frac = explode('.', ltrim($exact, '-'), 2)[1] ?? '';
        $result = num_round($exact, min(10, strspn($frac, '0') + 2));
    }

    $neg = $result[0] === '-';
    [$integer, $fraction] = array_pad(explode('.', ltrim($result, '-'), 2), 2, '');

    if ($thousands !== '') {
        $integer = preg_replace('/\B(?=(\d{3})+(?!\d))/', $thousands, $integer);
    }

    return ($neg ? '-' : '') . $integer . ($fraction !== '' ? $decimal . $fraction : '');
}

function js($text)
{
    return json_encode($text);
}

function removeWhiteSpace($text)
{
    if (!is_string($text)) {
        $text = is_scalar($text) ? (string) $text : '';
    }

    if (empty($text)) {
        return $text;
    }

    $text = json_encode($text);
    $text = str_replace('\u00a0', '', $text);
    $text = json_decode($text, true);
    return trim(strip_tags($text));
}

# client address: REMOTE_ADDR, or the forwarded header when the request comes from a trusted proxy
# (local/private address, Cloudflare, or the ranges listed in TRUSTED_PROXIES in config.php)
function getip()
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    $trusted = array_merge(
        ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'],
        ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22'],
        defined('TRUSTED_PROXIES') ? (array) TRUSTED_PROXIES : []
    );

    if (ip_in_cidrs($remote, $trusted)) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_AR_REAL_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
            if (!empty($_SERVER[$header])) {
                $forwarded = trim(explode(',', $_SERVER[$header])[0]);
                if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
                    return $forwarded;
                }
            }
        }
    }

    return $remote;
}

function ip_info($ip, $type = 2)
{
    if ($type == 1) {
        $c = curl_init();
        curl_setopt($c, CURLOPT_URL, "http://ip-api.com/csv/" . $ip . "");
        curl_setopt($c, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($c, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYPEER, 0);
        $exec = curl_exec($c);
        curl_close($c);
        $exp    = explode(",", $exec);
        $pais   = $exp[1];
        return $pais;
    } elseif ($type == 2) {
        $c = curl_init();
        curl_setopt($c, CURLOPT_URL, "https://api.country.is/" . $ip . "");
        curl_setopt($c, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($c, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($c, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($c, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($c, CURLOPT_TIMEOUT, 8);
        $exec = curl_exec($c);
        curl_close($c);
        $decode = json_decode((string) $exec, 1);
        $country = is_array($decode) ? ($decode['country'] ?? '') : '';
        return $country === 'IR' ? 'iran' : $country;
    }
}

function curl_get($url)
{
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);

    $resp = curl_exec($curl);
    $e = curl_error($curl);
    curl_close($curl);
    if ($e) {
        error_log(media_text('diagnostics.curl_get_failed', ['url' => $url, 'error' => $e]));
        return false;
    } else {
        return $resp;
    }
}

function curl_post($url, $data = [], $headers = array("Content-Type: application/json"))
{
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_TIMEOUT, 30);

    $headers = $headers;

    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

    $data = json_encode($data);

    curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

    $resp = curl_exec($curl);
    $e = curl_error($curl);
    curl_close($curl);
    if ($e) {
        error_log(media_text('diagnostics.curl_post_failed', ['url' => $url, 'error' => $e]));
        return false;
    } else {
        return $resp;
    }
}

function redirect($url)
{
    if (!headers_sent()) {
        header("Location: $url");
    } else {
        echo "<script type='text/javascript'>window.location.href='$url'</script>";
        echo "<noscript><meta http-equiv='refresh' content='0;url=$url'/></noscript>";
    }
    exit;
}

function round_up($float, $step = 500, $dec = 0)
{
    if (!is_numeric($float) || !is_numeric($step) || $step == 0) {
        return $float;
    }

    $float = num_calc($float);
    $step = num_calc($step);

    # round first: float noise must not add a step (50000.00000000001 / 500)
    if ($step > 0) {
        return num_calc(ceil(round($float / $step, 8)) * $step);
    }

    return num_calc(floor(round($float / abs($step), 8)) * abs($step));
}

function random_code($r = 8)
{
    $alf = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890";
    $key = "";
    for ($i = 0; $i < $r; $i++) {
        $key .= $alf[random_int(0, strlen($alf) - 1)];
    }
    return $key;
}

function text_starts_with(?string $text, string $needle): bool
{
    if (empty($needle) || empty($text)) {
        return false;
    }
    return str_starts_with($text, $needle);
}

function text_contains(?string $text, string $needle): bool
{
    if (empty($needle) || empty($text)) {
        return false;
    }
    return strpos($text, $needle) !== false;
}

function flattenArray($array)
{
    $result = [];
    foreach ($array as $k => $item) {
        if (is_array($item)) {
            $result = array_merge($result, flattenArray($item));
        } else {
            $result[] = $item;
        }
    }
    return $result;
}

# admin date input: jalali "1405/08/05 14:30" in Tehran time (time optional) => timestamp; null = wrong format
function parse_jdatetime($text, bool $end_of_day = false): ?int
{
    $s = trim((string)convertnumber((string)$text));
    if (!preg_match('~^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})(?:\s+(\d{1,2}):(\d{1,2}))?$~', $s, $m)) {
        return null;
    }
    [$jy, $jm, $jd] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    if (!jcheckdate($jm, $jd, $jy)) {
        return null;
    }
    if (isset($m[4]) && $m[4] !== '') {
        [$h, $i, $sec] = [(int)$m[4], (int)$m[5], 0];
        if ($h > 23 || $i > 59) {
            return null;
        }
    } else {
        [$h, $i, $sec] = $end_of_day ? [23, 59, 59] : [0, 0, 0];
    }

    # jdate() shows times shifted by DIFF_TIME (server time offset), so the typed time is taken back by it
    $offset = defined('DIFF_TIME') ? (int) DIFF_TIME : 0;
    return (int)jmktime($h, $i, $sec, $jm, $jd, $jy) - $offset;
}

function convertnumber($input, bool $keep_string = false)
{
    if (empty($input)) {
        return $input;
    }

    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $num = range(0, 9);

    if (strpos($input, "\n") !== false) {
        $lines = explode("\n", $input);
        $result = [];
        foreach ($lines as $line) {
            $result[] = preg_replace_callback('/[۰-۹٠-٩0-9]+/', function ($matches) use ($persian, $arabic, $num) {
                $number = $matches[0];
                $number = str_replace($persian, $num, $number);
                $number = str_replace($arabic, $num, $number);
                return $number;
            }, $line);
        }
        return implode("\n", $result);
    }

    if (!$keep_string && preg_match('/^[۰-۹٠-٩0-9]+$/', $input)) {
        $output = str_replace($persian, $num, $input);
        $output = str_replace($arabic, $num, $output);
        return (int)$output;
    }

    return preg_replace_callback('/[۰-۹٠-٩0-9]+/', function ($matches) use ($persian, $arabic, $num) {
        $number = $matches[0];
        $number = str_replace($persian, $num, $number);
        $number = str_replace($arabic, $num, $number);
        return $number;
    }, $input);
}

function row_chunk($array = [], $sizes = [])
{
    $result = [];
    $index = 0;

    $array = array_merge(...$array);

    while ($index < count($array)) {
        foreach ($sizes as $size) {
            $result[] = array_slice($array, $index, $size);
            $index += $size;
            if ($index >= count($array)) break;
        }
    }

    return $result;
}

function escapeHtml($text)
{
    return str_replace(['&', '>', '<'], ['&amp;', '&gt;', '&lt;'], $text);
}

# ---- profit and sales report, daily activity of users, admin log ----

# Iran has no daylight saving time: the local day number is floor((time + 3.5 hours) / 1 day)
function day_index($ts = null): int
{
    return (int) floor((($ts ?? time()) + 12600) / 86400);
}

function day_start(int $index): int
{
    return $index * 86400 - 12600;
}

# ---- the address of the running script comes from the visitor's request: only plain characters are kept ----

function safe_host(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));

    return preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/', $host) ? $host : '';
}

function current_site_domain(): string
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
    $path = preg_replace('#[^A-Za-z0-9_\-./]#', '', $path);

    return safe_host() . rtrim(str_replace('\\', '/', dirname($path)), '/');
}

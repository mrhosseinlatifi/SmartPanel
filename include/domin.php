<?php
// Manual values, only when needed (empty = use the domain saved by set.php / the installer)
$domin_manual = '';    // domain + folder for all links, e.g. example.com/bot
$domin_ir_manual = ''; // domain + folder for Iranian gateway links, empty = same as above

// Domain + project folder (example.com/bot), taken from the project path so every entry script gets the same value
function domin()
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $host = preg_replace('/^https?:\/\//', '', $host);
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/', $host)) {
        $host = '';
    }

    $root = realpath(dirname(__DIR__));
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $name = $_SERVER['SCRIPT_NAME'] ?? '';

    if ($root && $script && $name !== '' && strpos($script, $root . DIRECTORY_SEPARATOR) === 0) {
        $rel = str_replace('\\', '/', substr($script, strlen($root) + 1));
        $depth = substr_count($rel, '/');

        $parts = array_values(array_filter(explode('/', dirname($name)), function ($p) {
            return $p !== '' && $p !== '.';
        }));

        if (count($parts) >= $depth) {
            $parts = array_slice($parts, 0, count($parts) - $depth);
            return $host . ($parts ? '/' . implode('/', $parts) : '');
        }
    }

    $url = $host . ($_SERVER['REQUEST_URI'] ?? '');
    $url = preg_replace('/^https?:\/\//', '', $url);
    $url = preg_replace('/\?.*$/', '', $url);

    return dirname(dirname($url));
}

// order: manual value, domain saved when the webhook was set, detected address
$domin_saved = isset($db) ? trim(preg_replace('#^https?://#', '', trim((string) get_option('site_domain', ''))), '/') : '';
@$domin = $domin_manual !== '' ? $domin_manual : ($domin_saved !== '' ? $domin_saved : domin());
@$dominIR = $domin_ir_manual !== '' ? $domin_ir_manual : $domin;
define('domin', $domin);

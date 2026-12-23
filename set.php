<?php
require_once 'config.php';
require_once ROOTPATH . '/bot_file/function/function_tel.php';
require_once ROOTPATH . '/include/hkbot.php';
require_once ROOTPATH . '/include/db.php';
require_once ROOTPATH . '/media/index.php';

# the webhook of the bot is changed here: only with the token of the cron links (/cron_link)
check_cron_token();

function getDomain(): string
{
    return current_site_domain();
}

if (safe_host() === '') {
    http_response_code(400);
    exit(media_text('admin.invalid_host'));
}

$ip = filter_var($_GET['ip'] ?? '', FILTER_VALIDATE_IP) ?: ($_SERVER['SERVER_ADDR'] ?? '');
$randomLength = rand(32, 64);
$randomCode = random_code($randomLength);
$hashedCode = md5($randomCode);
$webhookUrl = 'https://' . getDomain() . '/index.php';

$bot = new hkbot(Token);
$response = $bot->bot('setwebhook', [
    'url' => $webhookUrl,
    'drop_pending_updates' => true,
    'secret_token' => $randomCode,
    'ip_address' => $ip,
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

if ($response['ok']) {
    $configContent = file_get_contents(ROOTPATH . '/config.php');
    $updatedConfig = str_replace(sec_code, $hashedCode, $configContent);
    file_put_contents(ROOTPATH . '/config.php', $updatedConfig);

    update_option('site_domain', getDomain());

    $bot->sm(admins[0], (new media)->atext('webhook_ok'));
    echo media_text('common.ok');
} else {
    http_response_code(448);
    echo json_encode($response);
}

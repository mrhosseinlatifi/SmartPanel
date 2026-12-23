<?php
require_once __DIR__ . '/user/keyboard.php';
require_once __DIR__ . '/user/index.php';
require_once __DIR__ . '/user/admin_text.php';
class media
{
    use user_keyboard;
    use user_text;
    use admin_user_text;
}

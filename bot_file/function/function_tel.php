<?php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db_functions.php';
require_once __DIR__ . '/finance.php';
require_once __DIR__ . '/shop.php';
require_once __DIR__ . '/custom.php';
require_once dirname(__DIR__, 2) . '/include/sms.php';
require_once dirname(__DIR__, 2) . '/include/usd_rate.php';

if (defined('ROOTPATH') && (int) @filesize(ROOTPATH . '/errors.log') > 5 * 1024 * 1024) {
    @file_put_contents(ROOTPATH . '/errors.log', media_text('diagnostics.error_log_rotated', ['date' => date('Y-m-d H:i:s')]), LOCK_EX);
}

function sendlog($text, $keyboard = null, $force = false)
{
    global $bot, $fid;

    $bot->sm($fid, $text, $keyboard);

    return true;
}


function sm_user($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function sm_channel($channel, $text, $keyboard = null): array
{
    global $bot, $media;

    [$content, $markup] = media_build($media, 'atext', 'akeys', $text, $keyboard);
    return send_channel_notice($channel, fn ($target) => $bot->sm($target, $content, $markup));
}

// Only current admins receive private copies. Configured owners have access to every section.
function channel_notice_admins(?string $channel = null): array
{
    global $db;

    $permission = match ($channel) {
        'channel_order_api', 'channel_order_noapi' => ['sub', 'ch_order'],
        'channel_payment_offline' => ['sub', 'verifyreceipt'],
        'channel_gift_transaction' => ['sub', 'payout'],
        'channel_support' => ['sub', 'support'],
        'channel_kyc' => ['sub', 'card'],
        'channel_transaction' => ['main', 'payments'],
        default => null,
    };
    $owners = array_map('strval', admins);
    $ids = [];
    foreach ($db->select('admins', ['user_id', 'access']) ?: [] as $admin) {
        $id = (string) $admin['user_id'];
        if (!ctype_digit($id) || $id === '0') {
            continue;
        }
        $access = json_decode($admin['access'] ?? '', true);
        if ($channel === null || in_array($id, $owners, true)
            || ($permission !== null && !empty($access[$permission[0]][$permission[1]]))) {
            $ids[] = $id;
        }
    }
    return $ids;
}

function send_channel_notice(string $channel, callable $send, ?string $fallback_section = null): array
{
    global $bot;

    $target = (string) get_option($channel, 0);
    if (channel_is_custom($target)) {
        $response = $send($target);
        if (empty($response['ok']) && in_array($channel, ['channel_order_api', 'channel_order_noapi'], true)) {
            sleep(max(1, min(5, (int) ($response['retry_after'] ?? 1))));
            $response = $send($target);
        }
        if (!empty($response['ok'])) {
            return [$target => $response];
        }
        if (topic_is_gone($response, $target)) {
            topic_deleted_alert($channel, $target);
        } else {
            $label = admin_label('channel_menu')[$channel] ?? $channel;
            $warning = media_admin_instance()->atext('channel_access_error', $label);
            foreach (channel_notice_admins() as $id) {
                $bot->sm($id, $warning);
            }
        }
    }

    $delivered = [];
    foreach (channel_notice_admins($fallback_section ?? $channel) as $id) {
        $response = $send($id);
        if (!empty($response['ok'])) {
            $delivered[$id] = $response;
        }
    }
    return $delivered;
}

function notice_message_refs(array $responses): array
{
    $refs = [];
    foreach ($responses as $target => $response) {
        [$target_chat] = chat_target($target);
        $chat = $response['result']['chat']['id'] ?? $target_chat;
        $message = (int) ($response['result']['message_id'] ?? 0);
        if (is_numeric($chat) && $message > 0) {
            $refs[$chat . ':' . $message] = ['chat' => (string) $chat, 'message' => $message];
        }
    }
    return $refs;
}

function edt_channel($channel, $text, $keyboard = null)
{
    global $bot, $cid, $media, $settings, $message_id;

    $recipient_id = $cid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }

    $textContent = $media->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_text($recipient_id, $message_id, $textContent, $keyboardContent);
}

function edk_channel($channel, $keyboard)
{
    global $bot, $cid, $media, $settings, $message_id;

    $recipient_id = $cid;

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function edt_user($text, $keyboard = null, $id = null, $msg_id = null)
{
    global $bot, $fid, $media, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    $msg_id = isset($msg_id) ? $msg_id : $message_id;

    return $bot->edit_text($recipient_id, $msg_id, $textContent, $keyboardContent);
}

function edk_user($keyboard, $id = null)
{
    global $bot, $fid, $media, $message_id;

    $recipient_id = isset($id) ? $id : $fid;

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->keys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function alert_user($text, $showalert = false)
{
    global $bot, $call_back_id, $media;

    $type_text = $text[0];
    if ($type_text == 'none') {
        return $bot->alert($call_back_id);
    }
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->text($type_text, $ar_t);

    return $bot->alert($call_back_id, $textContent, $showalert);
}


function sm_to_user($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media->atext($type_text, $ar_t);

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }
    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function sm_admin($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media_admin;

    $recipient_id = isset($id) ? $id : $fid;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }

    $textContent = $media_admin->atext($type_text, $ar_t);

    if (!isset($keyboard) && ($shortcut = admin_error_shortcut($type_text))) {
        $keyboard = ['goto_kb', $shortcut];
    }

    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media_admin->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    return $bot->sm($recipient_id, $textContent, $keyboardContent);
}

function media_build($m, string $text_method, string $key_method, array $text, ?array $keyboard): array
{
    $type_text = $text[0];
    unset($text[0]);
    $args = isset($text[2]) ? array_values($text) : ($text[1] ?? null);
    $textContent = $m->$text_method($type_text, $args);

    $keyboardContent = null;
    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        $args = isset($keyboard[2]) ? array_values($keyboard) : ($keyboard[1] ?? null);
        $keyboardContent = $m->$key_method($type_key, $args);
    }

    return [$textContent, $keyboardContent];
}

# rich messages: same arguments as sm_user / edt_user / sm_admin / edt_admin, for texts written as rich HTML
function rich_to_plain($html)
{
    $html = preg_replace_callback('~<tr[^>]*>(.*?)</tr>~s', function ($row) {
        preg_match_all('~<td[^>]*>(.*?)</td>~s', $row[1], $cells);
        $cells = array_map(function ($cell) {
            return trim(strip_tags(preg_replace('~<br\s*/?>~i', ' ', $cell)));
        }, $cells[1]);
        return (count($cells) === 2 ? implode(' : ', $cells) : implode(' ', $cells)) . "\n";
    }, (string) $html);
    $html = preg_replace('~</(h[1-6]|p|footer|table)>|<hr\s*/?>|<br\s*/?>~i', "\n", $html);

    return trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
}

function edit_rich_or_plain($id, $message_id, $textContent, $keyboardContent)
{
    global $bot;

    $response = $bot->edit_rich($id, $message_id, $textContent, $keyboardContent);
    // Telegram also uses an error response when the rich message already matches.
    if (!empty($response['ok']) || str_contains((string) ($response['desc'] ?? ''), 'message is not modified')) {
        return $response;
    }
    return $bot->edit_text($id, $message_id, escapeHtml(rich_to_plain($textContent)), $keyboardContent);
}

function sm_rich_user($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media;

    [$textContent, $keyboardContent] = media_build($media, 'text', 'keys', $text, $keyboard);
    $response = $bot->send_rich($id ?? $fid, $textContent, $keyboardContent);
    return empty($response['ok']) ? $bot->sm($id ?? $fid, escapeHtml(rich_to_plain($textContent)), $keyboardContent) : $response;
}

function edt_rich_user($text, $keyboard = null, $id = null, $msg_id = null)
{
    global $fid, $media, $message_id;

    [$textContent, $keyboardContent] = media_build($media, 'text', 'keys', $text, $keyboard);
    return edit_rich_or_plain($id ?? $fid, $msg_id ?? $message_id, $textContent, $keyboardContent);
}

function sm_rich_admin($text, $keyboard = null, $id = null)
{
    global $bot, $fid, $media_admin;

    [$textContent, $keyboardContent] = media_build($media_admin, 'atext', 'akeys', $text, $keyboard);
    $response = $bot->send_rich($id ?? $fid, $textContent, $keyboardContent);
    return empty($response['ok']) ? $bot->sm($id ?? $fid, escapeHtml(rich_to_plain($textContent)), $keyboardContent) : $response;
}

function edt_rich_admin($text, $keyboard = null, $megid = null, $id = null)
{
    global $fid, $media_admin, $message_id;

    $message_id = $megid ?? $message_id;
    [$textContent, $keyboardContent] = media_build($media_admin, 'atext', 'akeys', $text, $keyboard);
    return edit_rich_or_plain($id ?? $fid, $message_id, $textContent, $keyboardContent);
}

function edt_admin($text, $keyboard = null, $megid = null, $id = null)
{
    global $bot, $fid, $media_admin, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $message_id = isset($megid) ? $megid : $message_id;
    $type_text = $text[0];
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media_admin->atext($type_text, $ar_t);
    if (isset($keyboard)) {
        $type_key = $keyboard[0];
        unset($keyboard[0]);
        if (isset($keyboard[2])) {
            $ar_k[] = $keyboard;
            $ar_k = array_merge(...$ar_k);
        } else {
            if (isset($keyboard[1])) {
                $ar_k = $keyboard[1];
            } else {
                $ar_k = null;
            }
        }

        $keyboardContent = $media_admin->akeys($type_key, $ar_k);
    } else {
        $keyboardContent = null;
    }

    return $bot->edit_text($recipient_id, $message_id, $textContent, $keyboardContent);
}

function edk_admin($keyboard, $megid = null, $id = null)
{
    global $bot, $fid, $media_admin, $message_id;

    $recipient_id = isset($id) ? $id : $fid;
    $message_id = isset($megid) ? $megid : $message_id;

    $type_key = $keyboard[0];
    unset($keyboard[0]);
    if (isset($keyboard[2])) {
        $ar_k[] = $keyboard;
        $ar_k = array_merge(...$ar_k);
    } else {
        if (isset($keyboard[1])) {
            $ar_k = $keyboard[1];
        } else {
            $ar_k = null;
        }
    }

    $keyboardContent = $media_admin->akeys($type_key, $ar_k);

    return $bot->edit_keyboard($recipient_id, $message_id, $keyboardContent);
}

function render_rate_panel($msgid = null)
{
    $usd_rate   = get_option('usd_rate', 0);
    $usd_auto   = get_option('usd_rate_mode', 'manual') === 'auto' ? 1 : 0;
    $interval   = (int) get_option('usd_rate_interval', 60);
    $last       = (int) get_option('usd_rate_last_update', 0);
    $starz      = get_option('starz_rate', 0);
    $auto_starz = (int) get_option('auto_starz_rate', 0);
    $starz_usd  = get_option('starz_rate_usd', 0);

    $text_args = ['rate_panel_1', $usd_rate, $usd_auto, $interval, $last, $starz, $auto_starz, $starz_usd];
    $kb_args   = ['rate_panel', $usd_auto, $interval, $auto_starz];

    if ($msgid === null) {
        return sm_admin($text_args, $kb_args);
    }
    return edt_admin($text_args, $kb_args, $msgid);
}

function alert_admin($text, $force = false)
{
    global $call_back_id, $bot, $media_admin;

    $type_text = $text[0];
    if ($type_text == 'none') {
        return $bot->alert($call_back_id);
    }
    unset($text[0]);

    if (isset($text[2])) {
        $ar_t[] = $text;
        $ar_t = array_merge(...$ar_t);
    } else {
        if (isset($text[1])) {
            $ar_t = $text[1];
        } else {
            $ar_t = null;
        }
    }
    $textContent = $media_admin->atext($type_text, $ar_t);

    return $bot->alert($call_back_id, $textContent, $force);
}

function sendallmsg($id, array $data): string
{
    global $bot;
    if (!in_array($data['step'], ['sendall', 'fwd'], true)) {
        return 'sendall_unknown_step';
    }

    $info = broadcast_job_info($data);
    if ($info === null) {
        return 'sendall_invalid_info';
    }

    [$method, $params] = broadcast_message_call($data['step'], $info, $id);
    $response = $bot->bot($method, $params);
    return empty($response['ok']) ? 'sendall_preview_failed' : 'sendall_preview_sent';
}

function broadcast_filter_options(): array
{
    return admin_label('broadcast_audience');
}

function broadcast_audience_label(array $audience): string
{
    if (in_array($audience['purchase'] ?? '', ['buyers', 'one', 'none'], true)) {
        return media_text('admin.broadcast_saved_audience');
    }

    $labels = [];
    foreach (broadcast_filter_options() as $filter => $options) {
        $selection = $audience[$filter] ?? 'any';
        if ($selection !== 'any' && isset($options[$selection])) {
            $labels[] = $options[$selection];
        }
    }

    return $labels ? implode(' + ', $labels) : media_text('admin.broadcast_all_available');
}

function broadcast_filter_condition(string $filter, string $value, int $as_of, array &$params): ?string
{
    // Keep recipients of queued broadcasts created with the former purchase filter.
    if ($filter === 'purchase') {
        $orders = "FROM <orders> AS o WHERE o.user_id = u.user_id AND o.status NOT IN ('canceled', 'error', 'send_failed', 'needs_review', 'unknown', 'unknow')";
        return match ($value) {
            'buyers' => "EXISTS (SELECT 1 $orders)",
            'one' => "(SELECT COUNT(*) $orders) = 1",
            'none' => "NOT EXISTS (SELECT 1 $orders)",
            default => null,
        };
    }

    if ($value === 'month') {
        $tehran = new DateTimeZone('Asia/Tehran');
        $now = (new DateTimeImmutable('@' . $as_of))->setTimezone($tehran);
        [$year, $month] = gregorian_to_jalali((int) $now->format('Y'), (int) $now->format('n'), (int) $now->format('j'));
        [$year, $month, $day] = jalali_to_gregorian($year, $month, 1);
        $since = (new DateTimeImmutable("$year-$month-$day", $tehran))->getTimestamp();
    } elseif ($value === 'week' || $value === 'inactive') {
        $since = $as_of - ($value === 'week' ? 7 : 30) * 86400;
    } else {
        return null;
    }

    // The anti-spam timer can be negative, and a first /start can have last_msg = 0.
    $recent = ":{$value}_recent";
    $spam = ":{$value}_spam";
    $joined = ":{$value}_joined";
    $params += [$recent => $since, $spam => -$since, $joined => $since];

    return $value === 'inactive'
        ? "(u.last_msg < $recent AND u.last_msg > $spam AND u.join_date < $joined)"
        : "(u.last_msg >= $recent OR u.last_msg <= $spam OR u.join_date >= $joined)";
}

function broadcast_recipient_query(array $audience, ?int $after = null, ?int $limit = null, int $offset = 0): PDOStatement
{
    global $db;

    $as_of = (int) ($audience['as_of'] ?? time());
    $where = ['u.block = 0 AND u.block_bot = 0'];
    $params = [];

    if (isset($audience['as_of'])) {
        $where[] = 'u.join_date <= :as_of';
        $params[':as_of'] = $as_of;
    }
    if ($after !== null) {
        $where[] = 'u.user_id > :after';
        $params[':after'] = $after;
    }
    foreach (['activity', 'purchase'] as $filter) {
        $condition = broadcast_filter_condition($filter, $audience[$filter] ?? 'any', $as_of, $params);
        if ($condition !== null) {
            $where[] = $condition;
        }
    }

    $columns = $limit === null ? 'COUNT(*)' : 'u.user_id';
    $sql = "SELECT $columns FROM <users_information> AS u WHERE " . implode(' AND ', $where);
    if ($limit !== null) {
        $sql .= " ORDER BY u.user_id LIMIT $limit OFFSET $offset";
    }

    return $db->query($sql, $params);
}

function broadcast_audience_counts(int $as_of): array
{
    global $db;

    $params = [':as_of' => $as_of];
    $available = 'u.block = 0 AND u.block_bot = 0';
    $columns = [
        "COUNT(CASE WHEN $available THEN 1 END) AS total",
        'COUNT(CASE WHEN u.block_bot = 1 THEN 1 END) AS blocked_bot',
    ];
    foreach (broadcast_filter_options() as $filter => $options) {
        foreach (array_keys($options) as $value) {
            $condition = broadcast_filter_condition($filter, $value, $as_of, $params);
            if ($condition !== null) {
                $columns[] = "COUNT(CASE WHEN $available AND ($condition) THEN 1 END) AS {$filter}_{$value}";
            }
        }
    }

    $columns = implode(', ', $columns);
    return $db->query(
        "SELECT $columns FROM <users_information> AS u WHERE u.join_date <= :as_of",
        $params
    )->fetch(PDO::FETCH_ASSOC);
}

function broadcast_content(array $message, string $field): array
{
    $raw = (string) ($message[$field] ?? '');
    $entities_field = $field === 'caption' ? 'caption_entities' : 'entities';
    $entities = $message[$entities_field] ?? [];
    $candidate = $raw;
    if ($entities && strpbrk($raw, '<&') !== false) {
        // Mark native code and preformatted text as literal while looking for typed HTML.
        $utf16 = mb_convert_encoding($raw, 'UTF-16LE', 'UTF-8');
        foreach ($entities as $entity) {
            if (in_array($entity['type'], ['code', 'pre'], true)) {
                $utf16 = substr_replace($utf16, str_repeat(" \0", $entity['length']), $entity['offset'] * 2, $entity['length'] * 2);
            }
        }
        $candidate = mb_convert_encoding($utf16, 'UTF-8', 'UTF-16LE');
    }
    if (preg_match(telegram_html_tag_pattern(), $candidate) || preg_match('/&(?:lt|gt|amp|quot|#\d+|#x[0-9a-fA-F]+);/', $candidate)) {
        return [$field => telegram_html(entities_to_html($raw, $entities), true), 'parse_mode' => 'HTML'];
    }

    return $entities ? [$field => $raw, $entities_field => $entities] : [$field => $raw];
}

function broadcast_job_info(array $job): ?array
{
    $info = json_decode($job['info'] ?? '', true);
    if (!is_array($info) || !is_array($info['audience'] ?? []) || !is_array($info['delivery_retries'] ?? [])) {
        return null;
    }

    if ($job['step'] === 'fwd') {
        $ids = $info['message_ids'] ?? [$info['msgid'] ?? null];
        return isset($info['from_chat']) && is_array($ids) && $ids && !in_array(null, $ids, true) ? $info : null;
    }

    $send = $info['send'] ?? null;
    if ($job['step'] !== 'sendall' || !is_string($send) || $send === '' || !is_array($info['content'] ?? [])) {
        return null;
    }
    $valid = match ($send) {
        'sm' => isset($info['content']['text']) || isset($info['text']),
        'sendmediagroup' => is_array($info['files'] ?? null) && !empty($info['files']),
        default => isset($info['type_file'], $info['file_id']),
    };
    return $valid ? $info : null;
}

function encode_broadcast_info(array $info): string
{
    return json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function broadcast_retry_capacity(array $info): int
{
    unset($info['delivery_retries'], $info['selection_complete'], $info['last_user_id'], $info['attempted']);
    // jobs.info is TEXT. Leave room for progress fields and 64 bytes per pending recipient.
    return max(0, intdiv(65535 - strlen(encode_broadcast_info($info)) - 128, 64));
}

function broadcast_message_call(string $step, array $info, $user): array
{
    $params = ['chat_id' => $user];

    if ($step === 'fwd') {
        $message_ids = $info['message_ids'] ?? [$info['msgid']];
        sort($message_ids);
        $params['from_chat_id'] = $info['from_chat'];
        if (count($message_ids) > 1) {
            $params['message_ids'] = json_encode($message_ids);
            return ['forwardMessages', $params];
        }
        $params['message_id'] = $message_ids[0];
        return ['forwardmessage', $params];
    }

    if ($info['send'] === 'sendmediagroup') {
        $media = [];
        $has_formatted_captions = (bool) array_column($info['files'], 'content');
        foreach ($info['files'] as $i => $file) {
            $caption = $file['content'] ?? [];
            if (!$has_formatted_captions && $i === 0 && isset($info['caption'])) {
                $caption = ['caption' => $info['caption']];
            } elseif ($has_formatted_captions && !$caption && isset($file['caption'])) {
                $caption = ['caption' => $file['caption']];
            }
            $media[] = ['type' => 'photo', 'media' => $file['file_id']] + $caption;
        }
        return ['sendMediaGroup', $params + ['media' => json_encode($media)]];
    }

    $content = $info['content'] ?? ($info['send'] === 'sm'
        ? ['text' => $info['text'], 'parse_mode' => 'HTML']
        : ['caption' => $info['caption'] ?? '']);
    foreach (['entities', 'caption_entities'] as $field) {
        if (isset($content[$field])) {
            $content[$field] = json_encode($content[$field]);
        }
    }
    if ($info['send'] === 'sm') {
        return ['sendMessage', $params + $content + ['disable_web_page_preview' => true]];
    }

    return [$info['send'], $params + [$info['type_file'] => $info['file_id']] + $content];
}

function show_broadcast_panel()
{
    global $db;

    admin_data(['step' => 'sendall', 'data' => 'none']);
    sm_admin(['sendall_1', $db->has('jobs', ['step[!]' => 'none'])], ['send_panel']);
}

function show_broadcast_audience(array $draft, $message_id = null)
{
    $audience = $draft['audience'];
    $count = isset(broadcast_filter_options()['activity'][$audience['activity'] ?? ''])
        ? (int) broadcast_recipient_query($audience)->fetchColumn() : null;
    $text = ['sendall_audience', [$draft['mode'], $count]];
    $keyboard = ['sendall_audience_kb', $audience];

    return $message_id === null ? sm_admin($text, $keyboard) : edt_admin($text, $keyboard, $message_id);
}

function show_admin_stats_summary(bool $edit = false): void
{
    global $db;

    $stats = [
        'stats',
        number_format($db->count('users_information')),
        number_format($db->count('orders')),
        nformat(max(0, $db->sum('users_information', 'balance') ?? 0), null, '.', ','),
        nformat(get_option('usd_rate', 0), null, '.', ','),
    ];
    if ($edit) {
        edt_rich_admin($stats, ['more_stats', 0]);
    } else {
        sm_rich_admin($stats, ['more_stats', 0]);
    }
}

function show_broadcast_audience_stats(array $audience = [])
{
    $as_of = time();
    $stats = broadcast_audience_counts($as_of);
    $has_filter = isset(broadcast_filter_options()['activity'][$audience['activity'] ?? '']);
    $selection = null;
    if ($has_filter) {
        $count = (int) broadcast_recipient_query($audience + ['as_of' => $as_of])->fetchColumn();
        $selection = ['label' => broadcast_audience_label($audience), 'count' => $count];
    }

    return sm_admin(['sendall_audience_stats', [$stats, $selection]], ['sendall_audience_stats_kb']);
}

function prompt_broadcast_content(array $draft)
{
    sm_admin([$draft['mode'], broadcast_audience_label($draft['audience'] ?? [])], ['back_panel_all']);
}

function queue_broadcast(string $step, array $info, array $audience): string
{
    global $db, $fid, $astep;

    $lock_name = 'broadcast_queue_' . md5(db_name . ':' . prefix);
    $lock = $db->query('SELECT GET_LOCK(:name, 3)', [':name' => $lock_name]);
    $acquired = (int) $lock->fetchColumn();
    $lock->closeCursor();

    if (!$acquired) {
        $db->update('admins', ['step' => 'sendall', 'data' => 'none'], ['user_id' => $fid, 'step' => $astep]);
        return 'sendall_6';
    }

    try {
        if ($db->has('jobs', ['step[!]' => 'none']) || !$db->has('admins', ['user_id' => $fid, 'step' => $astep])) {
            return 'sendall_6';
        }

        $audience['as_of'] = time();
        if (broadcast_recipient_query($audience, null, 1)->fetchColumn() === false) {
            return 'sendall_audience_empty';
        }

        $info['audience'] = $audience;
        if (broadcast_retry_capacity($info) === 0) {
            return 'sendall_payload_too_large';
        }
        $db->insert('jobs', ['step' => $step, 'info' => encode_broadcast_info($info), 'user' => 0, 'admin' => $fid]);
        return 'sendall_5';
    } finally {
        $db->update('admins', ['step' => 'sendall', 'data' => 'none'], ['user_id' => $fid, 'step' => $astep]);
        $db->query('SELECT RELEASE_LOCK(:name)', [':name' => $lock_name])->closeCursor();
    }
}

function broadcast_estimated_finish_at(array $job, array $info, int $new_recipients): ?int
{
    $retry_capacity = broadcast_retry_capacity($info);
    if (!empty($job['paused']) || $retry_capacity === 0) {
        return null;
    }

    $batch_size = max(1, (int) get_option($job['step'] === 'fwd' ? 'fall' : 'sall'));
    $selection_size = min($batch_size, $retry_capacity);
    $interval = 60; // The installer schedules the broadcast cron once per minute.
    $now = time();
    $last_cron = (int) get_option('last_cron_send');
    $run_at = max($now, ($last_cron ?: $now) + $interval);

    // The worker clears pending retries before selecting any new recipients.
    $retry_times = array_column($info['delivery_retries'] ?? [], 'at');
    sort($retry_times, SORT_NUMERIC);
    $slots = $batch_size;
    foreach ($retry_times as $ready_at) {
        $ready_at = (int) $ready_at;
        if ($ready_at > $run_at || $slots === 0) {
            $intervals = max(1, (int) ceil(($ready_at - $run_at) / $interval));
            $run_at += $intervals * $interval;
            $slots = $batch_size;
        }
        --$slots;
    }

    if ($new_recipients === 0) {
        return $run_at;
    }
    $subsequent_runs = intdiv($new_recipients - 1, $selection_size) + (int) !empty($retry_times);
    return $run_at + $subsequent_runs * $interval;
}

function render_sendall_status($msgid = null)
{
    global $db, $key_admin;
    $job = $db->get('jobs', '*', ['step[!]' => 'none']);

    if (!$job) {
        if ($msgid === null) {
            return sm_admin(['sendall_status_empty'], ['back_panel']);
        }
        return edt_admin(['sendall_status_empty'], ['back_panel_inline'], $msgid);
    }

    $paused = (int) ($job['paused'] ?? 0);
    $kb_args = ['sendall_status_kb', $paused];
    $info = broadcast_job_info($job);
    if ($info === null) {
        return $msgid === null
            ? sm_admin(['sendall_invalid_info'], $kb_args)
            : edt_admin(['sendall_invalid_info'], $kb_args, $msgid);
    }
    $audience = $info['audience'] ?? [];
    $sent = (int) $job['user'];
    $attempted = $info['attempted'] ?? $sent;
    $recipients = !empty($info['selection_complete']) ? 0 : (int) broadcast_recipient_query($audience, $info['last_user_id'] ?? null)->fetchColumn();
    $pending = count($info['delivery_retries'] ?? []);
    $new_recipients = isset($info['audience']) ? $recipients : max(0, $recipients - $sent);
    $remaining = $new_recipients + $pending;
    $failed = isset($info['audience']) ? max(0, $attempted - $sent - $pending) : 0;
    $usersCount = $sent + $remaining + $failed;
    $status_label = $paused ? $key_admin['sendall_status_state']['paused'] : $key_admin['sendall_status_state']['active'];

    if ($job['step'] === 'fwd') {
        $type_label = $key_admin['sendall_type_label']['fwd'];
    } else {
        $type_label = $key_admin['sendall_type_label'][$info['send'] ?? ''] ?? $key_admin['sendall_type_label']['default'];
    }

    $estimated_finish = broadcast_estimated_finish_at($job, $info, $new_recipients);
    $args = ['sendall_status', $type_label, $sent, $usersCount, $remaining, $status_label, (int) $job['last_job'], broadcast_audience_label($audience), $failed, $estimated_finish];

    if ($msgid === null) {
        return sm_admin($args, $kb_args);
    }
    return edt_admin($args, $kb_args, $msgid);
}

function support_release_ticket(int|string $userId): void
{
    global $db;

    $db->update('users_information', ['ticket[-]' => 1], ['user_id' => $userId, 'ticket[>]' => 0]);
}

function handlePoshtibani2($update)
{
    global $settings, $update, $bot, $fid, $media, $first_name, $user;
    $types = ['video', 'photo', 'audio', 'voice', 'document'];
    $file_id = null;
    $caption = '';
    $recipient_id = (isset($settings['channel_support']) && $settings['channel_support'] != 0) ? $settings['channel_support'] : admins['0'];
    $true = false;

    $i = null;

    foreach ($types as $i) {
        if (isset($update['message'][$i])) {
            $type = $update['message'][$i];
            $caption = $update['message']['caption'] ?? '';
            $file_id = ($i == 'photo') ? end($type)['file_id'] : $type['file_id'];
            $true = true;
            break;
        }
    }
    if ($true) {

        $send = str_replace($types, ['sendvideo', 'sendphoto', 'sendaudio', 'sendvoice', 'senddocument'], $i);

        $re = $bot->bot($send, [
            'chat_id' => $recipient_id,
            $i => $file_id,
            'caption' => $media->atext('admin_support', [$fid, $first_name, $user['data'], $caption]),
            'parse_mode' => 'Html',
            'reply_markup' => json_encode($media->akeys('admin_support', $fid)),
        ])['ok'] ?? false;
        if ($re) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

function handleStart($type)
{
    global $db, $admin, $settings, $fid;

    if (!$db->has('users_information', ['user_id' => $fid])) {
        $db->insert('users_information', ['user_id' => $fid, 'step' => 'none', 'join_date' => time()]);
        sm_user([$type, $settings['text_start']], ['home'], $fid);
        StartGift($fid);
    } else {
        user_set_data(['step' => 'none', 'data[JSON]' => []]);
        sm_user([$type, $settings['text_start']], ['home']);
    }

    if ($admin) {
        $db->update('admins', ['step' => 'user'], ['user_id' => $fid]);
    }
}

# someone with no row in the users table (never started the bot, or the row was removed) is registered like a /start
# instead of failing on the missing data of the account; true when it did so and the request is finished
function user_row_missing_start(): bool
{
    global $user, $text, $fid, $tc;

    if ($user || empty($fid) || $tc !== 'private') {
        return false;
    }
    if ($text !== null && ($text === '/start' || text_starts_with($text, '/start '))) {
        return false;
    }
    handleStart('start');

    return true;
}

function removeWhiteSpaceKeepHtml($text)
{
    if (!is_string($text)) {
        $text = is_scalar($text) ? (string) $text : '';
    }

    if (empty($text)) {
        return $text;
    }

    $text = str_replace("\xC2\xA0", '', $text);
    $allowed = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'a', 'code', 'pre', 'blockquote', 'span', 'tg-spoiler', 'tg-emoji'];
    return trim(strip_tags($text, $allowed));
}

# formatting of a Telegram message (entities: bold, link, quote, spoiler, premium emoji...) as Telegram HTML tags.
# The text between them is kept as it was typed, so HTML tags the admin wrote by hand stay tags (telegram_html() cleans the rest).
# Entity offsets are in UTF-16 code units.
function entities_to_html(string $text, array $entities): string
{
    $tags = [];
    foreach ($entities as $e) {
        $type = $e['type'] ?? '';
        $start = (int) ($e['offset'] ?? 0);
        $end = $start + (int) ($e['length'] ?? 0);
        if ($end <= $start) {
            continue;
        }
        switch ($type) {
            case 'bold':
            case 'italic':
            case 'underline':
            case 'strikethrough':
                $name = ['bold' => 'b', 'italic' => 'i', 'underline' => 'u', 'strikethrough' => 's'][$type];
                [$open, $close] = ["<{$name}>", "</{$name}>"];
                break;
            case 'spoiler':
                [$open, $close] = ['<tg-spoiler>', '</tg-spoiler>'];
                break;
            case 'code':
                [$open, $close] = ['<code>', '</code>'];
                break;
            case 'pre':
                $lang = (string) ($e['language'] ?? '');
                [$open, $close] = $lang !== ''
                    ? ['<pre><code class="language-' . htmlspecialchars($lang, ENT_QUOTES) . '">', '</code></pre>']
                    : ['<pre>', '</pre>'];
                break;
            case 'text_link':
                [$open, $close] = ['<a href="' . htmlspecialchars((string) ($e['url'] ?? ''), ENT_QUOTES) . '">', '</a>'];
                break;
            case 'text_mention':
                [$open, $close] = ['<a href="tg://user?id=' . (int) ($e['user']['id'] ?? 0) . '">', '</a>'];
                break;
            case 'custom_emoji':
                [$open, $close] = ['<tg-emoji emoji-id="' . preg_replace('/\D/', '', (string) ($e['custom_emoji_id'] ?? '')) . '">', '</tg-emoji>'];
                break;
            case 'date_time':
                $format = isset($e['date_time_format']) ? ' format="' . htmlspecialchars($e['date_time_format'], ENT_QUOTES) . '"' : '';
                [$open, $close] = ['<tg-time unix="' . (int) ($e['unix_time'] ?? 0) . '"' . $format . '>', '</tg-time>'];
                break;
            case 'blockquote':
                [$open, $close] = ['<blockquote>', '</blockquote>'];
                break;
            case 'expandable_blockquote':
                [$open, $close] = ['<blockquote expandable>', '</blockquote>'];
                break;
            default:
                # url, mention, hashtag... are found by Telegram again when the text is sent
                continue 2;
        }
        # the text inside code is shown as it is: its < > & are escaped
        $tags[] = ['start' => $start, 'end' => $end, 'open' => $open, 'close' => $close, 'literal' => in_array($type, ['code', 'pre'], true)];
    }
    if (!$tags) {
        return $text;
    }

    # outer entities first: earlier start, then the longer one
    usort($tags, function ($a, $b) {
        return [$a['start'], $b['end']] <=> [$b['start'], $a['end']];
    });
    $opens = $closes = [];
    foreach ($tags as $n => $tag) {
        $opens[$tag['start']][] = $n;
        $closes[$tag['end']][] = $n;
    }

    $out = '';
    $stack = [];
    $emit = function (int $pos) use (&$out, &$stack, $tags, $opens, $closes) {
        $ending = $closes[$pos] ?? [];
        if ($ending) {
            # close from the inside; an entity that only overlaps the ending one is opened again after it
            $reopen = [];
            while (array_intersect($stack, $ending)) {
                $n = array_pop($stack);
                $out .= $tags[$n]['close'];
                if (!in_array($n, $ending, true)) {
                    $reopen[] = $n;
                }
            }
            foreach (array_reverse($reopen) as $n) {
                $out .= $tags[$n]['open'];
                $stack[] = $n;
            }
        }
        foreach ($opens[$pos] ?? [] as $n) {
            $out .= $tags[$n]['open'];
            $stack[] = $n;
        }
    };

    $pos = 0;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
        $emit($pos);
        $literal = false;
        foreach ($stack as $n) {
            if ($tags[$n]['literal']) {
                $literal = true;
                break;
            }
        }
        $out .= $literal ? htmlspecialchars($char, ENT_NOQUOTES, 'UTF-8') : $char;
        $pos += mb_ord($char, 'UTF-8') > 0xFFFF ? 2 : 1;
    }
    $emit($pos);

    return $out;
}

function telegram_html_tag_pattern(): string
{
    return '~(</?(?:b|strong|i|em|u|ins|s|strike|del|a|code|pre|blockquote|span|tg-spoiler|tg-emoji|tg-time)(?:\s[^<>]*)?>)~i';
}

function telegram_html(string $html, bool $preserve_text = false): string
{
    if (!$preserve_text) {
        $html = str_replace("\xC2\xA0", '', $html);
    }
    $parts = preg_split(telegram_html_tag_pattern(), $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $k => $part) {
        if ($k % 2 === 1) {
            continue;
        }
        if (!$preserve_text) {
            $part = preg_replace('~<[a-zA-Z!/?][^<>]*>~', '', $part);
        }
        $part = preg_replace('/&(?!(?:lt|gt|amp|quot|#\d+|#x[0-9a-fA-F]+);)/', '&amp;', $part);
        $parts[$k] = str_replace(['<', '>'], ['&lt;', '&gt;'], $part);
    }
    $result = implode('', $parts);
    return $preserve_text ? $result : trim($result);
}

# a text the admin sends for the users (bot texts, product description...) as Telegram HTML:
# Telegram formatting (premium emoji too) and HTML tags typed by hand are both kept
function admin_html_input(): string
{
    global $message, $text;

    $raw = (string) ($message['text'] ?? $message['caption'] ?? $text ?? '');
    $entities = $message['entities'] ?? $message['caption_entities'] ?? [];
    return telegram_html(entities_to_html($raw, is_array($entities) ? $entities : []));
}

# sends the text to the admin as the users will see it; false (with the reason) when Telegram cannot show it
function admin_html_preview(string $html): bool
{
    global $bot, $fid;

    if (trim($html) === '') {
        sm_admin(['send_int']);
        return false;
    }
    $sent = $bot->sm($fid, $html);
    if (!empty($sent['ok'])) {
        return true;
    }
    sm_admin(['html_error', (string) ($sent['description'] ?? '')]);
    return false;
}

# the current value of a text, in its own message so it is not mixed with the question that follows
function admin_show_current($html): void
{
    $html = (string) $html;
    if (trim($html) === '' || $html === '0') {
        sm_admin(['current_text', null]);
        return;
    }
    $sent = sm_admin(['current_text', $html]);
    if (empty($sent['ok'])) {
        # a text saved before the HTML check may not be valid HTML
        sm_admin(['current_text', escapeHtml($html)]);
    }
}

function mention_id(string $id, ?string $name = null)
{
    $name = (isset($name)) ? $name : $id;
    return "<a href = 'tg://user?id=$id'>" . escapeHtml($name) . "</a>";
}

function updateLastMessage($raw, bool $admin = false)
{
    global $settings;
    $now = time();
    [$deadline, $blocked] = last_msg_state($raw);

    if ($admin === true) {
        $value = $now;
    } elseif ($deadline <= $now) {
        $value = (int) floor($now + $settings['s_spam']);
    } elseif (!$blocked) {
        $value = -(int) floor($now + $settings['s_block']);
        sm_user(['spam', $settings['s_block']]);
    } else {
        exit();
    }

    if (is_numeric($raw) && (int) $raw === $value) {
        return;
    }

    user_set_data(['last_msg' => $value]);
}

# ---- FAQ and rules: texts set in the admin panel (Text), buttons in the support menu ----

# the text of an optional page ('faq_text' / 'rules_text'); '' when it is not set (0 means deleted)
function info_text(string $option): string
{
    $text = trim((string) get_option($option, ''));
    return $text === '0' ? '' : $text;
}

# send an optional page; a text with a broken HTML tag is sent again as plain text
function info_send(string $type, string $text, ?array $keyboard = null)
{
    $sent = sm_user([$type, $text], $keyboard);
    if (empty($sent['ok'])) {
        $sent = sm_user([$type, escapeHtml($text)], $keyboard);
    }
    return $sent;
}

function faq_show(?array $keyboard = null)
{
    $faq = info_text('faq_text');
    return $faq === '' ? sm_user(['faq_empty'], $keyboard) : info_send('faq', $faq, $keyboard);
}

# the user has to accept the rules before the first order, when rules are set
function rules_pending(): bool
{
    global $fid;
    return info_text('rules_text') !== '' && !get_user_setting((int) $fid, 'rules_ok');
}

# $gate: shown because the user wants to order; the accept button is attached while the rules are not accepted yet
function rules_show(bool $gate = false, ?array $keyboard = null)
{
    $rules = info_text('rules_text');
    if ($rules === '') {
        return sm_user(['rules_empty'], $keyboard);
    }
    if (rules_pending()) {
        return info_send($gate ? 'rules_gate' : 'rules', $rules, ['rules_accept']);
    }
    return info_send('rules', $rules, $keyboard);
}

# true when the order has to wait for the rules (the rules and the accept button are sent)
function rules_gate(): bool
{
    if (!rules_pending()) {
        return false;
    }
    rules_show(true);
    return true;
}

function channel_tag($channel): string
{
    $channel = ltrim(trim((string) $channel), '@');
    if ($channel === '' || preg_match('/^-?\d+$/', $channel)) {
        return '';
    }
    return '@' . $channel;
}


# display order of on/off switches: related ones together, a switch that depends on another right under it
# $groups = [['title' => ?string, 'items' => [name => depth]], ...] (depth 1 = depends on the depth 0 item above it)
# returns ['title' => string] rows and ['name' => string, 'depth' => int] rows; names missing from the groups come last
function switch_layout(array $values, array $groups): array
{
    $rows = [];
    $seen = [];
    foreach ($groups as $group) {
        $items = array_intersect_key($group['items'], $values);
        if (!$items) {
            continue;
        }
        if (!empty($group['title'])) {
            $rows[] = ['title' => $group['title']];
        }
        foreach ($items as $name => $depth) {
            $rows[] = ['name' => $name, 'depth' => $depth];
            $seen[$name] = true;
        }
    }
    foreach (array_keys($values) as $name) {
        if (!isset($seen[$name])) {
            $rows[] = ['name' => $name, 'depth' => 0];
        }
    }
    return $rows;
}

function switch_label(string $label, int $depth): string
{
    return $depth > 0 ? admin_label('outdent_indicator') . $label : $label;
}

function off($off)
{
    return str_replace([0, 1], admin_label('status_icons'), $off ?? '');
}

function type_text($text, $type = 'none', $href = null)
{
    switch ($type) {
        case 'b':
            $t = "<b>" . escapeHtml($text) . "</b>";
            break;
        case 'i':
            $t = "<i>" . escapeHtml($text) . "</i>";
            break;
        case 'u':
            $t = "<u>" . escapeHtml($text) . "</u>";
            break;
        case 'a':
            $t = "<a href='" . $href . "'>" . escapeHtml($text) . "</a>";
            break;
        case 'm':
            $t = "<a href='tg://user?id=" . $href . "'>" . escapeHtml($text) . "</a>";
            break;
        case 'c':
            $t = "<code>" . escapeHtml($text) . "</code>";
            break;
        case 's':
            $t = "<tg-spoiler>" . escapeHtml($text) . "</tg-spoiler>";
            break;
        default:
            $t = $text;
            break;
    }
    return $t;
}


# ---- groups: whitelist (table bot_groups), support replies in a group, forum topics, forced join with private chats ----

# "chat_id" or "chat_id:topic_id" (a forum topic) => [chat_id, topic_id or null]
function chat_target($value): array
{
    $value = trim((string) $value);
    if (preg_match('/^(-?\d+):(\d+)$/', $value, $m)) {
        return [$m[1], (int) $m[2]];
    }
    return [$value, null];
}

# the channel options that can live in one group, each in its own topic: [option => name]; the names are in the media file
function topic_channel_keys(): array
{
    $names = admin_label('topic_names');
    $keys = ['channel_transaction', 'channel_payment_offline', 'channel_order_api', 'channel_order_noapi', 'channel_support', 'channel_kyc', 'channel_gift_transaction', 'channel_errors'];
    $list = [];
    foreach ($keys as $key) {
        $list[$key] = $names[$key] ?? $key;
    }
    return $list;
}

# true when the option points to a channel or group (negative id); 0 and the owner's private chat (the default) are not
function channel_is_custom($value): bool
{
    [$chat] = chat_target($value);
    return $chat !== '' && $chat !== '0' && $chat[0] === '-';
}

function group_get($chat_id): ?array
{
    global $db;

    return $db->get('bot_groups', '*', ['chat_id' => (int) $chat_id]) ?: null;
}

function group_list(): array
{
    global $db;

    return $db->select('bot_groups', '*', ['ORDER' => ['id' => 'ASC']]) ?: [];
}

function group_save(array $chat, int $added_by = 0): void
{
    global $db;

    if (empty($chat['id'])) {
        return;
    }
    $row = [
        'title' => mb_substr((string) ($chat['title'] ?? ''), 0, 250),
        'type' => (string) ($chat['type'] ?? 'supergroup'),
        'is_forum' => !empty($chat['is_forum']) ? 1 : 0,
    ];
    if ($db->has('bot_groups', ['chat_id' => (int) $chat['id']])) {
        $db->update('bot_groups', $row, ['chat_id' => (int) $chat['id']]);
    } else {
        $db->insert('bot_groups', $row + ['chat_id' => (int) $chat['id'], 'added_by' => $added_by, 'added_at' => time()]);
    }
}

function group_refresh($chat_id): ?array
{
    global $bot;

    $g = $bot->bot('GetChat', ['chat_id' => $chat_id]);
    if (empty($g['ok']) || empty($g['result']['id'])) {
        return null;
    }
    group_save($g['result']);
    return $g['result'];
}

function group_roles($chat_id): array
{
    $roles = [];
    foreach (topic_channel_keys() as $key => $label) {
        [$chat] = chat_target(get_option($key, 0));
        if ($chat === (string) $chat_id) {
            $roles[$key] = $label;
        }
    }
    return $roles;
}

# options that pointed to this group go back to the default (the owner's private chat)
function group_reset_roles($chat_id): void
{
    foreach (group_roles($chat_id) as $key => $label) {
        update_option($key, (string) admins[0]);
    }
}

function group_remove($chat_id): void
{
    global $db;

    group_reset_roles($chat_id);
    $db->delete('bot_groups', ['chat_id' => (int) $chat_id]);
}

# a group became a supergroup (new id): the whitelist and the options follow it
function group_migrate($old_id, $new_id): void
{
    global $db;

    if ((string) $old_id === (string) $new_id) {
        return;
    }
    foreach (topic_channel_keys() as $key => $label) {
        [$chat, $thread] = chat_target(get_option($key, 0));
        if ($chat === (string) $old_id) {
            update_option($key, $new_id . ($thread ? ':' . $thread : ''));
        }
    }
    if ($db->has('bot_groups', ['chat_id' => (int) $old_id])) {
        if ($db->has('bot_groups', ['chat_id' => (int) $new_id])) {
            $db->delete('bot_groups', ['chat_id' => (int) $old_id]);
        } else {
            $db->update('bot_groups', ['chat_id' => (int) $new_id, 'type' => 'supergroup'], ['chat_id' => (int) $old_id]);
        }
    }
}

# topics the bot made or linked in a group: [option => message_thread_id]. Telegram gives bots no list of the topics of a group,
# so what the bot made is remembered here and checked again before it is used
function group_topics_map($chat_id): array
{
    $map = json_decode((string) get_option('group_topics_' . $chat_id, ''), true);
    return is_array($map) ? array_map('intval', $map) : [];
}

function group_topics_save($chat_id, array $map): void
{
    update_option('group_topics_' . $chat_id, json_encode($map));
}

# true: the topic exists, false: it was deleted, null: Telegram did not say (no rights, network...)
function group_topic_alive($chat_id, int $thread): ?bool
{
    global $bot;

    $r = $bot->bot('sendChatAction', ['chat_id' => $chat_id, 'action' => 'typing', 'message_thread_id' => $thread]);
    if (!empty($r['ok'])) {
        return true;
    }
    return preg_match('/thread not found|TOPIC_ID_INVALID|topic.*(deleted|not found)/i', (string) ($r['desc'] ?? '')) ? false : null;
}

# state of each section for the panel of a group: [option => ['name', 'state']]; state = here (a topic of this group), gone (its topic was deleted), other (somewhere else), none
function group_topics_state($chat_id, bool $verify = false): array
{
    $state = [];
    foreach (topic_channel_keys() as $key => $name) {
        [$chat, $thread] = chat_target(get_option($key, 0));
        if ($chat === (string) $chat_id && $thread) {
            # $verify asks Telegram: a topic deleted by hand shows as "gone"
            $kind = ($verify && group_topic_alive($chat_id, (int) $thread) === false) ? 'gone' : 'here';
        } elseif (channel_is_custom(get_option($key, 0))) {
            $kind = 'other';
        } else {
            $kind = 'none';
        }
        $state[$key] = ['name' => $name, 'state' => $kind];
    }
    return $state;
}

# makes the topics of a group work for the sections, without ever making a second topic for a section:
#  - a section that already points to a live topic of this group is left as it is (kept)
#  - else the topic the bot made for it before is used again when it still exists (reused)
#  - else a new topic is made (created)
# $mode 'fill': a section connected to another channel or group is left alone, 'all': it is moved here too.
# $only: one section (always moved here). Returns the sections of each result and an error text.
function group_create_topics($chat_id, string $mode = 'fill', ?string $only = null): array
{
    global $bot, $media_admin;

    $result = ['created' => [], 'reused' => [], 'kept' => [], 'skipped' => [], 'error' => null];
    $map = group_topics_map($chat_id);

    foreach (topic_channel_keys() as $key => $name) {
        if ($only !== null && $key !== $only) {
            continue;
        }
        $value = get_option($key, 0);
        [$chat, $linked] = chat_target($value);
        $linked_here = $chat === (string) $chat_id && $linked;

        if ($only === null && $mode !== 'all' && channel_is_custom($value) && !$linked_here) {
            $result['skipped'][$key] = $name;
            continue;
        }

        $thread = $linked_here ? (int) $linked : ($map[$key] ?? 0);
        if ($thread) {
            $alive = group_topic_alive($chat_id, $thread);
            if ($alive === null) {
                $result['error'] = media_text('admin.topic_check_failed');
                break;
            }
            if ($alive) {
                $map[$key] = $thread;
                topic_alert_clear($key);
                if ($linked_here) {
                    $result['kept'][$key] = $name;
                } else {
                    update_option($key, $chat_id . ':' . $thread);
                    $bot->sm($chat_id . ':' . $thread, $media_admin->atext('topic_set', $name));
                    $result['reused'][$key] = $name;
                }
                continue;
            }
            unset($map[$key]);
        }

        $r = $bot->bot('createForumTopic', ['chat_id' => $chat_id, 'name' => $name]);
        $thread = $r['result']['message_thread_id'] ?? null;
        if (!$thread) {
            $result['error'] = (string) ($r['desc'] ?? media_text('admin.topic_unknown_error'));
            break;
        }
        $map[$key] = (int) $thread;
        update_option($key, $chat_id . ':' . $thread);
        topic_alert_clear($key);
        $bot->sm($chat_id . ':' . $thread, $media_admin->atext('topic_set', $name));
        $result['created'][$key] = $name;
    }

    group_topics_save($chat_id, $map);
    return $result;
}

function media_admin_instance()
{
    global $media_admin, $key_admin;

    if (!isset($media_admin)) {
        require_once ROOTPATH . '/media/admin.php';
        $media_admin = new media_admin;
    }
    return $media_admin;
}

function admin_label(string $name, $default = [])
{
    media_admin_instance();
    return $GLOBALS['key_admin'][$name] ?? $default;
}

function topic_is_gone($response, $target): bool
{
    [, $thread] = chat_target($target);
    return $thread && preg_match('/thread not found|TOPIC_ID_INVALID/i', (string) ($response['desc'] ?? '')) === 1;
}

# a topic was deleted by hand in the group: the owners are told (once in 6 hours for each section)
function topic_deleted_alert(string $option, string $target): void
{
    global $bot;

    [$chat, $thread] = chat_target($target);
    if (!$thread) {
        return;
    }
    $alerts = json_decode((string) get_option('topic_alerts', ''), true);
    $alerts = is_array($alerts) ? $alerts : [];
    if (time() - (int) ($alerts[$option] ?? 0) < 6 * 3600) {
        return;
    }
    $alerts[$option] = time();
    update_option('topic_alerts', json_encode($alerts));

    $media = media_admin_instance();
    $group = group_get($chat);
    $text = $media->atext('topic_deleted', [topic_channel_keys()[$option] ?? $option, $group['title'] ?? $chat]);
    $keyboard = $media->akeys('topic_deleted_kb', $chat);
    foreach (channel_notice_admins() as $id) {
        $bot->sm($id, $text, $keyboard);
    }
}

function topic_alert_clear(string $option): void
{
    $alerts = json_decode((string) get_option('topic_alerts', ''), true);
    if (is_array($alerts) && isset($alerts[$option])) {
        unset($alerts[$option]);
        update_option('topic_alerts', json_encode($alerts));
    }
}

function group_topics_check(): void
{
    foreach (topic_channel_keys() as $key => $name) {
        $value = get_option($key, 0);
        [$chat, $thread] = chat_target($value);
        if ($thread && group_topic_alive($chat, (int) $thread) === false) {
            topic_deleted_alert($key, (string) $value);
        }
    }
}

function support_message_attachment(array $message): ?array
{
    $methods = ['video' => 'sendVideo', 'photo' => 'sendPhoto', 'audio' => 'sendAudio', 'voice' => 'sendVoice', 'document' => 'sendDocument'];
    foreach ($methods as $type => $method) {
        if (!isset($message[$type])) {
            continue;
        }
        $file = $message[$type];
        $file_id = $type === 'photo' ? (end($file)['file_id'] ?? null) : ($file['file_id'] ?? null);
        if ($file_id !== null) {
            return [$method, $type, $file_id];
        }
    }
    return null;
}

# Media sent as a support answer. Text goes through sm_to_user.
function support_send_media(int $uid, array $message, string $prefix = ''): bool
{
    global $bot, $media;

    $attachment = support_message_attachment($message);
    if ($attachment === null) {
        return false;
    }
    [$method, $type, $file_id] = $attachment;
    $result = $bot->bot($method, [
        'chat_id' => $uid,
        $type => $file_id,
        'caption' => $media->atext('support_pm2', $prefix . ($message['caption'] ?? '')),
        'parse_mode' => 'HTML',
        'reply_markup' => json_encode($media->akeys('fast_support')),
    ]);
    return !empty($result['ok']);
}

function support_group_reply(): void
{
    global $message, $bot, $media_admin, $cid, $fid, $first_name, $admin, $numberId;

    $reply = $message['reply_to_message'] ?? null;
    if (!$reply || (int) ($reply['from']['id'] ?? 0) !== (int) $numberId) {
        return;
    }
    $source = (string) ($reply['text'] ?? $reply['caption'] ?? '');
    if (!preg_match('/#user_(\d+)/', $source, $m)) {
        return;
    }
    $uid = (int) $m[1];

    $notice = function (string $type, $arg = null) use ($bot, $media_admin, $cid, $message) {
        $bot->bot('sendMessage', [
            'chat_id' => $cid,
            'text' => $media_admin->atext($type, $arg),
            'reply_to_message_id' => $message['message_id'],
            'allow_sending_without_reply' => true,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);
    };

    # an anonymous admin (or a message sent as the group) cannot be identified
    if ((int) ($message['from']['id'] ?? 0) === 1087968824 || isset($message['sender_chat'])) {
        $notice('group_reply_anonymous');
        return;
    }
    $access = json_decode((string) ($admin['access'] ?? ''), true) ?: [];
    if (!$admin || empty($access['sub']['support'])) {
        return;
    }

    $prefix = get_option('support_show_name', 0) ? media_text('common.support_sender', ['name' => $first_name]) : '';
    if (isset($message['text'])) {
        $sent = !empty(sm_to_user(['support_pm2', $prefix . $message['text']], ['fast_support'], $uid)['ok']);
    } else {
        $sent = support_send_media($uid, $message, $prefix);
    }
    if (!$sent) {
        $notice('group_reply_failed');
        return;
    }

    # the ticket counter goes down once per ticket; the keyboard of an answered/rejected ticket starts with the "fyk" button
    $answered = ($reply['reply_markup']['inline_keyboard'][0][0]['callback_data'] ?? '') === 'fyk';
    if (!$answered) {
        support_release_ticket($uid);
    }
    edk_admin(['support', 1, $uid], $reply['message_id'], $cid);
    $notice('group_reply_done', mention_id((string) $fid, $first_name));
}

# ---- forced join: channels and groups, public (username) or private (id + invite link) ----

function lock_channels(): array
{
    $value = get_option('channel_lock', 0);
    return ($value && $value != '0') ? (json_decode($value, true) ?: []) : [];
}

# [entry => ['title', 'type', 'link']] for the entries that have details
function lock_info(): array
{
    $value = get_option('channel_lock_info', 0);
    return ($value && $value != '0') ? (json_decode($value, true) ?: []) : [];
}

function lock_save(array $list, array $info): void
{
    $list = array_values(array_unique(array_map('strval', $list)));
    $info = array_intersect_key($info, array_flip($list));
    update_option('channel_lock', json_encode($list));
    update_option('channel_lock_info', json_encode($info, JSON_UNESCAPED_UNICODE));
}

function lock_remove(string $entry): void
{
    lock_save(array_filter(lock_channels(), function ($ch) use ($entry) {
        return (string) $ch !== $entry;
    }), lock_info());
}

# 'group' or 'channel' for an entry of the forced join (entries saved before the type was kept are channels)
function lock_kind(string $entry, array $info): string
{
    return in_array($info[$entry]['type'] ?? 'channel', ['group', 'supergroup'], true) ? 'group' : 'channel';
}

function lock_label(string $entry, array $info): string
{
    $meta = $info[$entry] ?? [];
    $icon = admin_label('locked_chat_icons')[($meta['type'] ?? 'channel') === 'channel' ? 'channel' : 'group'];
    $title = (string) ($meta['title'] ?? '');
    $plain = $entry[0] === '-' ? $entry : '@' . $entry;

    if ($title === '') {
        return $icon . ' ' . $plain;
    }
    return $icon . ' ' . $title . ($entry[0] === '-' ? '' : ' (' . $plain . ')');
}

# looks a channel/group up for the forced join: ['ok' => true, id, title, type, username] or ['ok' => false, 'error' => text key]
function lock_candidate($ref): array
{
    global $bot, $numberId;

    $g = $bot->bot('GetChat', ['chat_id' => $ref]);
    if (empty($g['ok']) || empty($g['result']['id'])) {
        return ['ok' => false, 'error' => 'error_lock_notfound'];
    }
    $chat = $g['result'];
    if (!in_array($chat['type'] ?? '', ['channel', 'group', 'supergroup'], true)) {
        return ['ok' => false, 'error' => 'error_lock_type'];
    }
    # the bot must be an admin to see the members
    if ($bot->check_join($numberId, (string) $chat['id']) !== 'administrator') {
        return ['ok' => false, 'error' => $chat['type'] === 'channel' ? 'error_lock_admin_channel' : 'error_lock_admin_group'];
    }

    return [
        'ok' => true,
        'id' => (string) $chat['id'],
        'title' => (string) ($chat['title'] ?? ''),
        'type' => (string) $chat['type'],
        'username' => !empty($chat['username']) ? (string) $chat['username'] : null,
    ];
}

function lock_add_entry(array $c, ?string $link = null): string
{
    $entry = $c['username'] ?: $c['id'];
    $list = lock_channels();
    $info = lock_info();

    if (!in_array($entry, $list, true)) {
        $list[] = $entry;
    }
    $info[$entry] = ['title' => $c['title'], 'type' => $c['type']] + ($link ? ['link' => $link] : []);
    lock_save($list, $info);

    return $entry;
}

# next step after a valid candidate: a public chat is saved at once, a private one needs an invite link
function lock_continue(array $c, ?int $strip_msg = null): void
{
    if ($strip_msg) {
        edk_admin(['remove'], $strip_msg);
    }
    if ($c['username']) {
        lock_add_entry($c);
        admin_step('ch_idle');
        $list = lock_channels();
        sm_admin(['ch_lock_panel', $list], ['channel_lock_panel', $list]);
        return;
    }
    admin_data(['step' => 'ch_lock_link', 'data[JSON]' => ['chat' => $c, 'link' => null]]);
    sm_admin(['ch_lock_private', $c['title']], ['ch_lock_private_kb']);
}

function group_panel($chat_id): void
{
    $chat = group_refresh($chat_id);
    $row = group_get($chat_id);
    if (!$row) {
        edt_admin(['grp_list', count(group_list())], ['grp_list_kb', group_list()]);
        return;
    }
    $info = ['group' => $row, 'roles' => group_roles($chat_id), 'alive' => (bool) $chat];
    edt_admin(['grp_open', $info], ['grp_open_kb', $info]);
}

# ---- cron jobs: a warning to the owners when one did not run for more than an hour ----

function cron_health_check(): void
{
    global $bot;

    $now = time();
    if ($now - (int) get_option('cron_health_checked', 0) < 300) {
        return;
    }
    update_option('cron_health_checked', (string) $now);

    $jobs = ['last_cron_send', 'last_cron_orders', 'cron_auto_last'];
    $state = json_decode((string) get_option('cron_late_alerts', ''), true) ?: [];
    $late = [];
    foreach ($jobs as $option) {
        $last = (int) get_option($option, 0);
        if ($last <= 0) {
            continue;
        }
        if ($now - $last > 3600) {
            # the first warning at once, then every 6 hours while it is still late
            if ($now - (int) ($state[$option] ?? 0) >= 6 * 3600) {
                $late[$option] = $last;
            }
        } else {
            unset($state[$option]);
        }
    }

    if ($late) {
        foreach ($late as $option => $last) {
            $state[$option] = $now;
        }
        $text = media_admin_instance()->atext('cron_late', $late);
        foreach (array_unique(array_map('strval', admins)) as $owner) {
            $bot->sm($owner, $text);
        }
    }
    update_option('cron_late_alerts', json_encode($state));
}

function age_text(int $seconds): string
{
    $units = admin_label('age_units');
    $seconds = max(0, $seconds);
    if ($seconds < 3600) {
        return max(1, (int) floor($seconds / 60)) . ' ' . ($units['minute'] ?? '');
    }
    if ($seconds < 86400) {
        return (int) floor($seconds / 3600) . ' ' . ($units['hour'] ?? '');
    }
    return (int) floor($seconds / 86400) . ' ' . ($units['day'] ?? '');
}

# buttons [label, callback] under the admin errors that mean "this does not exist yet" (callbacks goto_* in admin_data_global.php)
function admin_error_shortcut(string $type): ?array
{
    $shortcuts = admin_label('goto_shortcuts');
    $api = $shortcuts['api'] ?? [];
    $product = $shortcuts['product'] ?? [];
    $payment = $shortcuts['payment'] ?? [];

    $map = [
        'update_api_error_1' => $api,
        'not_found_api' => $api,
        'product_add_error_10' => $api,
        'edit_shop_error_1' => $product,
        'edit_shop_error_2' => $product,
        'product_status_error_1' => $product,
        'error_add_products_auto_1' => $product,
        'not_payment' => $payment,
    ];

    return $map[$type] ?? null;
}

# the inline buttons of the users (everything else is a button of the admin panel)
function is_user_callback(string $data): bool
{
    if (in_array($data, ['fyk', 'close', 'ozv', 'support', 'rules_accept'], true)) {
        return true;
    }
    foreach (['quickpay_', 'ref_join', 'orderstatus_', 'price_info_', 'backcoin_', 'gift_code_', 'userpayment_', 'userorder_', 'send_receipt_'] as $prefix) {
        if (str_starts_with($data, $prefix)) {
            return true;
        }
    }
    return false;
}

function invoice_round_panel(?int $msgid = null): void
{
    $on = (int) get_option('invoice_round_on', 1);
    $step = num_calc(get_option('invoice_round', 0));
    $text = ['invoice_round_info', $on, $step, invoice_round_examples($step)];
    $keyboard = ['invoice_round_kb', $on, nformat($step)];

    $msgid ? edt_admin($text, $keyboard, $msgid) : sm_admin($text, $keyboard);
}

# closing an inline panel that belongs to a wizard leaves the admin with nothing on screen: end the wizard and send the menu it started from
function admin_close_followup(): void
{
    global $admin, $access;

    $astep = (string) ($admin['step'] ?? 'none');
    if ($astep === 'update_api' || strncmp($astep, 'update_api_', 11) === 0) {
        if (empty($access['main']['products'])) {
            return;
        }
        admin_step('products');
        sm_admin(['products_1'], ['products_panel']);
    }
}

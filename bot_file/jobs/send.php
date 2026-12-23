<?php

require_once dirname(__DIR__, 2) . '/config.php';

require_once ROOTPATH . "/include/db.php";
require_once ROOTPATH . "/bot_file/function/function_tel.php";
require_once ROOTPATH . "/include/hkbot.php";
require_once ROOTPATH . "/include/jdf.php";
require_once ROOTPATH . '/media/index.php';

function processBroadcast($bot, $db, array $settings, array $job): void
{
    $forward = $job['step'] === 'fwd';
    $batch_size = max(1, (int) $settings[$forward ? 'fall' : 'sall']);
    $info = json_decode($job['info'], true);
    $legacy = !isset($info['audience']);
    $after = $legacy ? null : ($info['last_user_id'] ?? null);
    $offset = $legacy ? (int) $job['user'] : 0;
    $retries = $info['delivery_retries'] ?? [];
    $calls = [];
    foreach ($retries as $user => $retry) {
        if ($retry['at'] <= time()) {
            $calls[$user] = broadcast_message_call($job['step'], $info, $user);
            if (count($calls) >= $batch_size) {
                break;
            }
        }
    }
    $selected = !empty($info['selection_complete']);
    $users = [];
    $slots = $batch_size - count($calls);
    if (!$selected && $slots > 0) {
        $users = broadcast_recipient_query($info['audience'] ?? [], $after, $slots + 1, $offset)->fetchAll(PDO::FETCH_COLUMN);
        $selected = count($users) <= $slots;
        if (!$selected) {
            array_pop($users);
        }
    }
    foreach ($users as $user) {
        $calls[$user] = broadcast_message_call($job['step'], $info, $user);
    }
    [$sent, $blocked, $limited] = sendInWaves($bot, $db, $calls);
    foreach ($calls as $user => $_) {
        $attempt = ($retries[$user]['attempts'] ?? 0) + 1;
        unset($retries[$user]);
        if (isset($limited[$user]) && $attempt < 3) {
            $retries[$user] = ['at' => time() + $limited[$user], 'attempts' => $attempt];
        }
    }
    $info['delivery_retries'] = $retries;
    $info['selection_complete'] = $selected;

    $progress = ['last_job' => time(), 'lock_job' => 0];
    if ($legacy) {
        // The offset of an existing job excludes users that just left its recipient list.
        $progress['user'] = $offset + count($users) - $blocked;
    } else {
        $info['last_user_id'] = $users ? (int) end($users) : $after;
        $info['attempted'] = ($info['attempted'] ?? 0) + count($users);
        $progress['user'] = (int) $job['user'] + $sent;
    }
    $progress['info[JSON]'] = $info;

    $finished = $selected && !$retries;
    if ($finished) {
        $progress['step'] = 'none';
    }
    $updated = $db->update('jobs', $progress, ['id' => $job['id'], 'step' => $job['step']]);
    if ($finished && $updated->rowCount()) {
        if ($legacy) {
            $media = new media();
            $text = $media->atext($forward ? 'forwarded_pm' : 'sended_pm');
        } else {
            $failed = $info['attempted'] - $progress['user'];
            $text = media_text('admin.broadcast_finished', [
                'audience' => broadcast_audience_label($info['audience']),
                'sent' => $progress['user'],
                'failed' => $failed,
            ]);
        }
        $bot->sm($job['admin'], $text);
    }
}

# Return rate-limited recipients to the queue with Telegram's retry delay.
function sendInWaves($bot, $db, array $calls)
{
    $wave_size = 10;
    $min_wave_time = $wave_size / 25;
    $retry = [];
    $blocked = 0;
    $sent = 0;

    foreach (array_chunk($calls, $wave_size, true) as $wave) {
        $started = microtime(true);
        $responses = $bot->bot_multi($wave);

        foreach ($responses as $user => $response) {
            if (($response['error_code'] ?? null) == 429) {
                $retry[$user] = max(1, (int) ($response['retry_after'] ?? 1));
                continue;
            }
            $sent += (int) !empty($response['ok']);
            $blocked += handleBlockedUser($db, $response, $user);
        }

        $spent = microtime(true) - $started;
        if ($spent < $min_wave_time) {
            usleep((int) (($min_wave_time - $spent) * 1000000));
        }
    }

    return [$sent, $blocked, $retry];
}

function handleBlockedUser($db, $response, $user)
{
    $desc = $response['desc'] ?? ($response['error'] ?? '');
    if (stripos($desc, 'bot was blocked by the user') !== false || stripos($desc, 'user is deactivated') !== false) {
        $db->update('users_information', ['block_bot' => 1], ['user_id' => $user]);
        return 1;
    }
    return 0;
}

check_cron_token();
runtime_perf_begin('broadcast');

$worker_lock = 'broadcast_worker_' . md5(db_name . ':' . prefix);
$lock = $db->query('SELECT GET_LOCK(:name, 0)', [':name' => $worker_lock]);
$acquired = (int) $lock->fetchColumn();
$lock->closeCursor();
if (!$acquired) {
    exit(media_text('jobs.locked'));
}

try {
    $job = $db->get('jobs', '*', ['step[!]' => 'none', 'ORDER' => ['id' => 'ASC']]);
    if (!$job) {
        echo media_text('jobs.no_job');
    } elseif (!empty($job['paused'])) {
        echo media_text('jobs.paused');
    } elseif (in_array($job['step'], ['sendall', 'fwd'], true)) {
        $settings = [];
        get_settings($settings);
        define('DIFF_TIME', $settings['DIFF_TIME']);
        $bot = new hkbot(Token);
        processBroadcast($bot, $db, $settings, $job);
        echo media_text('common.ok');
    } else {
        $db->update('jobs', ['step' => 'none', 'lock_job' => 0, 'last_job' => time()], ['id' => $job['id']]);
        echo media_text('jobs.unknown_step');
    }
    update_option('last_cron_send', time());
} finally {
    $db->query('SELECT RELEASE_LOCK(:name)', [':name' => $worker_lock])->closeCursor();
}

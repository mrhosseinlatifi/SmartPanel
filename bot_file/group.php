<?php

# updates that come from a group or supergroup. Only groups of the whitelist (table bot_groups) are served:
# a group an admin added is listed in the channel settings, any other group is left.
# true = the update is finished, false = the callback of an admin goes on in the normal admin flow
function handle_group_update(): bool
{
    global $bot, $cid, $fid, $mychat, $my_chat_member, $message, $data, $admin, $media_admin, $call_back_id;


    if ($mychat) {
        $old = $my_chat_member['old_chat_member']['status'] ?? 'left';
        $new = $my_chat_member['new_chat_member']['status'] ?? 'left';

        if (in_array($new, ['left', 'kicked'], true)) {
            group_remove($cid);
        } elseif (in_array($old, ['left', 'kicked'], true)) {
            $access = json_decode((string) ($admin['access'] ?? ''), true) ?: [];
            if ($admin && !empty($access['main']['channels'])) {
                group_save($my_chat_member['chat'], (int) $fid);
                $chat = group_refresh($cid) ?: $my_chat_member['chat'];
                $bot->sm($fid, $media_admin->atext('group_added', $chat['title'] ?? ''), $media_admin->akeys('group_added_kb', $cid));
            } else {
                $bot->bot('leaveChat', ['chat_id' => $cid]);
            }
        } elseif (group_get($cid)) {
            group_refresh($cid);
        }
        return true;
    }

    if (isset($message['migrate_to_chat_id'])) {
        group_migrate($cid, $message['migrate_to_chat_id']);
        return true;
    }
    if (isset($message['migrate_from_chat_id'])) {
        group_migrate($message['migrate_from_chat_id'], $cid);
    }

    # a group an older setup already uses (a channel option or the forced join points to it) is listed automatically
    if (!group_get($cid) && (group_roles($cid) || in_array((string) $cid, array_map('strval', lock_channels()), true))) {
        group_refresh($cid);
    }

    if (!group_get($cid)) {
        if (isset($data)) {
            $bot->alert($call_back_id, $media_admin->atext('group_not_listed'), true);
        } else {
            $bot->bot('leaveChat', ['chat_id' => $cid]);
        }
        return true;
    }

    # buttons under the messages of the bot (tickets...): only admins, handled by the normal admin flow
    if (isset($data)) {
        if (!$admin) {
            $bot->alert($call_back_id, $media_admin->atext('group_admins_only'), true);
            return true;
        }
        return false;
    }

    # messages: only the answers to tickets in the support group, everything else is ignored
    [$support_chat] = chat_target(get_option('channel_support', 0));
    if ($support_chat === (string) $cid) {
        support_group_reply();
    }
    return true;
}

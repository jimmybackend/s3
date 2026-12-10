<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Mail\Transport\{ReadOnlyImapSession, WritableImapSession};
use RuntimeException;

final class MailInboxRequest
{
    public static function parse(array $input): array
    {
        $action = $input['action'] ?? null;
        $fields = match ($action) {
            'accounts'=>['action'],
            'history'=>['action','before'],
            'history_preview'=>['action','catalog_id'],
            'history_attachment'=>['action','catalog_id','part_id'],
            'archive_folders'=>['action','destination','page'],
            'archive_preferences'=>['action','account','revision'],
            'archive_preferences_save'=>['action','account','revision','received','sent','attachments','periodic_backup','backup_interval_hours'],
            'activate','folders'=>['action','account','revision'],
            'page'=>['action','account','revision','mailbox','before_uid','uid_validity','search','filter'],
            'preview'=>['action','account','revision','mailbox','uid','uid_validity'],
            'attachment'=>['action','account','revision','mailbox','uid','uid_validity','part_id'],
            'archive'=>['action','account','revision','mailbox','uid','uid_validity','part_id','destination'],
            'update'=>['action','account','revision','mailbox','uids','uid_validity','operation','destination'],
            default=>throw new RuntimeException('Unknown mail action.', 400),
        };
        if ($action === 'page') $input += ['search'=>'', 'filter'=>'all'];
        if ($action === 'archive_preferences_save') $input += ['attachments'=>null, 'periodic_backup'=>null, 'backup_interval_hours'=>null];
        if (count($input) !== count($fields) || array_diff($fields, array_keys($input))) {
            throw new RuntimeException('Invalid mail request fields.', 400);
        }
        foreach (array_intersect($fields, ['account','revision','uid','uid_validity','before_uid','catalog_id','before']) as $field) {
            $value = $input[$field];
            if ($field === 'before' && $value === null) continue;
            if ($action === 'page' && in_array($field, ['uid_validity','before_uid'], true) && $value === null) continue;
            if (is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) && (string)(int)$value === $value) {
                $value = (int)$value;
            }
            if (!is_int($value) || $value < 1) throw new RuntimeException('Invalid mail identifier.', 400);
            $input[$field] = $value;
        }
        if (in_array($action, ['page','preview','attachment','archive'], true)) {
            if (!is_string($input['mailbox'])) throw new RuntimeException('Invalid mailbox.', 400);
            try {
                ReadOnlyImapSession::validatePage(
                    $input['mailbox'], $input['uid'] ?? $input['before_uid'], $input['uid_validity'], 1
                );
            } catch (RuntimeException) {
                throw new RuntimeException('Invalid mailbox or cursor.', 400);
            }
        }
        if ($action === 'archive_preferences_save'
            && (!is_bool($input['received']) || !is_bool($input['sent'])
                || ($input['attachments'] !== null && !is_bool($input['attachments']))
                || ($input['periodic_backup'] !== null && !is_bool($input['periodic_backup']))
                || !in_array($input['backup_interval_hours'], [null,24,168,720], true))) {
            throw new RuntimeException('Invalid automatic archive preferences.', 400);
        }
        if ($action === 'page') {
            if (!is_string($input['search']) || !is_string($input['filter'])) throw new RuntimeException('Invalid search.', 400);
            $input['search'] = trim($input['search']);
            try {
                ReadOnlyImapSession::validateSearch($input['search'], $input['filter']);
            } catch (RuntimeException) {
                throw new RuntimeException('Invalid search.', 400);
            }
        }
        if ((in_array($action, ['attachment','history_attachment'], true) || ($action === 'archive' && $input['part_id'] !== null)) && (!is_string($input['part_id']) || strlen($input['part_id']) > 96
            || !preg_match('/\A1(?:\.[1-9][0-9]*){0,11}\z/D', $input['part_id']))) {
            throw new RuntimeException('Invalid attachment.', 400);
        }
        if (in_array($action, ['archive','archive_folders'], true) && $input['destination'] !== null
            && (!is_string($input['destination']) || $input['destination'] === '' || strlen($input['destination']) > 1024
                || preg_match('/[\x00-\x1f\x7f]/',$input['destination']))) {
            throw new RuntimeException('Invalid archive destination.', 400);
        }
        if ($action === 'archive_folders' && (!is_int($input['page']) || $input['page'] < 1 || $input['page'] > 1000)) {
            throw new RuntimeException('Invalid archive folder page.', 400);
        }
        if ($action === 'update') {
            if (!is_string($input['mailbox']) || !is_string($input['operation']) || !is_array($input['uids'])
                || ($input['destination'] !== null && !is_string($input['destination']))) {
                throw new RuntimeException('Invalid action.', 400);
            }
            try {
                WritableImapSession::validateAction($input['mailbox'], $input['uid_validity'], $input['uids'],
                    $input['operation'], $input['destination']);
            } catch (RuntimeException) {
                throw new RuntimeException('Invalid action.', 400);
            }
        }
        return $input;
    }
}

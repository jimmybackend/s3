<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Mail\Transport\ReadOnlyImapSession;
use RuntimeException;

final class MailInboxRequest
{
    public static function parse(array $input): array
    {
        $action = $input['action'] ?? null;
        $fields = match ($action) {
            'accounts'=>['action'],
            'activate','folders'=>['action','account','revision'],
            'page'=>['action','account','revision','mailbox','before_uid','uid_validity'],
            'preview'=>['action','account','revision','mailbox','uid','uid_validity'],
            default=>throw new RuntimeException('Unknown mail action.', 400),
        };
        if (count($input) !== count($fields) || array_diff($fields, array_keys($input))) {
            throw new RuntimeException('Invalid mail request fields.', 400);
        }
        foreach (array_intersect($fields, ['account','revision','uid','uid_validity','before_uid']) as $field) {
            $value = $input[$field];
            if ($action === 'page' && in_array($field, ['uid_validity','before_uid'], true) && $value === null) continue;
            if (is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) && (string)(int)$value === $value) {
                $value = (int)$value;
            }
            if (!is_int($value) || $value < 1) throw new RuntimeException('Invalid mail identifier.', 400);
            $input[$field] = $value;
        }
        if (in_array($action, ['page','preview'], true)) {
            if (!is_string($input['mailbox'])) throw new RuntimeException('Invalid mailbox.', 400);
            try {
                ReadOnlyImapSession::validatePage(
                    $input['mailbox'], $input['uid'] ?? $input['before_uid'], $input['uid_validity'], 1
                );
            } catch (RuntimeException) {
                throw new RuntimeException('Invalid mailbox or cursor.', 400);
            }
        }
        return $input;
    }
}

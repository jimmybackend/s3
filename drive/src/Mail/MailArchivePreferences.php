<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail;

use InvalidArgumentException;

/** Validated per-account preferences; no scheduling, network or storage side effects. */
final class MailArchivePreferences
{
    public const DEFAULTS = [
        'received' => false,
        'sent' => false,
        'attachments' => false,
        'periodic_backup' => false,
        'backup_interval_hours' => 168,
    ];

    public function normalize(array $settings): array
    {
        if (array_diff_key($settings, self::DEFAULTS) !== []) {
            throw new InvalidArgumentException('Unknown mail archive preference.');
        }
        $values = array_replace(self::DEFAULTS, $settings);
        foreach (['received', 'sent', 'attachments', 'periodic_backup'] as $key) {
            if (!is_bool($values[$key])) {
                throw new InvalidArgumentException('Archive switches must be boolean.');
            }
        }
        if (!in_array($values['backup_interval_hours'], [24, 168, 720], true)) {
            throw new InvalidArgumentException('Unsupported backup interval.');
        }
        return $values;
    }

    public function enabledKinds(array $settings): array
    {
        $p = $this->normalize($settings);
        return array_keys(array_filter([
            'received' => $p['received'],
            'sent' => $p['sent'],
            'attachment' => $p['attachments'],
            'backup' => $p['periodic_backup'],
        ]));
    }
}

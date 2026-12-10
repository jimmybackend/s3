<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail;

use InvalidArgumentException;

/** Pure launch policy. Input must be loaded from the authenticated owner's account repository. */
final class MailLaunchPolicy
{
    public function resolve(int $ownerId, array $accounts): array
    {
        if ($ownerId <= 0) {
            throw new InvalidArgumentException('Invalid authenticated owner.');
        }
        $ids = [];
        $ready = [];
        $reauth = [];
        foreach ($accounts as $account) {
            if (!is_array($account) || ($account['owner_id'] ?? null) !== $ownerId
                || !is_int($account['id'] ?? null) || $account['id'] <= 0
                || isset($ids[$account['id']])) {
                throw new InvalidArgumentException('Invalid or cross-owner mail account.');
            }
            $id = $account['id'];
            $ids[$id] = true;
            match ($account['status'] ?? null) {
                'ready' => $ready[] = $id,
                'reauth_required' => $reauth[] = $id,
                'disabled', 'pending' => null,
                default => throw new InvalidArgumentException('Unknown mail account state.'),
            };
        }
        return [
            'view' => $accounts === [] ? 'setup' : ($ready !== [] ? 'inbox' : 'accounts'),
            'ready_account_ids' => $ready,
            'reauth_account_ids' => $reauth,
            'tools' => ['add_account', 'manage_accounts', 'refresh', 'signatures',
                'contacts', 'notifications', 'archive_preferences', 'diagnostics'],
        ];
    }
}

<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use ArcadeCloud\Drive\Mail\Archive\MailArchiveStore;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialCipher, MailCredentialKeyring, MailRuntimeSnapshotRepository, MailRuntimeImap};
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig, MailOAuthRefreshCoordinator};
use ArcadeCloud\Drive\Mail\Transport\{ExternalMailAddressPolicy, ExternalMailConnector, MailEndpoint, SmtpSubmissionSession};
use mysqli;
use RuntimeException;

final class MailRuntimeSmtp
{
    private readonly MailRuntimeSnapshotRepository $snapshots;
    private readonly MailSubmissionRepository $journal;

    public function __construct(
        private readonly mysqli $db,
        private readonly int $owner,
        private readonly MailCredentialCipher|MailCredentialKeyring $credentials,
        private readonly ?MailArchiveStore $archive = null
    ) {
        $this->snapshots = new MailRuntimeSnapshotRepository($db, $owner);
        $this->journal = new MailSubmissionRepository($db, $owner);
    }

    public static function institutionalCredentialsAvailable(): bool
    {
        foreach (['ARCADECLOUD_MAIL_SES_SMTP_USERNAME', 'ARCADECLOUD_MAIL_SES_SMTP_PASSWORD'] as $name) {
            $value = getenv($name);
            if (!is_string($value) || $value === '') return false;
        }
        return true;
    }

    public function send(string $submissionId, int $accountId, int $revision, #[\SensitiveParameter] array $fields, array $attachments = []): array
    {
        $initial = $this->snapshots->smtp($accountId, $revision);
        $config = MailDesktopConfig::load();
        (new MailSmtpAdmission($config, $this->owner))->authorize($initial, time(), true);
        if ($initial['provider'] === 'institutional' && !self::institutionalCredentialsAvailable()) {
            throw new RuntimeException('Institutional SMTP credentials unavailable.', 503);
        }
        $sender = $initial['email'];
        $fields['signature'] = (new MailComposePreferencesRepository($this->db, $this->owner))->signature($accountId, $revision);
        $message = (new MailMimeComposer())->compose($sender, $fields, $submissionId, time(), $attachments);
        try {
            $payload = $this->payloadHash($fields, $attachments);
            return (new MailSendCoordinator($this->journal))->send(
                $submissionId, $accountId, $revision, $payload,
                fn(): array => $this->deliver($accountId, $revision, $sender, $message),
                fn(): string => $this->copy($accountId, $revision, $initial['provider'], $message),
                $this->archive === null ? null : fn(): array => $this->archive->save(
                    $this->owner, $accountId, $revision, ['Submission', 0, 0, null, $submissionId],
                    ['stream'=>$message['stream'], 'length'=>$message['bytes'], 'kind'=>'sent', 'filename'=>'Enviado-'.$submissionId.'.eml']
                )
            );
        } finally {
            fclose($message['stream']);
        }
    }

    private function copy(int $accountId, int $revision, string $provider, #[\SensitiveParameter] array $message): string
    {
        // Google SMTP stores its own Sent copy. See https://support.google.com/mail/answer/78892
        if ($provider === 'gmail') return 'provider_managed';
        if ((MailDesktopConfig::load()['runtime_enabled'] ?? false) !== true) return 'unavailable';
        return (new MailRuntimeImap($this->db, $this->owner, $this->credentials))
            ->sentCopy($accountId, $revision, $message['stream'], $message['bytes'], $message['message_id']);
    }

    private function payloadHash(#[\SensitiveParameter] array $fields, array $attachments): string
    {
        ksort($fields, SORT_STRING);
        $fingerprints = [];
        foreach ($attachments as $attachment) {
            $source = $attachment['stream'];
            if (!rewind($source)) throw new RuntimeException('Attachment source unavailable.');
            $hash = hash_init('sha256');
            if (hash_update_stream($hash, $source, $attachment['bytes'] + 1) !== $attachment['bytes']) {
                throw new RuntimeException('Attachment changed during submission preparation.');
            }
            $fingerprints[] = [$attachment['filename'], hash_final($hash)];
        }
        return hash('sha256', json_encode([$fields,$fingerprints], JSON_THROW_ON_ERROR));
    }

    private function deliver(int $accountId, int $revision, string $sender, #[\SensitiveParameter] array $message): array
    {
        $loadConfig = static fn(): array => MailDesktopConfig::load();
        $row = $this->snapshots->smtp($accountId, $revision);
        (new MailSmtpAdmission($loadConfig(), $this->owner))->authorize($row, time(), true);
        $provider = $row['provider'];
        $oauth = in_array($provider, ['gmail','microsoft'], true);
        if ($oauth && $row['expires_at'] <= time() + 120) {
            (new MailOAuthRefreshCoordinator($this->db, $this->owner, $this->credentials))
                ->refreshRuntimeIfDue($accountId, $revision, time(), $loadConfig, true);
            $row = $this->snapshots->smtp($accountId, $revision);
        }
        if ($row['email'] !== $sender) throw new RuntimeException('SMTP sender changed.');
        $endpoint = (new MailSmtpAdmission($loadConfig(), $this->owner))->authorize($row, time());
        [$identity, $secret] = $this->login($accountId, $row);
        $session = null;
        $socket = null;
        try {
            $connector = new ExternalMailConnector(new ExternalMailAddressPolicy());
            $socket = $endpoint->security === 'implicit_tls'
                ? $connector->connectImplicitTls($endpoint) : $connector->connectStartTls($endpoint);
            $session = new SmtpSubmissionSession($socket, $endpoint, $sender);
            $session->authenticate($oauth ? 'oauth2' : 'password', $identity, $secret);
            $current = $this->snapshots->smtp($accountId, $revision);
            $currentEndpoint = (new MailSmtpAdmission($loadConfig(), $this->owner))->authorize($current, time());
            if ($row !== $current || $currentEndpoint != $endpoint) throw new RuntimeException('SMTP authorization changed.');
            return $session->submit($sender, $message['recipients'], $message['stream'], MailMimeComposer::WIRE_LIMIT);
        } finally {
            sodium_memzero($secret);
            if ($session !== null) $session->close();
            elseif (is_resource($socket)) fclose($socket);
        }
    }

    private function login(int $accountId, #[\SensitiveParameter] array $account): array
    {
        if ($account['provider'] === 'institutional') {
            $identity = getenv('ARCADECLOUD_MAIL_SES_SMTP_USERNAME');
            $secret = getenv('ARCADECLOUD_MAIL_SES_SMTP_PASSWORD');
            if (!is_string($identity) || $identity === '' || !is_string($secret) || $secret === '') {
                throw new RuntimeException('Institutional SMTP credentials unavailable.');
            }
            return [$identity, $secret];
        }
        return [
            $account['login_identity'] ?? $account['email'],
            $this->credentials->decrypt($this->owner, $accountId, $account['purpose'], $account['envelope']),
        ];
    }
}

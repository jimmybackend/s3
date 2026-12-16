<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use ArcadeCloud\Drive\Mail\Accounts\{MailAccountRepository, MailCredentialKeyFile, MailRuntimeSnapshotRepository};
use ArcadeCloud\Drive\Mail\Archive\MailArchiveStore;
use ArcadeCloud\Drive\Mail\MailRuntimeCapacity;
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig, MailSetupHttpGuard};
use ArcadeCloud\Drive\Security\SessionManager;
use mysqli;
use RuntimeException;
use Throwable;

final class MailSubmissionController
{
    public function __construct(
        private readonly mysqli $db,
        private readonly MailDriveAttachments $drive,
        private readonly ?MailArchiveStore $archive = null
    ) {
    }

    public function handle(SessionManager $session, array $server, array $post, array $files, callable $readBody): array
    {
        $session->start();
        try {
            $owner = $session->userId();
            if (!$session->isAuthenticated() || $owner < 1) throw new RuntimeException('Mail session unavailable.', 401);
            $type = strtolower(trim(explode(';', (string)($server['CONTENT_TYPE'] ?? ''), 2)[0]));
            $multipart = $type === 'multipart/form-data';
            if ($multipart) $server['CONTENT_TYPE'] = 'application/json';
            MailSetupHttpGuard::authorize($server, (string)$session->get('mail_submission_csrf', ''));
            $config = MailDesktopConfig::load();
            if (($config['enabled'] ?? false) !== true || ($config['submission_enabled'] ?? false) !== true) {
                throw new RuntimeException('Mail submission unavailable.', 503);
            }
            $body = $multipart ? ($post['request'] ?? null) : $readBody();
            if (!is_string($body) || strlen($body) > 1100000) throw new RuntimeException('Message request too large.', 413);
            try {
                $decoded = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
                if (!is_array($decoded)) throw new RuntimeException('Invalid JSON.');
                $input = $this->parse($decoded, $multipart);
            } catch (Throwable) {
                throw new RuntimeException('Invalid submission request.', 400);
            }
            if ($input['action'] === 'send') {
                $now = time();
                if ((int)$session->get('mail_submission_last_attempt', 0) > $now - 4) {
                    throw new RuntimeException('Mail submission busy.', 429);
                }
                $session->set('mail_submission_last_attempt', $now);
            }
        } finally {
            $session->closeWrite();
        }
        if ($input['action'] === 'accounts') return $this->accounts($config, $owner);
        if ($input['action'] === 'drive_files') return $this->drive->listing($owner, $input['folder'], $input['page']);
        $preferences = new MailComposePreferencesRepository($this->db, $owner);
        if ($input['action'] === 'contacts') return $preferences->contacts();
        if ($input['action'] === 'save_contact') {
            $preferences->saveContact($input['email'], $input['display_name']);
            return ['saved'=>true];
        }
        if ($input['action'] === 'edit_contact') {
            $preferences->editContact($input['original_email'], $input['email'], $input['display_name']);
            return ['saved'=>true];
        }
        if ($input['action'] === 'delete_contact') {
            return ['deleted'=>$preferences->deleteContact($input['email'])];
        }
        if ($input['action'] === 'signature') return ['signature'=>$preferences->signature($input['account'], $input['revision'])];
        if ($input['action'] === 'save_signature') {
            return ['signature'=>$preferences->saveSignature($input['account'], $input['revision'], $input['signature'])];
        }
        $drafts = new MailDraftRepository($this->db, $owner);
        if ($input['action'] === 'drafts') return $drafts->listing();
        if ($input['action'] === 'load_draft') return $drafts->load($input['submission_id']);
        if ($input['action'] === 'save_draft') {
            return $drafts->save($input['submission_id'], $input['account'], $input['revision'], $input['version'], $input['fields']);
        }
        if ($input['action'] === 'status') {
            return (new MailSubmissionRepository($this->db, $owner))->status($input['submission_id']) ?? ['outcome'=>'unrecorded'];
        }
        return (new MailRuntimeCapacity($this->db))->run($owner, function () use ($owner, $files, $input, $config): array {
            $attachments = $this->attachments($files);
            try {
                if ($input['drive_keys'] !== []) {
                    if (count($attachments) + count($input['drive_keys']) > 10) throw new RuntimeException('Too many attachments.', 413);
                    $remaining = MailMimeComposer::ATTACHMENT_LIMIT - array_sum(array_column($attachments, 'bytes'));
                    $attachments = [...$attachments, ...$this->drive->spool($owner, $input['drive_keys'], $remaining)];
                }
                $archive = ($config['runtime_enabled'] ?? false) === true && ($config['archive']['enabled'] ?? false) === true
                    ? $this->archive : null;
                return (new MailRuntimeSmtp($this->db, $owner, MailCredentialKeyFile::load(), $archive))->send(
                    $input['submission_id'], $input['account'], $input['revision'], $input['fields'], $attachments
                );
            } finally {
                foreach ($attachments as $attachment) fclose($attachment['stream']);
            }
        });
    }

    private function parse(array $input, bool $multipart): array
    {
        $action = $input['action'] ?? null;
        if (in_array($action, ['accounts','drafts','contacts'], true) && !$multipart && count($input) === 1) return $input;
        if (!$multipart && $action === 'drive_files' && count($input) === 3 && is_string($input['folder'] ?? null)
            && strlen($input['folder']) <= 1024 && is_int($input['page'] ?? null) && $input['page'] >= 1 && $input['page'] <= 1000) return $input;
        if (!$multipart && $action === 'save_contact' && count($input) === 3
            && is_string($input['email'] ?? null) && is_string($input['display_name'] ?? null)) return $input;
        if (!$multipart && $action === 'edit_contact' && count($input) === 4
            && is_string($input['original_email'] ?? null) && is_string($input['email'] ?? null)
            && is_string($input['display_name'] ?? null)) return $input;
        if (!$multipart && $action === 'delete_contact' && count($input) === 2
            && is_string($input['email'] ?? null)) return $input;
        if (!$multipart && in_array($action, ['signature','save_signature'], true)) {
            $input = $this->accountContext($input);
            if ($action === 'signature' && count($input) === 3) return $input;
            if ($action === 'save_signature' && count($input) === 4 && is_string($input['signature'] ?? null)) return $input;
            throw new RuntimeException('Invalid signature action.');
        }
        $id = $input['submission_id'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/D', $id)) throw new RuntimeException('Invalid submission ID.');
        if (in_array($action, ['status','load_draft'], true) && !$multipart && count($input) === 2) return $input;
        if ($action === 'send') $input += ['drive_keys'=>[]];
        $send = $action === 'send' && $multipart && count($input) === 6;
        $save = $action === 'save_draft' && !$multipart && count($input) === 6
            && is_int($input['version'] ?? null) && $input['version'] >= 0 && $input['version'] < 4294967295;
        if ((!$send && !$save) || !is_array($input['fields'] ?? null)) throw new RuntimeException('Invalid submission action.');
        $input = $this->accountContext($input);
        if ($send) {
            $keys = $input['drive_keys'];
            if (!is_array($keys) || !array_is_list($keys) || count($keys) > 10) throw new RuntimeException('Invalid Drive attachment list.');
            foreach ($keys as $key) {
                if (!is_string($key) || $key === '' || strlen($key) > 1024 || preg_match('/[\x00-\x1f\x7f]/',$key)) {
                    throw new RuntimeException('Invalid Drive attachment key.');
                }
            }
            if (count($keys) !== count(array_unique($keys))) throw new RuntimeException('Duplicate Drive attachment.');
        }
        if (array_diff(array_keys($input['fields']), ['to','cc','bcc','subject','text','html','in_reply_to','references'])) {
            throw new RuntimeException('Invalid editable message field.');
        }
        foreach ($input['fields'] as $key => $value) {
            if (in_array($key, ['to','cc','bcc','references'], true)) {
                if (!is_array($value) || !array_is_list($value) || count($value) > 100) throw new RuntimeException('Invalid message list.');
                foreach ($value as $entry) {
                    if (!is_string($entry) || strlen($entry) > 254) throw new RuntimeException('Invalid message list value.');
                }
            } elseif (!is_string($value) || strlen($value) > 524288) {
                throw new RuntimeException('Invalid message field value.');
            }
        }
        return $input;
    }

    private function accountContext(array $input): array
    {
        foreach (['account','revision'] as $field) {
            $value = $input[$field] ?? null;
            if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) || (string)(int)$value !== $value) {
                throw new RuntimeException('Invalid account identity.');
            }
            $input[$field] = (int)$value;
        }
        return $input;
    }

    private function accounts(array $config, int $owner): array
    {
        $list = [];
        $snapshots = new MailRuntimeSnapshotRepository($this->db, $owner);
        $admission = new MailSmtpAdmission($config, $owner);
        $now = time();
        foreach ((new MailAccountRepository($this->db, $owner))->listAccounts() as $row) {
            if ($row['status'] !== 'ready') continue;
            if ($row['provider'] === 'institutional' && !MailRuntimeSmtp::institutionalCredentialsAvailable()) continue;
            try {
                $snapshot = $snapshots->smtp((int)$row['id'], (int)$row['config_revision']);
                $admission->authorize($snapshot, $now, true);
            } catch (RuntimeException) {
                continue;
            }
            $list[] = ['id'=>(string)$row['id'], 'revision'=>(string)$row['config_revision'], 'email'=>$row['email']];
        }
        return $list;
    }

    private function attachments(array $files): array
    {
        if ($files === []) return [];
        $uploads = $files['attachments'] ?? null;
        if (count($files) !== 1 || !is_array($uploads) || !is_array($uploads['name'] ?? null)
            || !array_is_list($uploads['name']) || count($uploads['name']) > 10) {
            throw new RuntimeException('Invalid attachment list.', 400);
        }
        $attachments = [];
        $total = 0;
        try {
            foreach ($uploads['name'] as $index => $filename) {
                $error = $uploads['error'][$index] ?? null;
                if ($error === UPLOAD_ERR_NO_FILE) continue;
                $path = $uploads['tmp_name'][$index] ?? null;
                $bytes = $uploads['size'][$index] ?? null;
                if ($error !== UPLOAD_ERR_OK || !is_string($filename) || !is_string($path)
                    || !is_int($bytes) || $bytes < 0 || $bytes > MailMimeComposer::ATTACHMENT_LIMIT - $total || !is_uploaded_file($path)) {
                    throw new RuntimeException('Invalid attachment.', 413);
                }
                $stream = fopen($path, 'rb');
                if ($stream === false) throw new RuntimeException('Attachment unavailable.');
                $attachments[] = ['filename'=>$filename, 'stream'=>$stream, 'bytes'=>$bytes];
                $total += $bytes;
            }
            return $attachments;
        } catch (Throwable $error) {
            foreach ($attachments as $attachment) fclose($attachment['stream']);
            throw $error;
        }
    }
}

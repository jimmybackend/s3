<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig,MailOAuthRefreshCoordinator,MailProviderCatalog};
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,ExternalMailConnector,ExternalMailAddressPolicy,InstitutionalImapConnector,ReadOnlyImapSession,ImapTransport,MailMessageReader,MailparseMimeDecoder,WritableImapSession};
use ArcadeCloud\Drive\Mail\MailReaderUnavailable;
use mysqli;
use RuntimeException;

/** Internal bounded read operations. No HTTP wiring or persistent sessions.
 * Caller must enforce authenticated owner, worker isolation and rate limits.
 * Configuration is reloaded before connection and before returning results.
 */
final class MailRuntimeImap
{
    private MailRuntimeSnapshotRepository $snapshots;
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher)
    {
        $this->snapshots=new MailRuntimeSnapshotRepository($db,$ownerId);
    }

    public function folders(int $id,int $revision):array
    {
        return $this->run($id,$revision,static fn(ImapTransport $session):array=>$session->folders());
    }

    public function summaries(int $id,int $revision,string $mailbox,?int $beforeUid,int $limit):array
    {
        if ($limit<1 || $limit>100 || $mailbox==='' || strlen($mailbox)>512
            || preg_match('/[^\x20-\x7e]/',$mailbox)
            || ($beforeUid!==null && ($beforeUid<1 || $beforeUid>4294967295))) throw new RuntimeException('Invalid mailbox page.');
        return $this->run($id,$revision,static fn(ImapTransport $session):array=>$session->summaries($mailbox,$beforeUid,$limit));
    }

    public function summaryPage(int $id, int $revision, string $mailbox, ?int $beforeUid, ?int $uidValidity, int $limit, string $search = '', string $filter = 'all'): array
    {
        ReadOnlyImapSession::validatePage($mailbox, $beforeUid, $uidValidity, $limit);
        ReadOnlyImapSession::validateSearch($search, $filter);
        return $this->run($id, $revision, static fn(ImapTransport $session): array =>
            $session->summaryPage($mailbox, $beforeUid, $uidValidity, $limit, $search, $filter));
    }

    public function preview(int $id, int $revision, string $mailbox, int $uidValidity, int $uid): array
    {
        if (!class_exists(\Dom\HTMLDocument::class)) throw new MailReaderUnavailable('dom');
        return $this->messageOperation($id, $revision, $mailbox, $uidValidity, $uid,
            static fn(MailMessageReader $reader, mixed $source): array => $reader->preview($source), true);
    }

    public function attachment(int $id, int $revision, string $mailbox, int $uidValidity, int $uid, string $partId): array
    {
        if (!preg_match('/\A1(?:\.[1-9][0-9]*){0,11}\z/D', $partId) || strlen($partId) > 96) {
            throw new RuntimeException('Invalid MIME part.');
        }
        $destination = tmpfile();
        if ($destination === false) throw new RuntimeException('Attachment spool unavailable.');
        try {
            $attachment = $this->messageOperation($id, $revision, $mailbox, $uidValidity, $uid,
                static fn(MailMessageReader $reader, mixed $source): array => $reader->extractAttachment($source, $partId, $destination));
            return $attachment + ['stream'=>$destination];
        } catch (\Throwable $error) {
            fclose($destination);
            throw $error;
        }
    }

    private function messageOperation(int $id, int $revision, string $mailbox, int $uidValidity, int $uid, callable $read, bool $markViewed = false): array
    {
        ReadOnlyImapSession::validatePage($mailbox, $uid, $uidValidity, 1);
        foreach (['mailparse', 'mbstring'] as $extension) {
            if (!extension_loaded($extension)) throw new MailReaderUnavailable($extension);
        }
        return $this->run($id, $revision, static function (ImapTransport $session) use ($mailbox, $uidValidity, $uid, $read, $markViewed): array {
            $source = tmpfile();
            if ($source === false) throw new RuntimeException('Mail message spool unavailable.');
            try {
                $session->fetchRaw($mailbox, $uidValidity, $uid, $source, MailMessageReader::RAW_LIMIT);
                rewind($source);
                $result = $read(new MailMessageReader(new MailparseMimeDecoder()), $source);
                if ($markViewed && $session instanceof WritableImapSession) {
                    try {
                        $session->updateMessages($mailbox, $uidValidity, [$uid], 'read', null);
                        $result['seen'] = true;
                    } catch (RuntimeException) {
                        $result['seen'] = false;
                    }
                }
                return $result;
            } finally {
                fclose($source);
            }
        }, $markViewed);
    }

    public function archiveWindow(int $id, int $revision, string $mailbox, ?int $validity, int $after): array
    {
        return $this->run($id, $revision, static function (ImapTransport $session) use ($mailbox, $validity, $after): array {
            if (!$session instanceof ReadOnlyImapSession) throw new RuntimeException('Archive IMAP session unavailable.');
            return $session->archiveWindow($mailbox, $validity, $after);
        });
    }

    public function exportEml(int $id, int $revision, string $mailbox, int $uidValidity, int $uid): array
    {
        ReadOnlyImapSession::validatePage($mailbox, $uid, $uidValidity, 1);
        $source = tmpfile();
        if ($source === false) throw new RuntimeException('Mail EML spool unavailable.');
        try {
            $data = $this->run($id, $revision, static function (ImapTransport $session) use ($mailbox, $uidValidity, $uid, $source): array {
                $kind = 'received';
                foreach ($session->folders() as $folder) {
                    if ($folder['name'] === $mailbox && $folder['role'] === 'sent') $kind = 'sent';
                }
                $session->fetchRaw($mailbox, $uidValidity, $uid, $source, MailMessageReader::RAW_LIMIT);
                $length = ftell($source);
                if ($length === false || !rewind($source)) throw new RuntimeException('Mail EML spool unavailable.');
                return ['filename'=>'Correo-'.$uidValidity.'-'.$uid.'.eml', 'length'=>$length, 'kind'=>$kind];
            });
            return $data + ['stream'=>$source];
        } catch (\Throwable $error) {
            fclose($source);
            throw $error;
        }
    }

    public function updateMessages(int $id, int $revision, string $mailbox, int $uidValidity, array $uids, string $action, ?string $destination): array
    {
        WritableImapSession::validateAction($mailbox, $uidValidity, $uids, $action, $destination);
        return $this->run($id, $revision, static function (ImapTransport $session) use ($mailbox, $uidValidity, $uids, $action, $destination): array {
            if (!$session instanceof WritableImapSession) throw new RuntimeException('Writable IMAP session unavailable.');
            return $session->updateMessages($mailbox, $uidValidity, $uids, $action, $destination);
        }, true);
    }

    public function retainArchivedInbox(int $id, int $revision, int $validity, int $uid, string $digest, bool $apply): string
    {
        $result = $this->run($id, $revision,
            static function (ImapTransport $session) use ($validity, $uid, $digest, $apply): array {
                if (!$session instanceof WritableImapSession) throw new RuntimeException('Retention IMAP session unavailable.');
                return ['outcome'=>$session->retainArchivedInbox($validity, $uid, $digest, $apply)];
            }, true);
        return $result['outcome'];
    }

    public function sentCopy(int $id, int $revision, mixed $source, int $bytes, string $messageId): string
    {
        $result = $this->run($id, $revision, static function (ImapTransport $session) use ($source, $bytes, $messageId): array {
            if (!$session instanceof WritableImapSession) throw new RuntimeException('Writable IMAP session unavailable.');
            return ['sent_copy'=>$session->appendSent($source, $bytes, $messageId)];
        }, true);
        return $result['sent_copy'];
    }

    private function run(int $id, int $revision, callable $operation, bool $writable = false): array
    {
        return $this->coordinate($id,$revision,static fn():array=>MailDesktopConfig::load(),
            static function(string $provider,MailEndpoint $endpoint,string $mode,string $identity,#[\SensitiveParameter] string $secret) use ($writable): ImapTransport {
                if ($provider==='institutional') $socket=(new InstitutionalImapConnector())->connect();
                else {
                    $connector=new ExternalMailConnector(new ExternalMailAddressPolicy());
                    $socket=$endpoint->security==='implicit_tls'?$connector->connectImplicitTls($endpoint):$connector->connectStartTls($endpoint);
                }
                $session=null;
                try {
                    $session=$writable ? new WritableImapSession($socket,$endpoint,$provider==='institutional') : new ReadOnlyImapSession($socket,$endpoint);
                    $session->authenticate($mode,$identity,$secret);
                    return $session;
                } catch (\Throwable $e) {
                    if ($session!==null) $session->close();
                    elseif (is_resource($socket)) fclose($socket);
                    throw $e;
                }
            }, $operation,
            fn(int $accountId, int $accountRevision, callable $loadConfig): array =>
                (new MailOAuthRefreshCoordinator($this->db, $this->ownerId, $this->cipher))
                    ->refreshRuntimeIfDue($accountId, $accountRevision, time(), $loadConfig));
    }

    /** Internal test seam. Callbacks are trusted code, never HTTP input. */
    public function coordinate(int $id,int $revision,callable $loadConfig,callable $connect,callable $operation,?callable $refresh=null):array
    {
        $row=$this->snapshots->imap($id,$revision);
        $provider=$row['provider'];
        $oauth=in_array($provider,['gmail','microsoft'],true);
        if ($oauth && $refresh !== null && is_int($row['expires_at']) && $row['expires_at'] <= time() + 120) {
            $refresh($id, $revision, $loadConfig);
            $row = $this->snapshots->imap($id, $revision);
        }
        $this->requireAllowed($row,$loadConfig());
        $identity=$row['email'];
        if ($provider==='custom') {
            if (!is_string($row['host']) || !is_int($row['port']) || !is_string($row['security'])
                || !is_string($row['login_identity']) || $row['login_identity']==='') throw new RuntimeException('IMAP endpoint unavailable.');
            $endpoint=new MailEndpoint($row['host'],$row['port'],'imap',$row['security']);
            $identity=$row['login_identity'];
        } else {
            $endpoint=(new MailProviderCatalog())->profile($provider)['imap'];
        }
        $this->assertCurrent($id,$revision,$row,$loadConfig);
        $secret=$this->cipher->decrypt($this->ownerId,$id,$row['purpose'],$row['envelope']);
        try {$session=$connect($provider,$endpoint,$oauth?'oauth2':'password',$identity,$secret);}
        finally {sodium_memzero($secret);}
        if (!$session instanceof ImapTransport) throw new RuntimeException('IMAP transport unavailable.');
        try {
            $this->assertCurrent($id,$revision,$row,$loadConfig);
            $result=$operation($session);
            if (!is_array($result)) throw new RuntimeException('Invalid IMAP result.');
            $this->assertCurrent($id,$revision,$row,$loadConfig);
            return $result;
        } finally {$session->close();}
    }

    private function assertCurrent(int $id,int $revision,#[\SensitiveParameter] array $expected,callable $loadConfig):void
    {
        $current=$this->snapshots->imap($id,$revision);
        if ($current!==$expected) throw new RuntimeException('Mail account changed.');
        $this->requireAllowed($current,$loadConfig());
    }

    private function requireAllowed(#[\SensitiveParameter] array $row,array $config):void
    {
        $oauth=in_array($row['provider'],['gmail','microsoft'],true);
        (new MailRuntimeAdmission($config,$this->ownerId))->requireImap($row,$oauth?$row:null,time());
        if ($row['purpose']!==($oauth?'oauth_access':'imap_password')) throw new RuntimeException('IMAP credential unavailable.');
        if (!$oauth && ($row['generation']!==null || $row['expires_at']!==null || $row['granted_scope']!==null)) throw new RuntimeException('Unexpected OAuth metadata.');
        if ($row['provider']!=='custom' && ($row['host']!==null || $row['port']!==null || $row['security']!==null || $row['login_identity']!==null))
            throw new RuntimeException('Unexpected fixed-provider endpoint.');
    }
}

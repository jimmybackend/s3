<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\{MailAccountRepository,MailCredentialRepository,MailCredentialCipher,MailCredentialKeyring};
use mysqli;
use RuntimeException;

/**
 * Offline adoption of an existing institutional mailbox, not mailbox provisioning.
 * The entitlement list must be supplied by trusted server-side administration for
 * this authenticated owner, never from HTTP input or domain membership alone.
 * No SMTP secret, network request, ready transition, or system account mutation.
 */
final class MailInstitutionalAccountSetup
{
    private array $entitlements=[];
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher,private MailSetupAvailability $availability,array $authorizedMailboxes)
    {
        if ($ownerId<1 || $ownerId>2147483647 || count($authorizedMailboxes)>100) throw new RuntimeException('Invalid institutional entitlement context.');
        foreach ($authorizedMailboxes as $email) {
            if (!is_string($email)) throw new RuntimeException('Invalid institutional mailbox entitlement.');
            $this->entitlements[$this->normalize($email)]=true;
        }
    }

    private function normalize(string $email):string
    {
        if (strlen($email)>254 || preg_match('/[^\x21-\x7e]/',$email) || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid institutional mailbox.');
        $at=strrpos($email,'@');
        return substr($email,0,$at+1).strtolower(substr($email,$at+1));
    }

    /** Requires a dedicated connection with no outer transaction. */
    public function adopt(string $email,#[\SensitiveParameter] string $password):int
    {
        $this->availability->requireAvailable('institutional');
        $email=$this->normalize($email);
        if (!isset($this->entitlements[$email])) throw new RuntimeException('Institutional mailbox unavailable.');
        if ($password==='' || strlen($password)>16384 || str_contains($password,"\0")) throw new RuntimeException('Invalid mailbox credential.');
        if (!$this->db->begin_transaction()) throw new RuntimeException('Institutional setup transaction unavailable.');
        try {
            $id=(new MailAccountRepository($this->db,$this->ownerId))->createPending($email,'institutional');
            (new MailCredentialRepository($this->db,$this->ownerId,$this->cipher))->store($id,'imap_password',$password,1);
            if (!$this->db->commit()) throw new RuntimeException('Institutional setup commit failed.');
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new RuntimeException('Institutional mailbox setup failed.');
        }
    }
}

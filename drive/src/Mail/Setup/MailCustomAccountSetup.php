<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\{MailAccountRepository,MailAccountResetRepository,MailEndpointRepository,MailCredentialRepository,MailCredentialCipher,MailCredentialKeyring};
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use mysqli;
use RuntimeException;

/** Atomic new-account setup only; no network access or ready transition.
 * Requires an authenticated owner and a dedicated connection outside any transaction.
 */
final class MailCustomAccountSetup
{
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher,private MailSetupAvailability $availability)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    /** Replace both endpoints and credentials atomically; never reuse a secret for a changed destination. */
    public function edit(int $id, int $revision, MailEndpoint $imap, string $imapLogin, #[\SensitiveParameter] string $imapPassword, MailEndpoint $smtp, string $smtpLogin, #[\SensitiveParameter] string $smtpPassword): void
    {
        $this->availability->requireAvailable('custom');
        if ($imap->protocol!=='imap' || $smtp->protocol!=='smtp') throw new RuntimeException('Incorrect mail protocols.');
        foreach ([$imapPassword,$smtpPassword] as $password) {
            if ($password==='' || strlen($password)>16384 || str_contains($password,"\0")) throw new RuntimeException('Invalid mail password.');
        }
        (new MailAccountResetRepository($this->db,$this->ownerId))->resetCustom($id,$revision,function(int $next) use ($id,$imap,$imapLogin,$imapPassword,$smtp,$smtpLogin,$smtpPassword): void {
            $endpoints=new MailEndpointRepository($this->db,$this->ownerId);
            $credentials=new MailCredentialRepository($this->db,$this->ownerId,$this->cipher);
            $endpoints->store($id,$imap,$imapLogin,$next);
            $endpoints->store($id,$smtp,$smtpLogin,$next);
            $credentials->store($id,'imap_password',$imapPassword,$next);
            $credentials->store($id,'smtp_password',$smtpPassword,$next);
        });
    }

    public function create(string $email,MailEndpoint $imap,string $imapLogin,#[\SensitiveParameter] string $imapPassword,MailEndpoint $smtp,string $smtpLogin,#[\SensitiveParameter] string $smtpPassword):int
    {
        $this->availability->requireAvailable('custom');
        if ($imap->protocol!=='imap' || $smtp->protocol!=='smtp') throw new RuntimeException('Incorrect mail protocols.');
        foreach ([$imapLogin,$smtpLogin] as $login) {
            if ($login==='' || strlen($login)>254 || preg_match('/[^\x21-\x7e]/',$login)) throw new RuntimeException('Invalid mail login.');
        }
        foreach ([$imapPassword,$smtpPassword] as $password) {
            if ($password==='' || strlen($password)>16384 || str_contains($password,"\0")) throw new RuntimeException('Invalid mail password.');
        }
        if (!$this->db->begin_transaction()) throw new RuntimeException('Mail setup transaction unavailable.');
        try {
            $id=(new MailAccountRepository($this->db,$this->ownerId))->createPending($email,'custom');
            $endpoints=new MailEndpointRepository($this->db,$this->ownerId);
            $credentials=new MailCredentialRepository($this->db,$this->ownerId,$this->cipher);
            $endpoints->store($id,$imap,$imapLogin,1);
            $endpoints->store($id,$smtp,$smtpLogin,1);
            $credentials->store($id,'imap_password',$imapPassword,1);
            $credentials->store($id,'smtp_password',$smtpPassword,1);
            if (!$this->db->commit()) throw new RuntimeException('Mail setup commit failed.');
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollback();
            // Database diagnostics may contain sensitive data; do not propagate them.
            throw new RuntimeException('Custom mail setup failed.');
        }
    }
}

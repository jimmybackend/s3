<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use RuntimeException;

/** New writes use the active key; previous key IDs remain decrypt-only. */
final class MailCredentialKeyring
{
    /** @var array<string,MailCredentialCipher> */
    private array $ciphers=[];

    public function __construct(private readonly string $activeId,#[\SensitiveParameter] array $keys)
    {
        if (count($keys)<1 || count($keys)>8 || !isset($keys[$activeId])) throw new RuntimeException('Invalid mail credential keyring.');
        foreach ($keys as $id=>$key) {
            if (!is_string($id) || !is_string($key)) throw new RuntimeException('Invalid mail credential key.');
            $this->ciphers[$id]=new MailCredentialCipher($id,$key);
        }
    }

    public function activeKeyId(): string { return $this->activeId; }

    public function encrypt(int $ownerId,int $accountId,string $purpose,#[\SensitiveParameter] string $secret): string
    {
        return $this->ciphers[$this->activeId]->encrypt($ownerId,$accountId,$purpose,$secret);
    }

    public function decrypt(int $ownerId,int $accountId,string $purpose,#[\SensitiveParameter] string $envelope): string
    {
        if (strlen($envelope)>22000) throw new RuntimeException('Invalid credential envelope.');
        $parts=explode('.',$envelope,3);
        if (count($parts)!==3 || $parts[0]!=='v1' || !isset($this->ciphers[$parts[1]])) throw new RuntimeException('Unknown mail credential key.');
        return $this->ciphers[$parts[1]]->decrypt($ownerId,$accountId,$purpose,$envelope);
    }

    /** Return a new envelope only after authenticating the original context. No DB writes. */
    public function reencrypt(int $ownerId,int $accountId,string $purpose,#[\SensitiveParameter] string $envelope): string
    {
        $secret=$this->decrypt($ownerId,$accountId,$purpose,$envelope);
        try { return $this->encrypt($ownerId,$accountId,$purpose,$secret); }
        finally { sodium_memzero($secret); }
    }

    public function backupKey(int $ownerId, int $accountId, ?string $keyId = null): string
    {
        $keyId ??= $this->activeId;
        if (!isset($this->ciphers[$keyId])) throw new RuntimeException('Unknown mail backup key.');
        return $this->ciphers[$keyId]->backupKey($ownerId, $accountId);
    }

    public function __serialize(): array { throw new RuntimeException('Credential keyring cannot be serialized.'); }
    public function __unserialize(array $data): void { throw new RuntimeException('Credential keyring cannot be unserialized.'); }
    public function __debugInfo(): array { return ['activeId'=>$this->activeId,'keyIds'=>array_keys($this->ciphers)]; }
    private function __clone() {}
}

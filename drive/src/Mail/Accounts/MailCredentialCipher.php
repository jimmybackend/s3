<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use RuntimeException;

/** Authenticated encryption bound to immutable account ownership and credential purpose. */
final class MailCredentialCipher
{
    public function __construct(private readonly string $keyId, #[\SensitiveParameter] private string $key)
    {
        if (!extension_loaded('sodium') || !preg_match('/\A[a-zA-Z0-9_-]{1,32}\z/D',$keyId) || strlen($key)!==SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new RuntimeException('Mail credential key unavailable or invalid.');
        }
    }

    private function context(int $ownerId,int $accountId,string $purpose): string
    {
        if ($ownerId<1 || $accountId<1 || !in_array($purpose,['imap_password','smtp_password','oauth_access','oauth_refresh'],true)) throw new RuntimeException('Invalid credential context.');
        return 'arcadecloud-mail:v1:'.$this->keyId.':'.$ownerId.':'.$accountId.':'.$purpose;
    }

    public function encrypt(int $ownerId,int $accountId,string $purpose,#[\SensitiveParameter] string $secret): string
    {
        $aad=$this->context($ownerId,$accountId,$purpose);
        if ($secret==='' || strlen($secret)>16384) throw new RuntimeException('Invalid credential length.');
        $nonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher=sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret,$aad,$nonce,$this->key);
        return 'v1.'.$this->keyId.'.'.base64_encode($nonce.$cipher);
    }

    public function decrypt(int $ownerId,int $accountId,string $purpose,#[\SensitiveParameter] string $envelope): string
    {
        $aad=$this->context($ownerId,$accountId,$purpose);
        if (strlen($envelope)>22000) throw new RuntimeException('Invalid credential envelope.');
        $parts=explode('.',$envelope,3);
        if (count($parts)!==3 || $parts[0]!=='v1' || $parts[1]!==$this->keyId) throw new RuntimeException('Unsupported credential key or format.');
        $raw=base64_decode($parts[2],true);
        $n=SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($raw===false || base64_encode($raw)!==$parts[2] || strlen($raw)<=$n+SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) throw new RuntimeException('Invalid credential envelope.');
        $secret=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw,$n),$aad,substr($raw,0,$n),$this->key);
        if ($secret===false) throw new RuntimeException('Mail credential authentication failed.');
        return $secret;
    }

    public function backupKey(int $ownerId, int $accountId): string
    {
        if ($ownerId < 1 || $accountId < 1) throw new RuntimeException('Invalid mail backup key context.');
        return sodium_crypto_generichash(
            'arcadecloud-mail-backup:v1:'.$this->keyId.':'.$ownerId.':'.$accountId,
            $this->key,
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,
        );
    }

    public function __serialize(): array { throw new RuntimeException('Credential cipher cannot be serialized.'); }
    public function __unserialize(array $data): void { throw new RuntimeException('Credential cipher cannot be unserialized.'); }
    public function __debugInfo(): array { return ['keyId'=>$this->keyId]; }
    private function __clone() {}
    public function __destruct() { if (isset($this->key) && function_exists('sodium_memzero')) sodium_memzero($this->key); }
}

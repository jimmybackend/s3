<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use ArcadeCloud\Drive\Mail\Accounts\MailAccountRepository;
use mysqli;
use RuntimeException;

/** Owner-scoped lookup or pending registration; existing accounts are never overwritten. */
final class MailOAuthDesktopAccount
{
    public function __construct(private mysqli $db,private readonly int $owner)
    {
        if ($owner<1 || $owner>2147483647) throw new RuntimeException('Invalid mail owner.');
    }
    public function resolve(string $email,string $provider):array
    {
        if (!in_array($provider,['gmail','microsoft'],true) || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || preg_match('/[^\x21-\x7e]/',$email)) throw new RuntimeException('Invalid mail account.');
        $at=strrpos($email,'@');
        $email=substr($email,0,$at+1).strtolower(substr($email,$at+1));
        $owner=$this->owner;
        $s=$this->db->prepare("SELECT a.id,a.provider,a.status,a.config_revision FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo' WHERE a.owner_id=? AND a.email=?");
        if (!$s) throw new RuntimeException('OAuth account lookup unavailable.');
        try {
            $s->bind_param('is',$owner,$email);
            if (!$s->execute()) throw new RuntimeException('OAuth account lookup failed.');
            $row=$s->get_result()->fetch_assoc();
        } finally {$s->close();}
        if ($row) {
            if ($row['provider']!==$provider || !in_array($row['status'],['pending','reauth_required'],true)) throw new RuntimeException('OAuth account unavailable.');
            return ['id'=>(int)$row['id'],'revision'=>(int)$row['config_revision']];
        }
        return ['id'=>(new MailAccountRepository($this->db,$owner))->createPending($email,$provider),'revision'=>1];
    }
}

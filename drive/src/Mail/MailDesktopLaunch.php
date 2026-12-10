<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Mail\Accounts\MailAccountRepository;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use mysqli;
use RuntimeException;

/** Read-only desktop entry; invoked exclusively inside authenticated mail iframe. */
final class MailDesktopLaunch
{
    public function load(mysqli $db,int $owner):array
    {
        return $this->resolve($owner,static fn():array=>MailDesktopConfig::load(),
            static function()use($db,$owner):array {
                $s=$db->prepare("SELECT id FROM Users WHERE id=? AND userstatus='Activo'");
                if (!$s) throw new RuntimeException('Mail owner lookup unavailable.');
                try {
                    $s->bind_param('i',$owner);
                    if (!$s->execute() || !$s->get_result()->fetch_row()) throw new RuntimeException('Mail owner unavailable.');
                } finally {$s->close();}
                $repo=new MailAccountRepository($db,$owner);
                $all=$repo->listAccounts(null,100);
                // Reject oversized lists rather than silently choose an incorrect launch view.
                if (count($all)===100 && $repo->listAccounts($all[99]['id'],1)!==[]) throw new RuntimeException('Mail account limit exceeded.');
                return $all;
            });
    }

    /** Trusted test seam. Never interpret failed lookups as an empty account list. */
    public function resolve(int $owner,callable $config,callable $accounts):array
    {
        $empty=['view'=>'inbox','accounts'=>[],'state'=>'unavailable'];
        if ($owner<1) return $empty;
        try {
            $settings=$config();
            if (($settings['schema_version']??null)!==1 || !is_bool($settings['enabled']??null)) return $empty;
            if (!$settings['enabled']) return ['view'=>'inbox','accounts'=>[],'state'=>'disabled'];
            $rows=$accounts();
            if (!is_array($rows) || count($rows)>100) return $empty;
            $policy=(new MailLaunchPolicy())->resolve($owner,$rows);
            $safe=[];
            foreach ($rows as $row) {
                if (!is_string($row['email']??null) || strlen($row['email'])>254 || !filter_var($row['email'],FILTER_VALIDATE_EMAIL)
                    || !in_array($row['provider']??null,['institutional','custom','gmail','microsoft'],true)) throw new RuntimeException('Invalid mail account metadata.');
                $safe[]=['id'=>(string)$row['id'],'revision'=>(string)($row['config_revision'] ?? 1),'email'=>$row['email'],'provider'=>$row['provider'],'status'=>$row['status']];
            }
            return ['view'=>$policy['view'],'accounts'=>$safe,'state'=>'available'];
        } catch (\Throwable) {return $empty;}
    }
}

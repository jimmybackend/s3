<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use mysqli;
use RuntimeException;

/** Shared exclusion for provider-side exchange and refresh. Dedicated nonpersistent connection. */
final class MailOAuthAccountLock
{
    private string $name;
    public function __construct(private mysqli $db,int $owner,int $account)
    {
        if ($owner<1 || $account<1) throw new RuntimeException('Invalid OAuth lock context.');
        $row=$db->query('SELECT DATABASE() AS db_name')->fetch_assoc();
        if (empty($row['db_name'])) throw new RuntimeException('OAuth database unavailable.');
        $this->name='mail-refresh:'.substr(hash('sha256',$row['db_name'].':'.$owner.':'.$account),0,48);
    }
    private function query(string $sql):?int
    {
        $s=$this->db->prepare($sql);
        try {
            $s->bind_param('s',$this->name);
            if (!$s->execute()) throw new RuntimeException('OAuth lock query failed.');
            $row=$s->get_result()->fetch_row();
            return isset($row[0])?(int)$row[0]:null;
        } finally {$s->close();}
    }
    public function acquire():bool
    {
        if ($this->held()) throw new RuntimeException('Recursive OAuth operation denied.');
        $value=$this->query('SELECT GET_LOCK(?,0)');
        if ($value===null) throw new RuntimeException('OAuth lock unavailable.');
        return $value===1;
    }
    public function held():bool {return $this->query('SELECT IS_USED_LOCK(?) = CONNECTION_ID()')===1;}
    public function release():void {$this->query('SELECT RELEASE_LOCK(?)');}
}

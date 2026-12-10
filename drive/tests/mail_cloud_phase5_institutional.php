<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Setup/MailInstitutionalEntitlements.php';
use ArcadeCloud\Drive\Mail\Setup\MailInstitutionalEntitlements as Ent;
function check(bool $ok):void {if(!$ok) throw new RuntimeException('Institutional entitlement contract failed');}
$config=['enabled'=>true,'desktop_setup_enabled'=>true,'providers'=>['institutional'=>true],'institutional_entitlements'=>[1=>['one@EXAMPLE.org'],2=>['two@example.org']]];
check(Ent::forOwner($config,1)===['one@example.org']);
check(Ent::forOwner($config,2)===['two@example.org']);
check(Ent::forOwner($config,3)===[]);
check(Ent::forOwner(array_replace($config,['desktop_setup_enabled'=>false]),1)===[]);
foreach ([[1=>['one@example.org'],2=>['ONE@example.org']],[1=>['invalid']],['bad'=>['one@example.org']]] as $map) {
    $denied=false;
    try {Ent::forOwner(array_replace($config,['institutional_entitlements'=>$map]),1);}
    catch(RuntimeException){$denied=true;}
    check($denied);
}
echo "Institutional entitlement contract passed\n";

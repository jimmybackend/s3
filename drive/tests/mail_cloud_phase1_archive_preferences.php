<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Mail/MailArchivePreferences.php';
use ArcadeCloud\Drive\Mail\MailArchivePreferences;
$p = new MailArchivePreferences();
function verify(bool $ok): void {
    if (!$ok) throw new RuntimeException('Archive preferences regression');
}
verify($p->enabledKinds([]) === []);
verify($p->normalize([])['backup_interval_hours'] === 168);
verify($p->enabledKinds(['received'=>true,'sent'=>true,'attachments'=>true,'periodic_backup'=>true]) === ['received','sent','attachment','backup']);
verify($p->enabledKinds(['attachments'=>true]) === ['attachment']);
foreach ([['received'=>'false'], ['backup_interval_hours'=>1], ['backup_interval_hours'=>'24'], ['owner_id'=>3]] as $invalid) {
    try {
        $p->normalize($invalid);
        throw new RuntimeException('Invalid preferences accepted');
    } catch (InvalidArgumentException $expected) {}
}
echo "Mail archive preferences contract passed\n";

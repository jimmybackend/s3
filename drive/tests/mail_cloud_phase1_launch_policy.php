<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Mail/MailLaunchPolicy.php';
use ArcadeCloud\Drive\Mail\MailLaunchPolicy;
$p = new MailLaunchPolicy();
function verify(bool $value): void {
    if (!$value) throw new RuntimeException('Mail launch policy regression');
}
verify($p->resolve(2, [])['view'] === 'setup');
$ready = ['owner_id'=>2, 'id'=>10, 'status'=>'ready'];
$expired = ['owner_id'=>2, 'id'=>11, 'status'=>'reauth_required'];
$disabled = ['owner_id'=>2, 'id'=>12, 'status'=>'disabled'];
$result = $p->resolve(2, [$ready, $expired, $disabled]);
verify($result['view'] === 'inbox');
verify($result['ready_account_ids'] === [10]);
verify($result['reauth_account_ids'] === [11]);
verify(in_array('add_account', $result['tools'], true));
verify($p->resolve(2, [$expired])['view'] === 'accounts');
verify($p->resolve(2, [$disabled])['view'] === 'accounts');
foreach ([[0, []], [3, [$ready]], [2, [$ready, $ready]], [2, [['owner_id'=>2,'id'=>9,'status'=>'invalid']]]] as $args) {
    try {
        $p->resolve(...$args);
        throw new RuntimeException('Invalid account accepted');
    } catch (InvalidArgumentException $expected) {}
}
echo "Mail launch policy contract passed\n";

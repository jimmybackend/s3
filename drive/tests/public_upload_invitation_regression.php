<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Sharing/ShareException.php';
require_once __DIR__ . '/../src/Sharing/ShareTokenStore.php';
require_once __DIR__ . '/../src/Storage/StorageObjectNameCodec.php';
require_once __DIR__ . '/../src/Upload/PublicUploadInvitation.php';

use ArcadeCloud\Drive\Sharing\ShareTokenStore;
use ArcadeCloud\Drive\Upload\PublicUploadInvitation;

function checkInvitation(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$file = tempnam(sys_get_temp_dir(), 'upload-invite-');
try {
    $store = new ShareTokenStore($file);
    $invitations = new PublicUploadInvitation($store);
    $first = $invitations->issue(7, 'Expediente 12-2026');
    $second = $invitations->issue(8, 'Expediente 12-2026');
    $scope = $invitations->find($first);
    $direct = PublicUploadInvitation::folderScope(8, 'Expediente 12-2026');
    checkInvitation($direct['user_id'] === 8 && $direct['label'] === 'Expediente 12-2026'
        && $direct['folder'] !== $scope['folder'], 'A direct selection keeps the recipient in an independent folder.');
    checkInvitation($scope['user_id'] === 7 && $scope['label'] === 'Expediente 12-2026', 'The grant determines the recipient and reference.');
    checkInvitation($invitations->find($second)['folder'] !== $scope['folder'], 'Same labels do not share a storage folder.');
    checkInvitation($invitations->find($first . '7') === null, 'Modified link is invalid.');
    $expired = $store->create(['user_id' => 7, 'expira' => gmdate(DATE_ATOM, time() - 60)]);
    checkInvitation($invitations->find($expired) === null, 'Expired link is invalid.');
    try {
        $invitations->issue(7, '../../other-folder');
        throw new LogicException('Unexpected folder name accepted.');
    } catch (RuntimeException $error) {
        checkInvitation($error->getCode() === 400, 'A path cannot be used as a reference.');
    }
    echo "Public upload invitation regression: OK\n";
} finally {
    unlink($file);
}

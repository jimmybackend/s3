<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Storage/UserStoragePath.php';
require_once __DIR__ . '/../src/Mail/MailArchiveLayout.php';

use ArcadeCloud\Drive\Storage\UserStoragePath;
use ArcadeCloud\Drive\Mail\MailArchiveLayout;

if (!class_exists('Config', false)) {
    class Config { const RUTA_RAIZ = 'Data/'; }
}
$layout = new MailArchiveLayout(new UserStoragePath());
function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Mail archive layout regression');
}
check($layout->destination(1, 9, 'message') === ['root' => 'Data/', 'folders' => ['Email', 'Cuenta-9', 'Correos']]);
check($layout->destination(2, 9, 'attachment') === ['root' => 'Data2/', 'folders' => ['Email', 'Cuenta-9', 'Adjuntos']]);
check($layout->destination(3, 9, 'message')['root'] === 'Data3/');
check($layout->destination(2, 9, 'received')['folders'] === ['Email', 'Cuenta-9', 'Correos', 'Recibidos']);
check($layout->destination(2, 9, 'sent')['folders'] === ['Email', 'Cuenta-9', 'Correos', 'Enviados']);
check($layout->destination(2, 9, 'backup') === ['root'=>'Data2/', 'folders'=>['Email','Cuenta-9','Respaldos']]);
foreach ([[0, 9, 'message'], [2, 0, 'attachment'], [2, 9, '../Data3/']] as $args) {
    try {
        $layout->destination(...$args);
        throw new RuntimeException('Invalid input accepted');
    } catch (InvalidArgumentException $expected) {}
}
echo "Mail archive layout contract passed\n";

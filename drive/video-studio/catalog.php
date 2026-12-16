<?php
declare(strict_types=1);
use ArcadeCloud\Drive\View\FileViewHelper;
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    http_response_code(401);
    echo '{"ok":false,"error":"Sesión no disponible."}';
    exit;
}
$owner=$session->userId();
$session->closeWrite();
try {
    $q=is_string($_GET['q']??null)?trim($_GET['q']):'';
    if(strlen($q)>200) throw new RuntimeException('Búsqueda demasiado larga.');
    $page=max(1,min(1000,(int)($_GET['page']??1)));
    $offset=($page-1)*30;
    $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';
    $audio=($_GET['type']??'')==='audio';
    $extensionFilter=$audio ? "LOWER(SUBSTRING_INDEX(Nombre,'.',-1)) IN ('mp3','wav','m4a','aac','flac','ogg')" : "LOWER(SUBSTRING_INDEX(Nombre,'.',-1))='mp4'";
    $stmt=$app->db()->prepare("SELECT Nombre,Ruta,Encriptado,Tamano,AccessType,PasswordHash,SecureHint FROM FileS3 WHERE user_id_=? AND Found=1 AND ($extensionFilter) AND LOWER(Nombre) LIKE LOWER(?) ESCAPE '!' ORDER BY id_ DESC LIMIT 31 OFFSET ?");
    if(!$stmt) throw new RuntimeException('No se pudo consultar el catálogo.');
    $stmt->bind_param('isi',$owner,$pattern,$offset);
    $stmt->execute();
    $rows=$stmt->get_result();
    $items=[];$count=0;
    while($row=$rows->fetch_assoc()){
        if(++$count>30) break;
        if(FileViewHelper::isLocked($row)) continue;
        $key=FileViewHelper::buildS3Key((string)$row['Ruta'],(string)$row['Encriptado']);
        if($key==='') continue;
        $items[]=['key'=>$key,'name'=>(string)$row['Nombre'],'bytes'=>max(0,(int)$row['Tamano'])];
    }
    $stmt->close();
    echo json_encode(['ok'=>true,'items'=>$items,'page'=>$page,'more'=>$count>30],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    error_log('[Video Studio catalog] '.$e->getMessage());
    http_response_code(400);
    echo '{"ok":false,"error":"No se pudo consultar el catálogo."}';
}

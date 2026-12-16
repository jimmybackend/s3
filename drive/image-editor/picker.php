<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\View\FileViewHelper;
$app=ApplicationKernel::app();
$session=$app->session();
$session->start();
$user=$session->isAuthenticated()?$session->userId():0;
$session->closeWrite();
if($user<=0){http_response_code(401);exit('Sesión no disponible.');}
$q=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120,'UTF-8'):'';
$before=filter_var($_GET['before']??PHP_INT_MAX,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if($before===false)$before=PHP_INT_MAX;
$rows=[];$error=false;$next=null;
try{
    $stmt=$app->db()->prepare("SELECT id_,Nombre,Ruta,Encriptado,AccessType FROM FileS3 WHERE user_id_=? AND Found=1 AND id_<? AND COALESCE(AccessType,'normal')<>'secure' AND LOWER(SUBSTRING_INDEX(Nombre,'.',-1)) IN ('jpg','jpeg','png','webp','gif','bmp','avif') AND LOCATE(?,Nombre)>0 ORDER BY id_ DESC LIMIT 51");
    if(!$stmt)throw new RuntimeException('Consulta no disponible');
    try{
        $stmt->bind_param('iis',$user,$before,$q);
        if(!$stmt->execute())throw new RuntimeException('Consulta no disponible');
        $result=$stmt->get_result();
        $rows=$result->fetch_all(MYSQLI_ASSOC);
        if(count($rows)>50){array_pop($rows);$next=(int)end($rows)['id_'];}
    }finally{$stmt->close();}
}catch(Throwable $e){$error=true;error_log('[ImageEditor picker] '.get_class($e));}
$e=static fn($v)=>FileViewHelper::escape($v);
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Editor de imágenes</title><link rel="stylesheet" href="picker.css"></head>
<body><header><h1>ArcadeCloud Image Editor</h1><p>Selecciona una imagen de Mis datos.</p></header>
<main><form method="get" action="picker.php"><label for="q">Buscar por nombre</label><div class="search"><input id="q" name="q" maxlength="120" value="<?= $e($q) ?>" type="search"><button>Buscar</button><a href="picker.php">Limpiar</a></div></form>
<?php if($error): ?><p role="alert">No se pudo consultar Mis datos.</p><?php elseif(!$rows): ?><p>No se encontraron imágenes compatibles.</p><?php else: ?>
<ul><?php foreach($rows as $row): if(FileViewHelper::isLocked($row))continue; $key=FileViewHelper::buildS3Key((string)$row['Ruta'],(string)$row['Encriptado']); if($key===''||strlen($key)>1024)continue; ?>
<li><a href="index.php?key=<?= $e(rawurlencode($key)) ?>"><strong><?= $e($row['Nombre']) ?></strong><small><?= $e($row['Ruta']) ?></small></a></li>
<?php endforeach; ?></ul>
<?php if($next!==null): ?><a href="picker.php?<?= $e(http_build_query(['q'=>$q,'before'=>$next])) ?>">Más imágenes</a><?php endif; ?>
<?php endif; ?></main><footer>PNG · JPEG · WebP · GIF · BMP · AVIF. Los formatos animados se editan como una copia estática.</footer></body></html>

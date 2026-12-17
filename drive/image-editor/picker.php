<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\View\FileViewHelper;
$app=ApplicationKernel::app();
$session=$app->session();
$session->start();
$user=$session->isAuthenticated()?$session->userId():0;
$session->closeWrite();
if($user<=0){http_response_code(401);exit('Sesión no disponible.');}
use ArcadeCloud\Drive\Application\NativeDrivePolicy;
$root=$app->userStoragePath()->rootForUser($user);
$route=$root;$crumbs=[];$folders=[];$rows=[];$error=false;$next=null;$moreFolders=false;$labels=[];
$q=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120,'UTF-8'):'';
$global=$q!==''&&($_GET['scope']??'')==='all';
$before=filter_var($_GET['before']??PHP_INT_MAX,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:PHP_INT_MAX;
$fp=filter_var($_GET['folder_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]])?:1;
try{
    $requested=$_GET['route']??'';
    if(!is_string($requested)||strlen($requested)>1024)throw new RuntimeException('Ruta inválida');
    $route=NativeDrivePolicy::route($app->userStoragePath(),$user,$requested);
    $route=$app->uploadDestinationService()->resolve($user,$route);
    $crumbs=$app->folderQueryService()->breadcrumbsForUser($user,$route);
    if(!$global){
        $folders=$app->folderRepository()->listChildrenPage($user,$route,31,($fp-1)*30);
        if(count($folders)>30){array_pop($folders);$moreFolders=true;}
    }
    $sql="SELECT id_,Nombre,Ruta,Encriptado,AccessType,PasswordHash,Tamano,Fecha FROM FileS3 WHERE user_id_=? AND Found=1 AND id_<? AND COALESCE(AccessType,'normal')<>'secure' AND LOWER(SUBSTRING_INDEX(Nombre,'.',-1)) IN ('jpg','jpeg','png','webp','gif','bmp','avif') AND LOCATE(?,Nombre)>0";
    $sql.=$global?" AND LEFT(Ruta,CHAR_LENGTH(?))=?":" AND Ruta=?";
    $stmt=$app->db()->prepare($sql." ORDER BY id_ DESC LIMIT 51");
    if(!$stmt)throw new RuntimeException('Consulta no disponible');
    try{
        if($global)$stmt->bind_param('iisss',$user,$before,$q,$root,$root);
        else $stmt->bind_param('iiss',$user,$before,$q,$route);
        if(!$stmt->execute())throw new RuntimeException('Consulta no disponible');
        $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if(count($rows)>50){array_pop($rows);$next=(int)end($rows)['id_'];}
    }finally{$stmt->close();}
    $rows=array_values(array_filter($rows,static fn($row)=>!FileViewHelper::isLocked($row)&&!FileViewHelper::hasSecurity($row)));
    if($global)$labels=$app->folderQueryService()->displayPathsForUser($user,array_column($rows,'Ruta'));
}catch(Throwable $e){$error=true;error_log('[ImageEditor picker] '.get_class($e));}
$e=static fn($v)=>FileViewHelper::escape((string)$v);
$link=static fn(array $params)=>'picker.php?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$current=['route'=>$route,'q'=>$q,'scope'=>$global?'all':'folder','folder_page'=>$fp];
$parent=count($crumbs)>1?$crumbs[count($crumbs)-2]['route']:null;
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Abrir imagen</title><link rel="stylesheet" href="picker.css?v=<?= filemtime(__DIR__.'/picker.css') ?>"></head>
<body><nav class="menu" aria-label="Archivo"><a href="index.php">Volver al editor</a><a href="picker.php">Abrir imagen</a><span>Editor de imágenes</span></nav>
<header class="toolbar"><a class="tool" href="picker.php" title="Mis datos">⌂ <span>Mis datos</span></a><?php if($parent!==null): ?><a class="tool" href="<?= $e($link(['route'=>$parent])) ?>">↑ <span>Subir</span></a><?php endif; ?><a class="tool" href="<?= $e($link(['route'=>$route])) ?>">↻ <span>Actualizar</span></a></header>
<nav class="breadcrumbs" aria-label="Ubicación"><?php foreach($crumbs as $i=>$crumb): ?><?php if($i): ?><span aria-hidden="true">›</span><?php endif; ?><a href="<?= $e($link(['route'=>$crumb['route']])) ?>"><?= $e($i===0?'Mis datos':$crumb['label']) ?></a><?php endforeach; ?></nav>
<form class="search" method="get" action="picker.php"><input type="hidden" name="route" value="<?= $e($route) ?>"><input aria-label="Buscar imágenes" placeholder="Buscar imágenes por nombre" name="q" maxlength="120" value="<?= $e($q) ?>" type="search"><select name="scope" aria-label="Ámbito de búsqueda"><option value="folder">Esta carpeta</option><option value="all" <?= $global?'selected':'' ?>>Todos mis datos</option></select><button>Buscar</button><?php if($q!==''): ?><a class="tool" href="<?= $e($link(['route'=>$route])) ?>">Limpiar</a><?php endif; ?></form>
<main><h1><?= $global?'Resultados de búsqueda':'Abrir imagen' ?></h1>
<?php if($error): ?><p class="empty" role="alert">No se pudo consultar esta ubicación. <a href="picker.php">Volver a Mis datos</a></p><?php else: ?>
<div class="columns"><span>Nombre</span><span>Tipo / tamaño</span></div><ul class="items">
<?php foreach($folders as $folder): ?><li><a href="<?= $e($link(['route'=>$folder['Prefix']])) ?>"><span class="symbol folder" aria-hidden="true">▰</span><span class="name"><?= $e($folder['Nombre']) ?></span><span class="meta">Carpeta ›</span></a></li><?php endforeach; ?>
<?php foreach($rows as $row): $key=FileViewHelper::buildS3Key((string)$row['Ruta'],(string)$row['Encriptado']); if($key===''||strlen($key)>1024)continue; ?>
<li><a href="index.php?key=<?= $e(rawurlencode($key)) ?>"><img class="thumbnail" src="../thumb.php?key=<?= $e(rawurlencode($key)) ?>&amp;w=64&amp;h=64&amp;fit=contain" width="48" height="48" loading="lazy" decoding="async" alt=""><span class="name"><?= $e($row['Nombre']) ?><?php if($global): ?><small><?= $e($labels[$row['Ruta']]??'Mis datos') ?></small><?php endif; ?></span><span class="meta"><?= $e(strtoupper(pathinfo($row['Nombre'],PATHINFO_EXTENSION))) ?> · <?= $e(number_format((int)$row['Tamano']/1024,1)) ?> KB</span></a></li>
<?php endforeach; ?></ul>
<?php if(!$folders&&!$rows): ?><p class="empty">No hay imágenes compatibles en esta ubicación. Abre otra carpeta o busca en todos tus datos.</p><?php endif; ?>
<div class="pagination"><?php if($fp>1&&!$global): ?><a class="tool" href="<?= $e($link(array_replace($current,['folder_page'=>$fp-1,'before'=>$before]))) ?>">‹ Carpetas anteriores</a><?php endif; ?><?php if($moreFolders): ?><a class="tool" href="<?= $e($link(array_replace($current,['folder_page'=>$fp+1,'before'=>$before]))) ?>">Más carpetas ›</a><?php endif; ?><?php if($before!==PHP_INT_MAX): ?><a class="tool" href="<?= $e($link($current)) ?>">Primeras imágenes</a><?php endif; ?><?php if($next!==null): ?><a class="tool" href="<?= $e($link(array_replace($current,['before'=>$next]))) ?>">Más imágenes ›</a><?php endif; ?></div>
<?php endif; ?></main><footer><span>Amazon S3 · Mis datos</span><span>PNG · JPEG · WebP · GIF · BMP · AVIF</span></footer></body></html>

<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();$session->start();
$user=$session->isAuthenticated()?$session->userId():0;$session->closeWrite();
try{
    if($user<=0){http_response_code(401);throw new RuntimeException();}
    $input=$_GET['route']??'';
    if(!is_string($input)||strlen($input)>1024)throw new RuntimeException();
    $route=\ArcadeCloud\Drive\Application\NativeDrivePolicy::route($app->userStoragePath(),$user,$input);
    $route=$app->uploadDestinationService()->resolve($user,$route);
    $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);
    if($page===false)throw new RuntimeException();
    $rows=$app->folderRepository()->listChildrenPage($user,$route,31,($page-1)*30);
    $more=count($rows)>30;if($more)array_pop($rows);
    echo json_encode(['ok'=>true,'route'=>$route,'crumbs'=>$app->folderQueryService()->breadcrumbsForUser($user,$route),'folders'=>array_map(static fn($row)=>['route'=>$row['Prefix'],'name'=>$row['Nombre']],$rows),'page'=>$page,'more'=>$more],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){if(http_response_code()===200)http_response_code(400);echo '{"ok":false,"message":"Carpeta no disponible."}';}

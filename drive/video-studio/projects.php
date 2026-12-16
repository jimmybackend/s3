<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Media\VideoStudioProjectService;

ini_set('display_errors','0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    JsonResponse::send(['ok'=>false,'error'=>'Sesión no disponible.'],401);
}
$owner=$session->userId();
$csrf=(string)$session->get('upload_csrf','');
$session->closeWrite();
try {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    $service=new VideoStudioProjectService($app);
    if($method==='GET'){
        $id=$_GET['id']??'';
        if(!is_string($id)) throw new RuntimeException('Proyecto inválido.');
        $result=$id===''?['projects'=>$service->listProjects($owner)]:$service->load($owner,$id);
    } elseif($method==='POST'){
        $sent=(string)($_SERVER['HTTP_X_DRIVE_CSRF']??'');
        if($csrf===''||!hash_equals($csrf,$sent)) JsonResponse::send(['ok'=>false,'error'=>'Token CSRF inválido.'],403);
        $raw=file_get_contents('php://input',false,null,0,131073);
        if(!is_string($raw)||strlen($raw)>131072) JsonResponse::send(['ok'=>false,'error'=>'Proyecto demasiado grande.'],413);
        $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)) throw new RuntimeException('Proyecto inválido.');
        $result=$service->save($owner,$data);
    } else {
        header('Allow: GET, POST');
        JsonResponse::send(['ok'=>false,'error'=>'Método no permitido.'],405);
    }
    JsonResponse::send(['ok'=>true]+$result);
} catch(\Aws\Exception\AwsException $error){
    error_log('[Video Studio projects] '.$error->getAwsErrorCode());
    $conflict=in_array($error->getStatusCode(),[409,412],true);
    JsonResponse::send(['ok'=>false,'error'=>$conflict?'El proyecto cambió en otra ventana. Ábrelo nuevamente o guarda una copia.':'No se pudo acceder al almacenamiento de proyectos.'],$conflict?409:400);
} catch(Throwable $error){
    error_log('[Video Studio projects] '.$error->getMessage());
    JsonResponse::send(['ok'=>false,'error'=>'No se pudo guardar o recuperar el proyecto. Comprueba las escenas y sus permisos.'],400);
}

<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Media\ImageEditor\ImageExportPolicy;
use ArcadeCloud\Drive\Media\ImageEditor\ImageReplacementCoordinator;

final class ImageEditorSaveController extends AbstractJsonController
{
    public function save(): never
    {
        $mode='';
        try {
            $this->requirePost();
            $user=$this->guardAuthenticated();
            $this->requireDriveCsrf();
            $mode=$this->request->postString('mode');
            if(!in_array($mode,['copy','new','original','reconcile','restore'],true))JsonResponse::error('Modo no válido.',400);
            $key=$this->request->postString('key');
            if(($mode!=='new'&&$key==='')||($mode==='new'&&$key!=='')||strlen($key)>1024)JsonResponse::error('Archivo no válido.',400);
            $source=$mode==='new'?null:$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
            $nonce=$this->request->postString('request_id');
            if(!preg_match('/\A[a-f0-9]{32}\z/D',$nonce))JsonResponse::error('Solicitud inválida.',400);
            if(!in_array($mode,['copy','new'],true)){
                if(getenv('ARCADECLOUD_IMAGE_ORIGINAL_ENABLED')!=='1'||$user!==1||!str_starts_with((string)$source['_key'],'Data/'))JsonResponse::error('Sustitución no habilitada.',403);
                $coordinator=new ImageReplacementCoordinator($this->app);
                if($mode==='reconcile'){
                    $coordinator->reconcile($user,$key,$nonce);
                    JsonResponse::ok(['operation'=>$nonce]);
                }
                $etag=$this->request->postString('etag');
                $version=$this->request->postString('version_id');
                if(!preg_match('/\A"[a-fA-F0-9]+(?:-[0-9]+)?"\z/D',$etag)||strlen($etag)>256||$version===''||$version==='null'||strlen($version)>1024||!preg_match('/\A[\x21-\x7e]+\z/D',$version))JsonResponse::error('Versión original no verificable.',400);
                if($mode==='restore'){
                    $prior=$this->request->postString('prior_operation');
                    if(!preg_match('/\A[a-f0-9]{32}\z/D',$prior)||$prior===$nonce)JsonResponse::error('Respaldo inválido.',400);
                    $saved=$coordinator->restore($user,$key,$prior,$etag,$version,$nonce);
                    JsonResponse::ok(['operation'=>$nonce,'version_id'=>$saved['version'],'etag'=>$saved['etag']]);
                }
            }
            $route=null;
            if($mode==='copy'){
                // Derive the destination from the authenticated catalog, never from POST.
                $root=$this->app->userStoragePath()->rootForUser($user);
                $sourceRoute=rtrim((string)$source['Ruta'],'/').'/';
                $physicalRoute=substr((string)$source['_key'],0,strrpos((string)$source['_key'],'/')+1);
                if(!str_starts_with($sourceRoute,$root)||$sourceRoute!==$physicalRoute||$this->app->userStoragePath()->normalizeForUser($sourceRoute,$user)!==$sourceRoute)JsonResponse::error('Carpeta original no verificable.',400);
                $route=$this->app->uploadDestinationService()->resolve($user,$sourceRoute);
                if($route!==$sourceRoute)JsonResponse::error('Carpeta original no verificable.',400);
            }
            if($mode==='new'){
                $requested=$this->request->postString('route');
                if(strlen($requested)>1024)JsonResponse::error('Carpeta inválida.',400);
                $route=\ArcadeCloud\Drive\Application\NativeDrivePolicy::route($this->app->userStoragePath(),$user,$requested);
                $route=$this->app->uploadDestinationService()->resolve($user,$route);
            }
            $file=$this->request->files()['image']??null;
            if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))JsonResponse::error('Exportación no recibida.',400);
            $path=$file['tmp_name'];
            $info=ImageExportPolicy::inspect($path);
            if($mode==='original'){
                $saved=$coordinator->replace($user,$key,$etag,$version,$path,$nonce);
                JsonResponse::ok(['operation'=>$nonce,'version_id'=>$saved['version'],'etag'=>$saved['etag']]);
            }
            $stem=$this->request->postString('name');
            if($stem==='')$stem=$mode==='new'?'Dibujo':pathinfo((string)$source['Nombre'],PATHINFO_FILENAME);
            $stem=trim(preg_replace('/[^\pL\pN._ -]+/u','_',$stem)??'',' .');
            if($stem==='')$stem='Imagen';
            if($mode==='copy'&&!str_starts_with($stem,'copia-'))$stem='copia-'.$stem;
            $name=mb_substr($stem,0,180,'UTF-8').'.'.$info['extension'];
            $reserved='f_'.substr(hash('sha256',$user."\0".($mode==='new'?$route:$key)."\0".$nonce),0,16).'-'.$name;
            // Keep session serialization for same-session retries. Existing upload service
            // uses IfNoneMatch and reconciles matching SHA-256 on retry.
            $result=$this->app->singleUploadService()->upload($path,$name,$route,$user,$info['mime'],$info['size'],'unknown','image-editor',$reserved);
            JsonResponse::ok(['name'=>$name,'key'=>$result['key_s3'],'width'=>$info['width'],'height'=>$info['height'],'destination'=>$mode==='new'?'selected-folder':'source-folder'],201);
        }catch(\Throwable $error){
            $this->fail($error,$mode!=='copy' && (int)$error->getCode()===409?409:500,in_array($mode,['copy','new'],true)?'No se pudo guardar la imagen. El original no fue modificado.':'Operación no confirmada. No repitas la escritura; consulta su recuperación.');
        }
    }
}

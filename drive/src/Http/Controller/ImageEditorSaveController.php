<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Media\ImageEditor\ImageExportPolicy;
use RuntimeException;

final class ImageEditorSaveController extends AbstractJsonController
{
    public function save(): never
    {
        try {
            $this->requirePost();
            $user=$this->guardAuthenticated();
            $this->requireDriveCsrf();
            if($this->request->postString('mode')!=='copy')JsonResponse::error('Solo se permite guardar una copia.',400);
            $key=$this->request->postString('key');
            if($key===''||strlen($key)>1024)JsonResponse::error('Archivo no válido.',400);
            $source=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
            // Derive the destination from the authenticated catalog, never from POST.
            $root=$this->app->userStoragePath()->rootForUser($user);
            $sourceRoute=rtrim((string)$source['Ruta'],'/').'/';
            $physicalRoute=substr((string)$source['_key'],0,strrpos((string)$source['_key'],'/')+1);
            if(!str_starts_with($sourceRoute,$root)||$sourceRoute!==$physicalRoute||$this->app->userStoragePath()->normalizeForUser($sourceRoute,$user)!==$sourceRoute)JsonResponse::error('Carpeta original no verificable.',400);
            $route=$this->app->uploadDestinationService()->resolve($user,$sourceRoute);
            if($route!==$sourceRoute)JsonResponse::error('Carpeta original no verificable.',400);
            $file=$this->request->files()['image']??null;
            if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))JsonResponse::error('Exportación no recibida.',400);
            $path=$file['tmp_name'];
            $info=ImageExportPolicy::inspect($path);
            $stem=$this->request->postString('name');
            if($stem==='')$stem=pathinfo((string)$source['Nombre'],PATHINFO_FILENAME);
            $stem=trim(preg_replace('/[^\pL\pN._ -]+/u','_',$stem)??'',' .');
            if($stem==='')$stem='Imagen';
            if(!str_starts_with($stem,'copia-'))$stem='copia-'.$stem;
            $name=mb_substr($stem,0,180,'UTF-8').'.'.$info['extension'];
            $nonce=$this->request->postString('request_id');
            if(!preg_match('/\A[a-f0-9]{32}\z/D',$nonce))JsonResponse::error('Solicitud inválida.',400);
            $reserved='f_'.substr(hash('sha256',$user."\0".$key."\0".$nonce),0,16).'-'.$name;
            // Keep session serialization for same-session retries. Existing upload service
            // uses IfNoneMatch and reconciles matching SHA-256 on retry.
            $result=$this->app->singleUploadService()->upload($path,$name,$route,$user,$info['mime'],$info['size'],'unknown','image-editor',$reserved);
            JsonResponse::ok(['name'=>$name,'key'=>$result['key_s3'],'width'=>$info['width'],'height'=>$info['height'],'destination'=>'source-folder'],201);
        }catch(\Throwable $error){
            $this->fail($error,500,'No se pudo guardar la copia. El original no fue modificado.');
        }
    }
}

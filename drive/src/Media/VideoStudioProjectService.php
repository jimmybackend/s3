<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Media;

use ArcadeCloud\Drive\Core\DriveApplication;
use RuntimeException;

final class VideoStudioProjectService
{
    private const MAX_JSON = 131072;
    private const MAX_PROJECTS = 100;

    public function __construct(private DriveApplication $app) {}

    private function prefix(int $owner): string
    {
        if ($owner < 1) throw new RuntimeException('Usuario inválido.');
        return 'arcadecloud-video-studio-projects/' . $owner . '/';
    }

    private function key(int $owner, string $id): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $id)) throw new RuntimeException('Proyecto inválido.');
        return $this->prefix($owner) . $id . '.json';
    }

    public function listProjects(int $owner): array
    {
        $result = $this->app->s3()->listObjectsV2([
            'Bucket'=>$this->app->bucket(), 'Prefix'=>$this->prefix($owner),
            'MaxKeys'=>self::MAX_PROJECTS + 1,
        ]);
        $items = [];
        foreach ($result['Contents'] ?? [] as $entry) {
            $id = basename((string)$entry['Key'], '.json');
            if (!preg_match('/\A[a-f0-9]{32}\z/D', $id) || $entry['Key'] !== $this->key($owner,$id)) continue;
            $name = 'Proyecto ' . substr($id,0,8);
            try {
                $head = $this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$this->key($owner,$id)]);
                $encoded = $head['Metadata']['project-name'] ?? '';
                $decoded = base64_decode((string)$encoded,true);
                if (is_string($decoded) && $decoded !== '' && strlen($decoded)<=200 && preg_match('//u',$decoded)) $name=$decoded;
            } catch (\Throwable $error) {
                error_log('[Video Studio list] No se pudo leer metadata de proyecto.');
            }
            $items[] = ['id'=>$id, 'name'=>$name, 'updated_at'=>(string)$entry['LastModified']];
        }
        usort($items, static fn(array $a,array $b):int=>strcmp($b['updated_at'],$a['updated_at']));
        return $items;
    }

    private function normalize(int $owner,array $data): array
    {
        $name = $data['name'] ?? null;
        if (!is_string($name) || trim($name)==='' || strlen($name)>200 || preg_match('/[\x00-\x1f\x7f]/',$name)) {
            throw new RuntimeException('Nombre de proyecto inválido.');
        }
        $keys=$data['keys']??null;
        if (!is_array($keys) || !array_is_list($keys) || count($keys)>VideoStudioPlan::MAX_CLIPS) throw new RuntimeException('Escenas inválidas.');
        $transition=$data['transition']??'none';
        if (!in_array($transition,['none','fade','fadeblack','wipeleft','slideleft'],true)) throw new RuntimeException('Transición inválida.');
        $seconds=$data['seconds']??0.5;
        if (!is_numeric($seconds) || !is_finite((float)$seconds) || $seconds<0.1 || $seconds>2) throw new RuntimeException('Duración de transición inválida.');
        $edits=VideoStudioPlan::normalizeEdits($data['edits']??null,count($keys));
        $clips=[]; $total=0;
        foreach($keys as $i=>$key){
            if (!is_string($key)||strlen($key)>1024||trim($key)==='') throw new RuntimeException('Escena inválida.');
            $record=$this->app->fileRecordLocator()->requireReadableByKey($owner,$key);
            $size=(int)($record['Tamano']??0);
            if(strtolower(pathinfo((string)$record['Nombre'],PATHINFO_EXTENSION))!=='mp4'||$size<=0||$size>VideoStudioPlan::MAX_BYTES-$total) throw new RuntimeException('El proyecto contiene un video no admitido.');
            $total+=$size;
            $clips[]=['key'=>(string)$record['_key'],'name'=>(string)$record['Nombre'],'bytes'=>$size]+$edits[$i];
        }
        $music=VideoStudioPlan::normalizeMusic($data['music']??null);
        $musicInfo=null;
        if($music!==null){
            $record=$this->app->fileRecordLocator()->requireReadableByKey($owner,$music['key']);
            $size=(int)($record['Tamano']??0);
            if(!in_array(strtolower(pathinfo((string)$record['Nombre'],PATHINFO_EXTENSION)),VideoStudioPlan::MUSIC_EXTENSIONS,true)||$size<=0||$size>VideoStudioPlan::MAX_MUSIC_BYTES||$size>VideoStudioPlan::MAX_BYTES-$total) throw new RuntimeException('Pista musical no admitida.');
            $total+=$size;
            $music['key']=(string)$record['_key'];
            $musicInfo=$music+['name'=>(string)$record['Nombre'],'bytes'=>$size];
        }
        $visuals=VideoStudioVisualPlan::normalize($data['visuals']??null);
        $visualInfo=[];
        foreach($visuals as &$layer){
            $record=$this->app->fileRecordLocator()->requireReadableByKey($owner,$layer['key']);
            $size=VideoStudioVisualPlan::validateSource($layer,$record);
            if($size>VideoStudioPlan::MAX_BYTES-$total) throw new RuntimeException('El proyecto con capas supera 1 GB.');
            $total+=$size;
            $layer['key']=(string)$record['_key'];
            $visualInfo[]=$layer+['name'=>(string)$record['Nombre'],'bytes'=>$size];
        }
        unset($layer);
        return ['visuals'=>$visuals,'visual_info'=>$visualInfo,'texts'=>VideoStudioTextPlan::normalize($data['texts']??null),'quality'=>VideoStudioPlan::quality($data['quality']??'balanced'),'music'=>$music,'music_info'=>$musicInfo,'name'=>trim($name),'keys'=>array_column($clips,'key'),'edits'=>$edits,'transition'=>$transition,'seconds'=>(float)$seconds,'clips'=>$clips];
    }

    public function save(int $owner,array $data): array
    {
        $project=$this->normalize($owner,$data);
        $id=$data['id']??'';
        if (!is_string($id)) throw new RuntimeException('Proyecto inválido.');
        $etag=$data['etag']??'';
        $conditions=[];
        if($id===''){
            if(count($this->listProjects($owner))>=self::MAX_PROJECTS) throw new RuntimeException('Límite de proyectos alcanzado.');
            $id=bin2hex(random_bytes(16));
            $conditions=['IfNoneMatch'=>'*'];
        } else {
            $this->key($owner,$id);
            if(!is_string($etag)||!preg_match('/\A"[a-fA-F0-9-]{1,80}"\z/D',$etag)) throw new RuntimeException('Vuelve a abrir el proyecto antes de guardar.');
            $conditions=['IfMatch'=>$etag];
        }
        $manifest=['version'=>1,'id'=>$id,'updated_at'=>gmdate(DATE_ATOM)]+array_diff_key($project,['clips'=>true,'music_info'=>true,'visual_info'=>true]);
        $json=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(strlen($json)>self::MAX_JSON) throw new RuntimeException('Proyecto demasiado grande.');
        $result=$this->app->s3()->putObject([
            'Bucket'=>$this->app->bucket(),'Key'=>$this->key($owner,$id),'Body'=>$json,'ContentType'=>'application/json','Metadata'=>['project-name'=>base64_encode($project['name'])],
        ]+$conditions);
        return ['project'=>$manifest+['clips'=>$project['clips'],'music_info'=>$project['music_info'],'visual_info'=>$project['visual_info']],'etag'=>(string)$result['ETag']];
    }

    public function load(int $owner,string $id): array
    {
        $object=$this->app->s3()->getObject(['Bucket'=>$this->app->bucket(),'Key'=>$this->key($owner,$id),'Range'=>'bytes=0-'.self::MAX_JSON]);
        $raw=(string)$object['Body'];
        if(strlen($raw)>self::MAX_JSON) throw new RuntimeException('Proyecto demasiado grande.');
        $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)||($data['version']??null)!==1||($data['id']??null)!==$id) throw new RuntimeException('Proyecto inválido.');
        return ['project'=>['id'=>$id,'updated_at'=>(string)($data['updated_at']??'')]+$this->normalize($owner,$data),'etag'=>(string)$object['ETag']];
    }
}

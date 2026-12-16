<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

/** Read-only server-side catalog planning. No Lambda invocation or object writes. */
final class ZipCompressionPlan
{
    private const LIMIT=200;
    private const MAX_BYTES=268435456;
    private const MAX_FILE=67108864;
    public function __construct(private DriveApplication $app) {}

    public function build(int $userId,array $selection,string $destination,string $name): array
    {
        if ($userId<=0 || !array_is_list($selection) || count($selection)<1 || count($selection)>self::LIMIT) throw new RuntimeException('Selección inválida.');
        $destination=$this->route($userId,$destination);
        $this->assertFolder($userId,$destination);
        $this->segment($name);
        if (!str_ends_with(strtolower($name),'.zip')) throw new RuntimeException('Nombre ZIP inválido.');
        $this->assertAvailable($userId,$destination,$name);
        $basename=(new StorageObjectNameCodec())->createFileObjectName($name);
        StorageObjectNameCodec::assertS3KeyLength($destination.$basename);
        $entries=[]; $seen=[]; $total=0;
        foreach ($selection as $item) {
            if (!is_array($item)) throw new RuntimeException('Elemento inválido.');
            if (($item['kind']??null)==='file' && is_string($item['key']??null)) {
                $row=$this->app->fileRecordLocator()->requireReadableByKey($userId,$item['key']);
                $this->assertFolder($userId,$this->route($userId,(string)$row['Ruta']));
                $this->addFile($row,$this->segment((string)$row['Nombre']),$entries,$seen,$total);
            } elseif (($item['kind']??null)==='folder' && is_string($item['route']??null)) {
                $route=$this->route($userId,$item['route']);
                $folder=$this->assertFolder($userId,$route);
                if ($folder===null) throw new RuntimeException('Selecciona subcarpetas de la raíz.');
                $this->walk($userId,$route,$this->segment((string)$folder['Nombre']).'/',$entries,$seen,$total,1);
            } else throw new RuntimeException('Tipo de selección inválido.');
        }
        return ['user_id'=>$userId,'destination'=>$destination,'name'=>$name,'basename'=>$basename,'key'=>$destination.$basename,'entries'=>$entries,'total_bytes'=>$total,'selection'=>$selection];
    }

    private function route(int $userId,string $route): string
    {
        if ($route==='') throw new RuntimeException('Carpeta no seleccionada.');
        return $this->app->uploadDestinationService()->resolve($userId,NativeDrivePolicy::route($this->app->userStoragePath(),$userId,$route));
    }

    private function assertFolder(int $userId,string $route): ?array
    {
        $root=$this->app->userStoragePath()->rootForUser($userId);
        $cursor=$route; $first=null; $depth=0;
        while ($cursor!==$root) {
            if (++$depth>64 || !str_starts_with($cursor,$root)) throw new RuntimeException('Jerarquía inválida.');
            $stmt=$this->app->db()->prepare('SELECT Nombre,ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1 LIMIT 1');
            try {
                $stmt->bind_param('is',$userId,$cursor);
                if (!$stmt->execute()) throw new RuntimeException('Consulta fallida.');
                $row=$stmt->get_result()->fetch_assoc();
            } finally {$stmt->close();}
            if (!$row || !in_array($row['AccessType'],['normal','unlocked'],true)) throw new RuntimeException('Carpeta protegida o inexistente.');
            $first??=$row;
            $parent=(string)$row['ParentPrefix'];
            if (strlen($parent)>=strlen($cursor) || !str_starts_with($cursor,$parent)) throw new RuntimeException('Jerarquía inválida.');
            $cursor=$parent;
        }
        return $first;
    }

    private function walk(int $userId,string $route,string $name,array &$entries,array &$seen,int &$total,int $depth): void
    {
        if ($depth>32) throw new RuntimeException('Profundidad excesiva.');
        $this->assertFolder($userId,$route);
        $this->add(['name'=>$name,'directory'=>true,'bytes'=>0],$entries,$seen,$total);
        $state=$this->app->fileListService()->load($userId,$route,['pagina'=>1,'limite'=>100]);
        if ($state['total']>self::LIMIT-count($entries)) throw new RuntimeException('Demasiados archivos.');
        for ($page=1;$page<=$state['pages'];$page++) {
            if ($page>1) $state=$this->app->fileListService()->load($userId,$route,['pagina'=>$page,'limite'=>100]);
            foreach ($state['rows'] as $row) {
                $key=\ArcadeCloud\Drive\View\FileViewHelper::buildS3Key((string)$row['Ruta'],(string)$row['Encriptado']);
                $authorized=$this->app->fileRecordLocator()->requireReadableByKey($userId,$key);
                if ($authorized['Ruta']!==$route) throw new RuntimeException('Origen fuera de carpeta.');
                $this->addFile($authorized,$name.$this->segment((string)$authorized['Nombre']),$entries,$seen,$total);
            }
        }
        $children=$this->app->folderRepository()->listChildrenPage($userId,$route,100,0);
        for ($offset=0;$children!==[];$offset+=100) {
            foreach ($children as $child) {
                $next=$this->route($userId,(string)$child['Prefix']);
                if ($next===$route || !str_starts_with($next,$route)) throw new RuntimeException('Jerarquía inválida.');
                $this->walk($userId,$next,$name.$this->segment((string)$child['Nombre']).'/',$entries,$seen,$total,$depth+1);
            }
            if (count($children)<100) break;
            $children=$this->app->folderRepository()->listChildrenPage($userId,$route,100,$offset+100);
        }
    }

    private function addFile(array $row,string $name,array &$entries,array &$seen,int &$total): void
    {
        $key=(string)$row['_key'];
        $head=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$key]);
        $size=(int)$head['ContentLength']; $etag=(string)$head['ETag'];
        if ($size<0 || $size>self::MAX_FILE || $etag==='') throw new RuntimeException('Archivo excede límite piloto.');
        $this->add(['name'=>$name,'directory'=>false,'bytes'=>$size,'key'=>$key,'etag'=>$etag],$entries,$seen,$total);
    }

    private function add(array $entry,array &$entries,array &$seen,int &$total): void
    {
        $name=rtrim($entry['name'],'/');
        $fold=mb_strtolower($name,'UTF-8');
        if (strlen($name)>1024 || isset($seen[$fold])) throw new RuntimeException('Colisión de nombres ZIP.');
        foreach ($seen as $other=>$directory) {
            if ((!$directory && str_starts_with($fold,$other.'/')) || (!$entry['directory'] && str_starts_with($other,$fold.'/'))) throw new RuntimeException('Colisión de jerarquía.');
        }
        $total+=$entry['bytes'];
        if ($total>self::MAX_BYTES || count($entries)>=self::LIMIT) throw new RuntimeException('Trabajo excede límite piloto.');
        $seen[$fold]=$entry['directory']; $entries[]=$entry;
    }

    private function segment(string $name): string
    {
        if ($name==='' || trim($name," .")!==$name || strlen($name)>180 || !preg_match('//u',$name) || preg_match('/[\x00-\x1f\x7f]/',$name) || strpbrk($name,'\\/:*?"<>|')!==false) throw new RuntimeException('Nombre incompatible.');
        return $name;
    }

    private function assertAvailable(int $userId,string $route,string $name): void
    {
        foreach (['SELECT 1 FROM FileS3 WHERE user_id_=? AND Ruta=? AND Nombre=? AND Found=1 LIMIT 1','SELECT 1 FROM S3Folders WHERE user_id_=? AND ParentPrefix=? AND Nombre=? AND Found=1 LIMIT 1'] as $sql) {
            $stmt=$this->app->db()->prepare($sql);
            try {
                $stmt->bind_param('iss',$userId,$route,$name);
                if (!$stmt->execute()) throw new RuntimeException('Consulta fallida.');
                $stmt->store_result();
                if ($stmt->num_rows>0) throw new RuntimeException('Nombre de destino ocupado.');
            } finally {$stmt->close();}
        }
    }
}

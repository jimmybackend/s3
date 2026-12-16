<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

/** Internal immutable-by-convention plan; persist server-side before publication. */
final class ZipExtractionPublicationPlan
{
    public function __construct(private StorageObjectNameCodec $codec) {}

    public function build(string $destination, string $jobId, array $manifest): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $jobId) || $destination === '' || !str_ends_with($destination, '/')
            || ($manifest['job_id'] ?? null) !== $jobId || ($manifest['staged'] ?? null) !== true
            || ($manifest['published'] ?? null) !== false) throw new RuntimeException('Manifiesto inválido.');
        $entries = $manifest['entries'] ?? null;
        if (!is_array($entries) || !array_is_list($entries) || !$entries || count($entries) > 200) throw new RuntimeException('Entradas inválidas.');
        $tree = []; $total = 0;
        foreach ($entries as $index => $entry) {
            if (!is_array($entry) || !is_string($entry['name'] ?? null) || !is_bool($entry['directory'] ?? null)
                || !is_int($entry['bytes'] ?? null) || $entry['bytes'] < 0 || $entry['bytes'] > 67108864) throw new RuntimeException('Entrada inválida.');
            $name = $entry['name']; $dir = $entry['directory'];
            if ($dir !== str_ends_with($name, '/') || strlen($name)>1024 || !preg_match('//u',$name)) throw new RuntimeException('Ruta inválida.');
            $parts = explode('/', $dir ? substr($name,0,-1) : $name);
            if (count($parts)>32) throw new RuntimeException('Profundidad excesiva.');
            $relative = '';
            foreach ($parts as $i=>$part) {
                $isDir = $i < count($parts)-1 || $dir;
                if ($part === '' || $part === '.' || $part === '..' || trim($part," .")!==$part
                    || preg_match('/[\x00-\x1f\x7f]/', $part) || strpbrk($part, '\\/:*?"<>|')!==false
                    || strlen($part)>180) throw new RuntimeException('Nombre incompatible con Drive.');
                $relative = $relative === '' ? $part : $relative.'/'.$part;
                $last = $i===count($parts)-1;
                if (isset($tree[$relative])) {
                    if ($tree[$relative]['directory']!==$isDir || ($last && $tree[$relative]['explicit'])) throw new RuntimeException('Colisión de entradas.');
                    if ($last) $tree[$relative]['explicit']=true;
                } else {
                    $tree[$relative]=['directory'=>$isDir,'explicit'=>$last,'name'=>$part];
                }
                if ($last && !$dir) {
                    $expected = 'arcadecloud-lambda-results/zip-jobs/'.$jobId.'/'.$index;
                    if (($entry['staging_key']??null)!==$expected || !is_string($entry['sha256']??null)
                        || !preg_match('/\A[a-f0-9]{64}\z/',$entry['sha256']) || !is_string($entry['etag']??null)
                        || !preg_match('/\A"[a-f0-9]{32}"\z/i',$entry['etag'])) throw new RuntimeException('Objeto temporal inválido.');
                    $tree[$relative] += ['bytes'=>$entry['bytes'],'staging_key'=>$expected,'sha256'=>$entry['sha256'],'etag'=>$entry['etag']];
                    $total += $entry['bytes'];
                } elseif ($last && $entry['bytes']!==0) throw new RuntimeException('Carpeta con contenido inválido.');
            }
            if (count($tree)>1000 || $total>268435456) throw new RuntimeException('Límite piloto excedido.');
        }
        if (($manifest['total_bytes']??null)!==$total) throw new RuntimeException('Total de bytes inválido.');
        $routes=[]; $objects=[]; $visible=[];
        foreach ($tree as $relative=>$entry) {
            $pos=strrpos($relative,'/');
            $parent=$pos===false?$destination:$routes[substr($relative,0,$pos)];
            $name=$entry['name'];
            $fold=$parent.mb_strtolower($name,'UTF-8');
            if (isset($visible[$fold])) throw new RuntimeException('Colisión de nombres visibles.');
            $visible[$fold]=true;
            $base=$entry['directory']?$this->codec->createFolderObjectName($name):$this->codec->createFileObjectName($name);
            $key=$parent.$base.($entry['directory']?'/':'');
            StorageObjectNameCodec::assertS3KeyLength($key);
            if ($entry['directory']) $routes[$relative]=$key;
            unset($entry['explicit']);
            $objects[]=$entry+['key'=>$key,'parent'=>$parent,'basename'=>$base,'relative'=>$relative];
        }
        return ['job_id'=>$jobId,'destination'=>$destination,'total_bytes'=>$total,'objects'=>$objects];
    }
}

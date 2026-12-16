<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;
use RuntimeException;
final class ZipCleanupPolicy
{
    public static function keys(string $id,string $operation,array $receipt): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/',$id)||($receipt['job_id']??null)!==$id||($receipt['staged']??null)!==true||($receipt['published']??null)!==false)
            throw new RuntimeException('Manifiesto temporal inválido.');
        $prefix='arcadecloud-lambda-results/zip-jobs/'.$id.'/';
        if ($operation==='compress') {
            $name=ArchiveFormat::stagingName($receipt['format']??'zip');
            if (($receipt['staging_key']??null)!==$prefix.$name) throw new RuntimeException('Temporal fuera del trabajo.');
            return [$prefix.$name];
        }
        $entries=$receipt['entries']??null;
        if ($operation!=='extract'||!is_array($entries)||!array_is_list($entries)||count($entries)>200||!$entries)
            throw new RuntimeException('Manifiesto inválido.');
        $keys=[];
        foreach ($entries as $i=>$entry) {
            if (!is_array($entry)||!is_bool($entry['directory']??null)) throw new RuntimeException('Entrada inválida.');
            if ($entry['directory']) {
                if (isset($entry['staging_key'])) throw new RuntimeException('Marcador temporal inesperado.');
                continue;
            }
            $key=$prefix.$i;
            if (($entry['staging_key']??null)!==$key) throw new RuntimeException('Temporal fuera del trabajo.');
            $keys[]=$key;
        }
        return $keys;
    }
}

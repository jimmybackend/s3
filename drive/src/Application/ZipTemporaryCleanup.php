<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use RuntimeException;

/** Only explicit manifest keys; never list or delete a prefix recursively. */
final class ZipTemporaryCleanup
{
    public function __construct(private DriveApplication $app,private ZipJobStore $store) {}

    public function run(string $id): array
    {
        if (PHP_SAPI!=='cli'||getenv('ARCADECLOUD_ZIP_CLEANUP_ENABLED')!=='1'||getenv('ARCADECLOUD_ZIP_SAME_BUCKET_VERIFIED')!=='1')
            throw new RuntimeException('Limpieza deshabilitada.');
        return $this->store->cleanupCompleted($id,function(array $job) use ($id): array {
            $receipt=json_decode((string)$job['ReceiptJson'],true,64,JSON_THROW_ON_ERROR);
            $keys=ZipCleanupPolicy::keys($id,$job['Operation'],$receipt);
            $s3=$this->app->s3();$bucket=$this->app->bucket();
            if (!$s3->getApi()->getOperation('DeleteObject')->getInput()->hasMember('IfMatch'))
                throw new RuntimeException('SDK sin eliminación condicional.');
            // A versioned bucket requires an explicit retention policy; do not create delete markers here.
            $versioning=$s3->getBucketVersioning(['Bucket'=>$bucket]);
            if (in_array((string)($versioning['Status']??''),['Enabled','Suspended'],true))
                throw new RuntimeException('Bucket versionado: limpieza bloqueada.');
            $expected=[];
            if ($job['Operation']==='compress') $expected[$keys[0]]=$receipt;
            else foreach ($receipt['entries'] as $entry) if (!$entry['directory']) $expected[$entry['staging_key']]=$entry;
            $deleted=0;$absent=0;
            foreach ($keys as $key) {
                $entry=$expected[$key];
                try {$head=$s3->headObject(['Bucket'=>$bucket,'Key'=>$key]);}
                catch (\Aws\Exception\AwsException $e) {
                    if ($e->getStatusCode()===404 && in_array($e->getAwsErrorCode(),['NotFound','NoSuchKey','404'],true)) {$absent++;continue;}
                    throw $e;
                }
                if (!is_string($entry['etag']??null)||!preg_match('/\A"[a-f0-9]{32}"\z/i',$entry['etag'])
                    ||$head['ETag']!==$entry['etag']||(int)$head['ContentLength']!==$entry['bytes'])
                    throw new RuntimeException('Temporal modificado; limpieza bloqueada.');
                $s3->deleteObject(['Bucket'=>$bucket,'Key'=>$key,'IfMatch'=>$entry['etag']]);
                $deleted++;
            }
            return ['deleted'=>$deleted,'already_absent'=>$absent];
        });
    }
}

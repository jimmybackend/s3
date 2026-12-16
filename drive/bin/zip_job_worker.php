<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(2);
$id=$argv[1]??'';
if (!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id)) exit(2);
if (getenv('ARCADECLOUD_ZIP_WORKER_ENABLED')!=='1') exit(3);
try {
    require dirname(__DIR__).'/app_bootstrap.php';
    $app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
    (new \ArcadeCloud\Drive\Application\ZipJobWorker($app,new \ArcadeCloud\Drive\Application\ZipJobStore($app->db())))->run($id);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR,"ZIP worker did not complete; check persisted job state.\n");
    exit(1);
}

<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
$action=$argv[1]??'review';
if (!in_array($action,['review','flag-expired','cleanup','recover'],true)) exit(2);
try {
    require dirname(__DIR__).'/app_bootstrap.php';
    $app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
    $store=new \ArcadeCloud\Drive\Application\ZipJobStore($app->db());
    if ($action==='review') $result=['expired'=>count($store->expiredForReview()),'cleanup_candidates'=>count($store->cleanupCandidates())];
    elseif ($action==='flag-expired') {
        if (getenv('ARCADECLOUD_ZIP_MAINTENANCE_ENABLED')!=='1') exit(3);
        $result=['flagged'=>$store->flagExpired()];
    } elseif ($action==='cleanup') {
        $result=(new \ArcadeCloud\Drive\Application\ZipTemporaryCleanup($app,$store))->run($argv[2]??'');
    } else {
        $result=(new \ArcadeCloud\Drive\Application\ZipJobReconciler($app,$store))->recover((int)($argv[2]??0),$argv[3]??'');
    }
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"ZIP maintenance blocked or incomplete.\n");exit(1);
}

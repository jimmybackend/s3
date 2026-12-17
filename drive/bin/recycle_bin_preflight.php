<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\RecycleBin\VersionedObjects;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app_bootstrap.php';
$app = ApplicationKernel::app();
$bucket = ['Bucket' => $app->bucket()];
$s3 = $app->s3();
$report = [];
try {
    $versioning = $s3->getBucketVersioning($bucket);
    $report['versioning'] = $versioning['Status'] ?? null;
    $report['mfa_delete'] = $versioning['MFADelete'] ?? null;
    $rules = $s3->getBucketLifecycleConfiguration($bucket)['Rules'] ?? [];
    $report['rules'] = $rules;
    $owner = filter_var($argv[1] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($owner === false) throw new InvalidArgumentException('Indica un ID positivo.');
    $root = $app->userStoragePath()->rootForUser($owner);
    $prefix = $argv[2] ?? $root;
    if ($prefix !== $root && $app->userStoragePath()->normalizeForUser($prefix, $owner) !== $prefix) {
        throw new InvalidArgumentException('Prefijo fuera del usuario seleccionado.');
    }
    $params = $bucket + ['Prefix' => $prefix, 'MaxKeys' => 100];
    if (isset($argv[3])) {
        $cursor = json_decode((string)base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);
        if (!is_string($cursor['key'] ?? null) || !str_starts_with($cursor['key'], $prefix)
            || !is_string($cursor['version'] ?? null)) throw new InvalidArgumentException('Cursor inválido.');
        $params['KeyMarker'] = $cursor['key'];
        $params['VersionIdMarker'] = $cursor['version'];
    }
    $page = $s3->listObjectVersions($params);
    $report['sample'] = [
        'versions' => count($page['Versions'] ?? []),
        'current_markers' => count(array_filter($page['DeleteMarkers'] ?? [], static fn(array $m) => $m['IsLatest'] ?? false)),
        'attribution' => 'requires_audit_evidence',
        'next_cursor' => !empty($page['IsTruncated']) && isset($page['NextKeyMarker'], $page['NextVersionIdMarker'])
            ? base64_encode(json_encode(['key' => $page['NextKeyMarker'], 'version' => $page['NextVersionIdMarker']], JSON_THROW_ON_ERROR))
            : null,
    ];
    $report['schema'] = $app->db()->query('SELECT COUNT(*) AS present FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name IN ("DriveRecycleOperations","DriveRecycleItems","FileS3","S3Folders")')
        ->fetch_assoc();
    $report['verified_s3_actions'] = ['s3:GetBucketVersioning', 's3:GetLifecycleConfiguration', 's3:ListBucketVersions'];
    $report['write_actions_verified'] = false;
    $objects = new VersionedObjects($s3, $app->bucket());
    $objects->verifyPolicy($prefix . '__policy_probe__');
    $report['prefix_policy_check'] = 'passed';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    $report['error'] = $error instanceof \Aws\Exception\AwsException
        ? $error->getAwsErrorCode()
        : $error->getMessage();
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit(1);
}

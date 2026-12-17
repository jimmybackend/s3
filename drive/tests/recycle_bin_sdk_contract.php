<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Storage\S3ObjectCopyService;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;

if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/Storage/StorageObjectNameCodec.php';
require_once dirname(__DIR__) . '/src/Storage/S3ObjectCopyService.php';
require_once dirname(__DIR__) . '/src/RecycleBin/VersionedObjects.php';

$version = 'exact+prior/=';
$source = 'Data2/Modelos/símbolo #.pdf';
$detailedCalls = [];
$size = 6 * 1024 * 1024 * 1024;
$emit = static function ($command) use (&$detailedCalls, &$size, $version) {
    $name = $command->getName();
    $detailedCalls[] = [$name, $command->toArray()];
    $result = match ($name) {
        'HeadObject' => ['ContentLength' => $size, 'ContentType' => 'application/pdf',
            'VersionId' => $version, 'ETag' => '"original"'],
        'CopyObject' => ['VersionId' => 'copy-v1'],
        'CreateMultipartUpload' => ['UploadId' => 'fixture-upload'],
        'UploadPartCopy' => ['CopyPartResult' => ['ETag' => '"part"']],
        'CompleteMultipartUpload' => ['VersionId' => 'copy-v2'],
        'DeleteObject' => ['DeleteMarker' => true, 'VersionId' => 'record-this-marker'],
        default => throw new LogicException("Unexpected SDK request $name"),
    };
    return Create::promiseFor(new Result($result));
};

$client = new S3Client(['region' => 'us-east-1', 'version' => 'latest',
    'credentials' => ['key' => 'fixture', 'secret' => 'fixture'], 'handler' => $emit]);
$copy = new S3ObjectCopyService($client, 'fixture-bucket');
$copyResult = $copy->copy($source, 'Data2/recuperado.pdf', $version);
if (($copyResult['VersionId'] ?? null) !== 'copy-v2') throw new LogicException('Missing copy receipt');
$copySource = rawurlencode('fixture-bucket/' . $source) . '?versionId=' . rawurlencode($version);
$parts = 0;
foreach ($detailedCalls as [$name, $params]) {
    if ($name === 'UploadPartCopy') {
        $parts++;
        if ($params['CopySource'] !== $copySource || $params['CopySourceIfMatch'] !== '"original"') {
            throw new LogicException('Multipart source is not pinned');
        }
    }
    if ($name === 'HeadObject' && ($params['VersionId'] ?? null) !== $version) {
        throw new LogicException('Unpinned source HEAD');
    }
    if ($name === 'CompleteMultipartUpload' && ($params['IfNoneMatch'] ?? null) !== '*') {
        throw new LogicException('Multipart destination is not protected');
    }
}
if ($parts < 2) throw new LogicException('Fixture did not exercise multipart copy');

$size = 444;
$copy->copy($source, 'Data2/recuperado-corto.pdf', $version);
[$name, $params] = end($detailedCalls);
if ($name !== 'CopyObject' || $params['CopySource'] !== $copySource || $params['IfNoneMatch'] !== '*') {
    throw new LogicException('Single-copy conditions are missing');
}

$versioned = new \ArcadeCloud\Drive\RecycleBin\VersionedObjects($client, 'fixture-bucket');
if ($versioned->delete($source, '"original"') !== 'record-this-marker') throw new LogicException('Missing marker receipt');
[$name, $params] = end($detailedCalls);
if ($name !== 'DeleteObject' || $params['IfMatch'] !== '"original"' || isset($params['VersionId']) || $params['@retries'] !== 0) {
    throw new LogicException('Unsafe ordinary deletion request');
}
echo "OK exact-version single and multipart copy, protected destination and conditional marker creation\n";

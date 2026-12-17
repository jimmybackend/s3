<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Application\OfficeViewerPolicy;

require_once dirname(__DIR__) . '/src/Application/OfficeViewerPolicy.php';

header('Content-Type: text/javascript; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; connect-src 'self'");
$worker = match ($_GET['engine'] ?? '') {
    'render' => 'render-worker.js',
    'pdf' => 'pdf-worker.js',
    'archive' => 'archive-worker.js',
    default => null,
};
if ($worker === null) {
    http_response_code(404);
    exit;
}
$path = $worker === 'archive-worker.js' ? './js/' : './dist/' . OfficeViewerPolicy::RELEASE . '/shrimp/src/';
echo 'import "' . $path . $worker . '";';

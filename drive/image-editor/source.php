<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_bootstrap.php';
(new \ArcadeCloud\Drive\Http\Controller\ImageEditorSourceController(
    \ArcadeCloud\Drive\Core\ApplicationKernel::app(),
    \ArcadeCloud\Drive\Http\Request::fromGlobals()
))->view();

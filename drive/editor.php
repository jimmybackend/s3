<?php
declare(strict_types=1);

require_once __DIR__ . '/app_bootstrap.php';
\ArcadeCloud\Drive\Http\Controller\TextEditorController::redirect(
    \ArcadeCloud\Drive\Http\Request::fromGlobals()
);

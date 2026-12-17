<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Http\Controller\OfficeViewerWorkerController;

require_once dirname(__DIR__) . '/src/Application/OfficeViewerPolicy.php';
require_once dirname(__DIR__) . '/src/Http/Controller/OfficeViewerWorkerController.php';

$engine = filter_input(INPUT_GET, 'engine');
(new OfficeViewerWorkerController())->script(is_string($engine) ? $engine : '');

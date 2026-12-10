<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Http\Controller\MailAdminSetupController;

ini_set('display_errors', '0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';

(new MailAdminSetupController(ApplicationKernel::app()))->handle($_SERVER);

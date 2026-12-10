<?php
declare(strict_types=1);
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig,MailSetupHttpGuard,MailOAuthDesktopProfile,MailOAuthSetupAuthorization,MailSetupAvailability};
use ArcadeCloud\Drive\Mail\Accounts\MailAccountRepository;
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();$session->start();
$status=503;$result=['ok'=>false,'message'=>'Autorización no disponible.'];
try {
    if (!$session->isAuthenticated() || $session->userId()<1) throw new RuntimeException('Session unavailable.',401);
    MailSetupHttpGuard::authorize($_SERVER,(string)$session->get('mail_setup_csrf',''));
    $owner=$session->userId();
    $now=time();
    if ((int)$session->get('mail_setup_last_attempt',0)>$now-5) throw new RuntimeException('Rate limit.',429);
    $session->set('mail_setup_last_attempt',$now);
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw) || strlen($raw)>4096) throw new RuntimeException('Request too large.',413);
    $data=json_decode($raw,true,4,JSON_THROW_ON_ERROR);
    if (!is_array($data) || count($data)!==2 || !is_string($data['provider']??null) || !is_string($data['email']??null) || strlen($data['email'])>254 || !filter_var($data['email'],FILTER_VALIDATE_EMAIL) || preg_match('/[^\x21-\x7e]/',$data['email'])) throw new RuntimeException('Invalid account.',400);
    $config=MailDesktopConfig::load();
    $request=MailOAuthDesktopProfile::request($config,$data['provider']);
    // Fail closed until the callback is implemented. This endpoint is intentionally
    // not able to issue an authorization URL or create accounts in this commit.
    throw new RuntimeException('OAuth callback not implemented.',503);
} catch (Throwable $error) {
    if ($error instanceof RuntimeException && in_array($error->getCode(),[400,401,403,405,413,415,429,503],true)) $status=$error->getCode();
} finally {$session->closeWrite();}
http_response_code($status);
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);

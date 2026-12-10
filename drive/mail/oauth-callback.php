<?php
declare(strict_types=1);
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig,MailOAuthDesktopProfile,MailOAuthSetupAuthorization,MailSetupAvailability,MailOAuthClientSecretFile,MailOAuthExchangeCoordinator};
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();$session->start();
$consumePending=false;
$status=400;$message='No se completó la autorización. Regresa a Correo e inicia nuevamente.';
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET' || !$session->isAuthenticated() || $session->userId()<1 || session_status()!==PHP_SESSION_ACTIVE) throw new RuntimeException('Callback denied.');
    $owner=$session->userId();
    // Provider identity is read exclusively from the pending server-side flow.
    $pending=$session->get('mail_oauth_pending_v1');
    $provider=is_array($pending)?($pending['provider']??null):null;
    if (!is_string($provider)) throw new RuntimeException('OAuth context unavailable.');
    $state=is_string($_GET['state']??null)?$_GET['state']:'';
    if (!preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$state) || !is_string($pending['state_hash']??null)
        || !hash_equals($pending['state_hash'],hash('sha256',$state))) throw new RuntimeException('Unmatched OAuth state.');
    $consumePending=true;
    $config=MailDesktopConfig::load();
    $request=MailOAuthDesktopProfile::request($config,$provider);
    $gate=new MailOAuthSetupAuthorization($app->db(),$owner,new MailSetupAvailability($config));
    $context=$gate->consume($_SESSION,$request,$state,time());
    // Persist single-use state removal before any outbound request.
    if (!session_write_close()) throw new RuntimeException('OAuth state persistence failed.');
    if (isset($_GET['error']) || !is_string($_GET['code']??null)) throw new RuntimeException('Provider authorization cancelled.');
    $client=MailOAuthClientSecretFile::load($request);
    $cipher=MailCredentialKeyFile::load();
    $coordinator=new MailOAuthExchangeCoordinator($app->db(),$owner,$cipher,new MailSetupAvailability($config));
    $result=$coordinator->complete($request,$client,$context,$_GET['code'],time());
    if (($result['status']??null)!=='verified_pending') throw new RuntimeException('OAuth verification unavailable.');
    $status=200;$message='Autorización y comprobaciones completadas. La cuenta permanece pendiente de activación. Cierra esta ventana y vuelve a abrir Correo.';
} catch (Throwable) {
    // Never render provider errors, tokens, codes, account identifiers or exceptions.
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) {
        if ($consumePending) $session->remove('mail_oauth_pending_v1');
        $session->closeWrite();
    }
}
http_response_code($status);
?><!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Autorización de correo</title><h1>Esforzados Mail Cloud</h1><p><?= htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8') ?></p></html>

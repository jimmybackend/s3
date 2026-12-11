<?php
declare(strict_types=1);
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig,MailSetupHttpGuard,MailCustomSetupInput,MailCustomAccountSetup,MailSetupAvailability,MailInstitutionalEntitlements,MailInstitutionalAccountSetup};
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
$stage='authorization';
$status=503;$response=['ok'=>false,'message'=>'Configuración de correo no disponible.'];
try {
    if (!$session->isAuthenticated() || $session->userId()<1) throw new RuntimeException('Sesión no disponible.',401);
    $owner=$session->userId();
    MailSetupHttpGuard::authorize($_SERVER,(string)$session->get('mail_setup_csrf',''));
    $stage='configuration';
    $config=MailDesktopConfig::load();
    if (($config['enabled']??false)!==true || ($config['desktop_setup_enabled']??false)!==true) throw new RuntimeException('Configuración deshabilitada.',503);
    $stage='request';
    // Session lock limits concurrent submissions from this session. No network call.
    $now=time();
    $last=(int)$session->get('mail_setup_last_attempt',0);
    if ($last>$now-5) throw new RuntimeException('Espera antes de intentar nuevamente.',429);
    $session->set('mail_setup_last_attempt',$now);
    $raw=file_get_contents('php://input',false,null,0,65537);
    if (!is_string($raw) || strlen($raw)>65536) throw new RuntimeException('Solicitud demasiado grande.',413);
    try {
        $decoded=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new RuntimeException('Invalid JSON.');
        $editId=null;$editRevision=null;
        if (array_key_exists('account_id',$decoded) || array_key_exists('revision',$decoded)) {
            $editId=$decoded['account_id']??null;$editRevision=$decoded['revision']??null;
            if (!is_int($editId) || $editId<1 || !is_int($editRevision) || $editRevision<1 || $editRevision>=4294967295 || isset($decoded['provider'])) throw new RuntimeException('Invalid edit context.');
            unset($decoded['account_id'],$decoded['revision']);
        }
        $institutional=($decoded['provider']??null)==='institutional';
        if ($institutional) {
            if (count($decoded)!==3 || !is_string($decoded['email']??null) || !is_string($decoded['imap_password']??null)
                || strlen($decoded['email'])>254 || !filter_var($decoded['email'],FILTER_VALIDATE_EMAIL)
                || $decoded['imap_password']==='' || strlen($decoded['imap_password'])>16384 || preg_match('/[\x00-\x1f\x7f]/',$decoded['imap_password'])) throw new RuntimeException('Invalid institutional input.');
            $input=$decoded;
        } else {
            $input=MailCustomSetupInput::parse($decoded);
        }
    } catch (Throwable) {throw new RuntimeException('Revisa los datos y los puertos TLS.',400);}
    $stage='provider';
    $availability=new MailSetupAvailability($config);
    $availability->requireAvailable($institutional?'institutional':'custom');
    if ($institutional) {
        $allowed=MailInstitutionalEntitlements::forOwner($config,$owner);
        if (!in_array($input['email'],$allowed,true)) throw new RuntimeException('Mailbox not authorized.',403);
        $stage='encryption';
        $keyring=MailCredentialKeyFile::load();
        $stage='storage';
        $setup=new MailInstitutionalAccountSetup($app->db(),$owner,$keyring,$availability,$allowed);
        $setup->adopt($input['email'],$input['imap_password']);
    } else {
        $stage='encryption';
        $keyring=MailCredentialKeyFile::load();
        $stage='storage';
        $setup=new MailCustomAccountSetup($app->db(),$owner,$keyring,$availability);
        if ($editId!==null) {
            $setup->edit($editId,$editRevision,$input['imap'],$input['imap_login'],$input['imap_password'],$input['smtp'],$input['smtp_login'],$input['smtp_password']);
        } else {
            $setup->create($input['email'],$input['imap'],$input['imap_login'],$input['imap_password'],$input['smtp'],$input['smtp_login'],$input['smtp_password']);
        }
    }
    $status=201;$response=['ok'=>true,'status'=>'pending','message'=>'Cuenta registrada. Verificación pendiente.'];
} catch (Throwable $error) {
    $code=$error->getCode();
    if ($error instanceof RuntimeException && in_array($code,[400,401,403,405,413,415,429,503],true)) {
        $status=$code;
        $response=['ok'=>false,'message'=>match($code){400=>'Revisa los datos y los puertos TLS.',401=>'Sesión no disponible.',403=>'Solicitud no autorizada.',405=>'Método no permitido.',413=>'Solicitud demasiado grande.',415=>'Formato no permitido.',429=>'Espera antes de intentar nuevamente.',default=>'Configuración de correo no disponible.'}];
    }
    if ($status===503) {
        // Never log exception messages, traces, request bodies, logins or secrets.
        error_log('Mail Cloud account setup failed: stage='.$stage);
        $response['message']=match($stage){
            'configuration'=>'El alta de correo no está habilitada o su configuración no está disponible. Consulta al administrador.',
            'provider'=>'El proveedor de correo no está habilitado. Consulta al administrador.',
            'encryption'=>'El cifrado de credenciales de correo no está disponible. Consulta al administrador.',
            'storage'=>'No se pudo registrar la cuenta de correo. Comprueba si ya existe o consulta al administrador.',
            default=>'Configuración de correo no disponible.'
        };
    }
} finally {
    if (function_exists('sodium_memzero')) foreach (['imap_password','smtp_password'] as $key) {
        if (isset($input[$key]) && is_string($input[$key])) sodium_memzero($input[$key]);
        if (isset($decoded[$key]) && is_string($decoded[$key])) sodium_memzero($decoded[$key]);
    }
    if (isset($raw) && is_string($raw) && function_exists('sodium_memzero')) sodium_memzero($raw);
    $session->closeWrite();
}
http_response_code($status);
echo json_encode($response,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);

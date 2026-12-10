<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
header('Referrer-Policy: no-referrer');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    http_response_code(401);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Correo</title><p>Sesión no disponible. Inicia sesión nuevamente en ArcadeCloud.</p></html>';
    exit;
}
$owner=$session->userId();
$setupCsrf='';
$adminSetupCsrf = '';
if ($session->isSuperAdmin()) {
    $adminSetupCsrf = (string)$session->get('mail_admin_setup_csrf', '');
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $adminSetupCsrf)) {
        $adminSetupCsrf = bin2hex(random_bytes(32));
        $session->set('mail_admin_setup_csrf', $adminSetupCsrf);
    }
}
$runtimeCsrf='';
$submissionCsrf='';
$launch=(new \ArcadeCloud\Drive\Mail\MailDesktopLaunch())->load($app->db(),$owner);
$initialView=$launch['view'];
$state=$launch['state'];
$customSetup=false;
$institutionalMailboxes=[];
$oauthProviders=[];
if ($state==='available') {
    try {
        $settings=\ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig::load();
        if (($settings['enabled'] ?? false) === true && ($settings['runtime_enabled'] ?? false) === true) {
            $runtimeCsrf = (string)$session->get('mail_runtime_csrf', '');
            if (!preg_match('/\A[a-f0-9]{64}\z/D', $runtimeCsrf)) {
                $runtimeCsrf = bin2hex(random_bytes(32));
                $session->set('mail_runtime_csrf', $runtimeCsrf);
            }
        }
        if (($settings['enabled'] ?? false) === true && ($settings['submission_enabled'] ?? false) === true) {
            $submissionCsrf = (string)$session->get('mail_submission_csrf', '');
            if (!preg_match('/\A[a-f0-9]{64}\z/D', $submissionCsrf)) {
                $submissionCsrf = bin2hex(random_bytes(32));
                $session->set('mail_submission_csrf', $submissionCsrf);
            }
        }
        $customSetup=($settings['enabled']??false)===true && ($settings['desktop_setup_enabled']??false)===true && ($settings['providers']['custom']??false)===true;
        $institutionalMailboxes=\ArcadeCloud\Drive\Mail\Setup\MailInstitutionalEntitlements::forOwner($settings,$owner);
        foreach (['gmail','microsoft'] as $candidate) {
            try {
                \ArcadeCloud\Drive\Mail\Setup\MailOAuthDesktopProfile::request($settings,$candidate);
                $oauthProviders[]=$candidate;
            } catch (Throwable) {}
        }
        if ($customSetup || $institutionalMailboxes!==[] || $oauthProviders!==[]) {
            $setupCsrf=(string)$session->get('mail_setup_csrf','');
            if (!preg_match('/\A[a-f0-9]{64}\z/D',$setupCsrf)) {
                $setupCsrf=bin2hex(random_bytes(32));
                $session->set('mail_setup_csrf',$setupCsrf);
            }
        }
    } catch (Throwable) {$customSetup=false;$institutionalMailboxes=[];$oauthProviders=[];$setupCsrf='';}
}
$session->closeWrite();
$e=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Esforzados Mail Cloud</title><link rel="stylesheet" href="css/mail.css?v=<?= (int)filemtime(__DIR__ . '/css/mail.css') ?>"></head>
<body data-mail-initial-view="<?= $e($initialView) ?>">
<header class="mail-header"><strong>Esforzados Mail Cloud</strong><?php if ($runtimeCsrf === ''): ?><span>Vista preliminar</span><?php endif; ?></header>
<nav class="mail-toolbar" aria-label="Herramientas de correo"><?php if ($submissionCsrf !== ''): ?><button type="button" data-mail-view="compose" aria-pressed="false">Redactar</button><?php endif; ?><button type="button" data-mail-view="inbox" aria-pressed="true">Bandeja de entrada</button><button type="button" data-mail-view="setup" aria-pressed="false">Agregar cuenta</button><button type="button" data-mail-view="accounts" aria-pressed="false">Mis cuentas</button><button type="button" data-mail-view="tools" aria-pressed="false">Herramientas</button></nav>
<?php if ($runtimeCsrf !== ''): require __DIR__ . '/inbox-view.php'; else: ?>
<main class="mail-layout" data-mail-panel="inbox">
<nav class="mail-folders" aria-label="Carpetas previstas">
<h2>Correo</h2><span>Mis cuentas</span><span>Recibidos</span><span>Enviados</span><span>Borradores</span><span>Archivados</span><span>Papelera</span>
</nav>
<section class="mail-list"><h2>Bandeja de entrada</h2><p><?= $state==='disabled'?'El módulo todavía no está habilitado.':($state==='available'?'La lectura de mensajes se integrará en una fase posterior.':'Configuración o registro de cuentas no disponible. Consulta al administrador.') ?></p></section>
<section class="mail-reader"><h2>Bienvenido a Correo</h2><p>La aplicación se carga de forma independiente del escritorio. La lectura y el envío de mensajes se incorporarán en las siguientes fases.</p><p>No se han consultado buzones ni enviado mensajes.</p></section>
</main>
<?php endif; ?>
<section class="mail-panel" data-mail-panel="setup" hidden>
  <h2>Agregar una cuenta de correo</h2>
<?php if ($adminSetupCsrf !== '') require __DIR__ . '/admin-setup-view.php'; ?>
  <p>Selecciona el proveedor que deseas configurar. Las cuentas personalizadas solo pueden registrarse cuando el administrador autoriza la configuración.</p>
  <div class="mail-provider-grid" aria-label="Proveedores de correo">
    <button type="button" data-mail-provider="institutional" aria-pressed="false"><strong>Esforzados Mail Cloud</strong><span>Buzón institucional autorizado</span></button>
    <button type="button" data-mail-provider="gmail" aria-pressed="false"><strong>Gmail</strong><span>Autorización Google OAuth 2.0</span></button>
    <button type="button" data-mail-provider="microsoft" aria-pressed="false"><strong>Microsoft</strong><span>Outlook / Hotmail / Microsoft 365</span></button>
    <button type="button" data-mail-provider="custom" aria-pressed="false"><strong>Otro proveedor</strong><span>HostGator u otro servidor IMAP / SMTP</span></button>
  </div>
  <section class="mail-provider-details" data-mail-provider-panel="institutional" hidden><h3>Cuenta institucional</h3><p>Se requiere autorización administrativa y verificación del buzón existente. El envío por SES sigue deshabilitado.</p>
<?php if ($institutionalMailboxes!==[]): ?>
<?php require __DIR__ . '/institutional-setup-view.php'; ?>
<?php else: ?><p>No hay buzones institucionales autorizados para configurar.</p><?php endif; ?>
</section>
  <section class="mail-provider-details" data-mail-provider-panel="gmail" hidden><h3>Gmail</h3><p>El acceso se realizará con autorización de Google, sin guardar la contraseña de Gmail. No se solicita tu contraseña.</p>
<?php $oauthProvider='gmail'; if (in_array($oauthProvider,$oauthProviders,true)): ?>
<?php require __DIR__ . '/oauth-setup-view.php'; ?>
<?php else: ?><p>Autorización OAuth no habilitada por el administrador.</p><?php endif; ?>
</section>
  <section class="mail-provider-details" data-mail-provider-panel="microsoft" hidden><h3>Microsoft</h3><p>El acceso utilizará OAuth. La compatibilidad con cuentas personales Outlook y Hotmail todavía requiere validación.</p>
<?php $oauthProvider='microsoft'; if (in_array($oauthProvider,$oauthProviders,true)): ?>
<?php require __DIR__ . '/oauth-setup-view.php'; ?>
<?php else: ?><p>Autorización OAuth no habilitada por el administrador.</p><?php endif; ?>
</section>
  <section class="mail-provider-details" data-mail-provider-panel="custom" hidden><h3>IMAP y SMTP personalizado</h3><p>Se configurarán servidores entrante y saliente, puertos TLS, identidades de acceso y credenciales independientes.</p><dl><dt>IMAP</dt><dd>993 TLS / 143 STARTTLS</dd><dt>SMTP</dt><dd>465 TLS / 587 STARTTLS</dd></dl>
<?php if ($customSetup): ?>
<?php require __DIR__ . '/custom-setup-view.php'; ?>
<?php else: ?><p>Registro personalizado deshabilitado.</p><?php endif; ?>
</section>
  <p role="status">No se realizan conexiones externas durante el registro.</p>
</section>
<section class="mail-panel" data-mail-panel="accounts" hidden>
<h2>Mis cuentas</h2>
<?php if ($state!=='available'): ?>
<p>El registro de cuentas no está disponible.</p>
<?php elseif ($launch['accounts']===[]): ?>
<p>No tienes cuentas registradas.</p>
<?php else: ?>
<ul class="mail-account-list">
<?php foreach ($launch['accounts'] as $account): ?>
<li><strong><?= $e($account['email']) ?></strong><span><?= $e(match($account['status']){'ready'=>'Configurada','pending'=>'Pendiente de verificación','reauth_required'=>'Requiere autorización','disabled'=>'Deshabilitada'}) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<button type="button" data-mail-view="setup">Agregar cuenta</button>
</section>
<section class="mail-panel" data-mail-panel="tools" hidden>
  <h2>Herramientas</h2>
  <button type="button" data-mail-view="setup">Agregar cuenta</button>
  <p>Administración de cuentas, actualización, firmas, contactos, notificaciones, archivado y diagnóstico estarán disponibles conforme se integren sus servicios.</p>
</section>
<?php if ($submissionCsrf !== '') require __DIR__ . '/compose-view.php'; ?>
<script src="js/mail.js"></script>
<?php if ($adminSetupCsrf !== ''): ?><script src="js/admin-setup.js"></script><?php endif; ?>
<?php if ($submissionCsrf !== ''): ?><script src="js/compose.js"></script><?php endif; ?>
<?php if ($runtimeCsrf !== ''): ?><script src="js/inbox.js?v=<?= (int)filemtime(__DIR__ . '/js/inbox.js') ?>"></script><?php endif; ?>
<script src="js/custom-setup.js"></script>
<script src="js/oauth-setup.js"></script>
</body></html>

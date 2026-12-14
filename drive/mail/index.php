<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; script-src 'self'; img-src 'self' https: http:; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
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
$mailArchiveEnabled=false;
$mailAutomaticArchive=false;
$mailPeriodicBackup=false;
$submissionCsrf='';
$institutionalSubmissionStatus = '';
$launch=(new \ArcadeCloud\Drive\Mail\MailDesktopLaunch())->load($app->db(),$owner);
$archivedCatalogId = $_GET['archivo'] ?? '';
if (!is_string($archivedCatalogId) || !preg_match('/\A[1-9][0-9]{0,18}\z/D', $archivedCatalogId)) $archivedCatalogId = '';
$initialView = $archivedCatalogId !== '' ? 'inbox' : (($_GET['vista'] ?? '') === 'cuentas' ? 'accounts' : $launch['view']);
$state = $launch['state'];
$accountRemovalCsrf = '';
$accountLabels = ['ready'=>'Configurada', 'pending'=>'Pendiente de verificación',
    'reauth_required'=>'Requiere autorización', 'disabled'=>'Deshabilitada'];
$registeredAddresses = [];
foreach ($launch['accounts'] as $registered) {
    $registeredAddresses[strtolower($registered['email'])] = true;
}
$accountRemoved = $session->get('mail_account_removed', false) === true;
$session->remove('mail_account_removed');
if ($state === 'available' && $launch['accounts'] !== []) {
    $accountRemovalCsrf = (string)$session->get('mail_account_removal_csrf', '');
    if ($accountRemovalCsrf === '') {
        $accountRemovalCsrf = bin2hex(random_bytes(32));
        $session->set('mail_account_removal_csrf', $accountRemovalCsrf);
    }
}
$customSetup=false;
$institutionalMailboxes=[];
$registeredInstitutional=[];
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
        if ($submissionCsrf !== '' && \ArcadeCloud\Drive\Mail\Setup\MailInstitutionalEntitlements::forSubmission($settings, $owner) !== []) {
            $institutionalSubmissionStatus = match (true) {
                !isset($settings['institutional_submission']) => 'El buzón institucional requiere configurar su salida por Amazon SES.',
                !\ArcadeCloud\Drive\Mail\Submission\MailRuntimeSmtp::institutionalCredentialsAvailable() =>
                    'PHP-FPM aún no tiene las credenciales SMTP de Amazon SES.',
                default => '',
            };
        }
        $mailArchiveEnabled=($settings['archive']['enabled'] ?? false) === true;
        $mailAutomaticArchive=\ArcadeCloud\Drive\Mail\Archive\MailScheduledArchiveWorker::isEnabled($settings);
        $mailPeriodicBackup=\ArcadeCloud\Drive\Mail\Archive\MailScheduledArchiveWorker::backupEnabled($settings);
        $customSetup=($settings['enabled']??false)===true && ($settings['desktop_setup_enabled']??false)===true && ($settings['providers']['custom']??false)===true;
        $institutionalMailboxes=\ArcadeCloud\Drive\Mail\Setup\MailInstitutionalEntitlements::forOwner($settings,$owner);
        $registeredInstitutional = array_values(array_filter($institutionalMailboxes, static fn(string $address): bool =>
            isset($registeredAddresses[strtolower($address)])));
        $institutionalMailboxes = array_values(array_diff($institutionalMailboxes, $registeredInstitutional));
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
<header class="mail-header">
  <strong>Esforzados Mail Cloud</strong>
  <?php if ($runtimeCsrf === ''): ?><span>Vista preliminar</span><?php endif; ?>
  <?php if ($state === 'available'): ?>
    <button class="mail-new-message" type="button" data-mail-view="compose" aria-pressed="false" title="Redactar" aria-label="Redactar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21 15 9M6 18C1 8 13 2 22 2c0 9-6 20-16 16ZM10 14l-1-6m5 2h6M3 21h6"/></svg></button>
  <?php endif; ?>
  <details class="mail-navigation" data-mail-disclosure>
    <summary title="Herramientas" aria-label="Herramientas"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path d="m10 2-.6 2.6-1.8.8-2.3-1.4-2.3 2.3 1.4 2.3-.8 1.8L1 11v3.2l2.6.6.8 1.8L3 18.9l2.3 2.3 2.3-1.4 1.8.8L10 23h3.2l.6-2.4 1.8-.8 2.3 1.4 2.3-2.3-1.4-2.3.8-1.8 2.4-.6V11l-2.4-.6-.8-1.8 1.4-2.3L18 4l-2.3 1.4-1.8-.8-.6-2.6Z" transform="translate(.2 -.5)"/></svg></summary>
    <nav aria-label="Navegación de Correo">
      <button type="button" data-mail-view="inbox" aria-pressed="true">Bandeja de entrada</button>
      <button type="button" data-mail-view="accounts" aria-pressed="false">Mis cuentas</button>
      <button type="button" data-mail-view="tools" aria-pressed="false">Herramientas</button>
    </nav>
  </details>
</header>
<?php if ($runtimeCsrf !== ''): require __DIR__ . '/inbox-view.php'; else: ?>
<main class="mail-layout" data-mail-panel="inbox">
<nav class="mail-folders" aria-label="Carpetas previstas">
<h2>Correo</h2><span>Mis cuentas</span><span>Recibidos</span><span>Enviados</span><?php if ($submissionCsrf !== ''): ?><button type="button" data-mail-view="drafts" aria-pressed="false">Borradores</button><?php else: ?><span>Borradores</span><?php endif; ?><span>Archivados</span><span>Papelera</span>
</nav>
<section class="mail-list"><h2>Bandeja de entrada</h2><p><?= $state==='disabled'?'El módulo todavía no está habilitado.':($state==='available'?'La lectura de mensajes se integrará en una fase posterior.':'Configuración o registro de cuentas no disponible. Consulta al administrador.') ?></p></section>
<section class="mail-reader"><h2>Bienvenido a Correo</h2><p>La aplicación se carga de forma independiente del escritorio. La lectura y el envío de mensajes se incorporarán en las siguientes fases.</p><p>No se han consultado buzones ni enviado mensajes.</p></section>
</main>
<?php endif; ?>
<section class="mail-panel mail-tools" data-mail-panel="tools" hidden>
  <h2>Herramientas</h2>
  <?php if ($launch['accounts'] !== []): ?>
    <section class="mail-connected-accounts" aria-labelledby="mail-connected-title">
      <h3 id="mail-connected-title">Cuentas registradas</h3>
      <ul class="mail-account-list">
        <?php foreach ($launch['accounts'] as $registered): ?>
          <li>
            <strong><?= $e($registered['email']) ?></strong>
            <span class="mail-account-state" data-state="<?= $e($registered['status']) ?>"><?= $e($accountLabels[$registered['status']]) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
      <button type="button" data-mail-view="accounts">Administrar cuentas</button>
    </section>
  <?php endif; ?>
<?php if ($adminSetupCsrf !== '') require __DIR__ . '/admin-setup-view.php'; ?>
  <details data-mail-add-account>
    <summary><?= $launch['accounts'] !== [] ? '¿Quieres agregar otra cuenta?' : 'Agregar cuenta' ?></summary>
    <div class="mail-add-account-content">
      <p>Elige un proveedor para conectar un buzón.</p>
  <div class="mail-provider-grid" aria-label="Proveedores de correo">
    <button type="button" data-mail-provider="institutional" aria-pressed="false"><strong>Esforzados Mail Cloud</strong><span>Buzón institucional autorizado</span></button>
    <button type="button" data-mail-provider="gmail" aria-pressed="false"><strong>Gmail</strong><span>Autorización Google OAuth 2.0</span></button>
    <button type="button" data-mail-provider="microsoft" aria-pressed="false"><strong>Microsoft</strong><span>Outlook / Hotmail / Microsoft 365</span></button>
    <button type="button" data-mail-provider="custom" aria-pressed="false"><strong>Otro proveedor</strong><span>HostGator u otro servidor IMAP / SMTP</span></button>
  </div>
  <section class="mail-provider-details" data-mail-provider-panel="institutional" hidden><h3>Cuenta institucional</h3><p>Se requiere autorización administrativa y verificación del buzón existente. El envío institucional requiere que el administrador configure Amazon SES.</p>
<?php if ($institutionalMailboxes!==[]): ?>
<?php require __DIR__ . '/institutional-setup-view.php'; ?>
<?php elseif ($registeredInstitutional !== []): ?>
<p>Ya agregaste todos los buzones institucionales que tienes asignados.</p>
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
    </div>
  </details>
</section>
<section class="mail-panel" data-mail-panel="accounts" hidden>
<div class="mail-account-heading">
  <h2>Mis cuentas</h2>
  <button type="button" data-mail-view="tools" data-mail-open-add>Agregar cuenta</button>
</div>
<?php if ($accountRemoved): ?><p role="status" class="mail-account-feedback">Cuenta eliminada de ArcadeCloud.</p><?php endif; ?>
<?php if ($state !== 'available'): ?>
<p>El registro de cuentas no está disponible.</p>
<?php elseif ($launch['accounts'] === []): ?>
<p>No tienes cuentas registradas.</p>
<?php else: ?>
<ul class="mail-account-list">
<?php foreach ($launch['accounts'] as $account): ?>
  <li>
    <div class="mail-account-identity">
      <strong><?= $e($account['email']) ?></strong>
      <span class="mail-account-state" data-state="<?= $e($account['status']) ?>"><?= $e($accountLabels[$account['status']]) ?></span>
    </div>
    <?php if (($mailAutomaticArchive || $mailPeriodicBackup) && $runtimeCsrf !== '' && $account['status'] !== 'disabled') require __DIR__ . '/archive-preferences-view.php'; ?>
    <p>Proveedor: <?= $e(match($account['provider']) {
        'custom'=>'IMAP / SMTP personalizado (HostGator, Titan u otros)',
        'institutional'=>'Esforzados Mail Cloud institucional',
        'gmail'=>'Gmail (OAuth)', 'microsoft'=>'Microsoft (OAuth)', default=>'Desconocido'
    }) ?></p>
    <details class="mail-provider-details"><summary>Editar configuración</summary>
    <?php if ($account['status']==='disabled'): ?>
      <p>La cuenta está deshabilitada. Consulta al administrador.</p>
    <?php elseif ($account['provider']==='custom' && $customSetup && $setupCsrf!==''): ?>
      <?php
      $editAccount=$account;$editEndpoints=[];
      try {
          foreach ((new \ArcadeCloud\Drive\Mail\Accounts\MailEndpointRepository($app->db(),$owner))->listEndpoints((int)$account['id'],true) as $endpoint) $editEndpoints[$endpoint['protocol']]=$endpoint;
      } catch (Throwable) { $editEndpoints=[]; }
      ?>
      <?php require __DIR__ . '/custom-setup-view.php'; ?>
      <?php unset($editAccount,$editEndpoints); ?>
    <?php elseif ($account['provider']==='custom'): ?>
      <p>El administrador debe habilitar el registro de cuentas y los proveedores IMAP y SMTP personalizados.</p>
      <?php if ($adminSetupCsrf!==''): ?><button type="button" data-mail-view="tools" data-mail-open-admin>Configurar el alta de correo</button><?php endif; ?>
    <?php elseif ($account['provider']==='institutional'): ?>
      <p>Los servidores de este buzón son institucionales y los administra el servidor de correo. Para Titan se requiere una cuenta IMAP / SMTP personalizada; no se modificará el proveedor de esta cuenta automáticamente.</p>
    <?php else: ?>
      <p>Este proveedor utiliza OAuth y sus servidores no se editan manualmente.</p>
    <?php endif; ?>
    </details>
    <?php if (in_array($account['status'],['pending','reauth_required'],true)): ?>
      <?php if ($runtimeCsrf!==''): ?>
        <p>Para habilitar la recepción, abre la bandeja de entrada, selecciona esta cuenta y pulsa Verificar acceso IMAP.</p>
        <button type="button" data-mail-view="inbox">Ir a verificar acceso IMAP</button>
      <?php else: ?>
        <p>El administrador debe habilitar verificación IMAP y bandeja en Configurar el alta de correo.</p>
      <?php endif; ?>
    <?php endif; ?>
    <button type="button" class="mail-remove-button" data-mail-remove="<?= $e($account['id']) ?>"
      data-mail-address="<?= $e($account['email']) ?>" aria-label="Eliminar cuenta <?= $e($account['email']) ?>">Eliminar cuenta</button>
  </li>
<?php endforeach; ?>
</ul>
<dialog class="mail-remove-dialog" data-mail-remove-dialog data-csrf="<?= $e($accountRemovalCsrf) ?>" aria-labelledby="mail-remove-title" aria-describedby="mail-remove-consequences">
  <h2 id="mail-remove-title">Eliminar cuenta</h2>
  <p data-mail-remove-address></p>
  <div id="mail-remove-consequences">
    <p>Perderás el acceso a esta cuenta desde ArcadeCloud. Se eliminarán sus credenciales, borradores locales, firma, historial de intentos de envío y preferencias de archivo y respaldo automático.</p>
    <p>El buzón y los mensajes del proveedor seguirán disponibles. Los correos, adjuntos y respaldos que ya guardaste en S3 se conservarán en <strong>Mis datos → Email</strong>.</p>
  </div>
  <label class="mail-remove-acknowledgement">
    <input type="checkbox" data-mail-remove-acknowledge>
    Entiendo qué datos perderé y acepto eliminar esta cuenta de ArcadeCloud.
  </label>
  <p data-mail-remove-status role="status"></p>
  <div class="mail-remove-actions">
    <button type="button" data-mail-remove-cancel autofocus>Cancelar</button>
    <button type="button" class="mail-remove-button" data-mail-remove-confirm disabled>Eliminar cuenta</button>
  </div>
</dialog>
<?php endif; ?>
</section>
<?php if ($state === 'available' && $submissionCsrf === ''): ?>
<section class="mail-panel mail-compose" data-mail-panel="compose" hidden>
  <h2>Redactar correo</h2>
  <?php if ($adminSetupCsrf !== ''): ?>
    <p>Activa «Permitir redactar y enviar desde cuentas autorizadas» en Configurar el alta de correo.</p>
    <button type="button" data-mail-view="tools" data-mail-open-admin>Configurar envío</button>
  <?php else: ?>
    <p>El administrador debe habilitar el envío para que puedas redactar desde tus cuentas.</p>
  <?php endif; ?>
</section>
<?php elseif ($submissionCsrf !== ''): require __DIR__ . '/compose-view.php'; endif; ?>
<script src="js/mail.js?v=<?= (int)filemtime(__DIR__ . '/js/mail.js') ?>"></script>
<?php if (($mailAutomaticArchive || $mailPeriodicBackup) && $runtimeCsrf !== ''): ?><script src="js/archive-preferences.js?v=<?= (int)filemtime(__DIR__ . '/js/archive-preferences.js') ?>"></script><?php endif; ?>
<?php if ($adminSetupCsrf !== ''): ?><script src="js/admin-setup.js?v=<?= (int)filemtime(__DIR__ . '/js/admin-setup.js') ?>"></script><?php endif; ?>
<?php if ($submissionCsrf !== ''): ?><script src="js/compose.js?v=<?= (int)filemtime(__DIR__ . '/js/compose.js') ?>"></script><?php endif; ?>
<?php if ($runtimeCsrf !== ''): ?><script src="js/inbox.js?v=<?= (int)filemtime(__DIR__ . '/js/inbox.js') ?>"></script><?php endif; ?>
<script src="js/custom-setup.js"></script>
<script src="js/oauth-setup.js"></script>
</body></html>

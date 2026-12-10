<?php
if (!defined('APP_BOOTSTRAP_LOADED') || !isset($oauthProvider,$oauthProviders,$setupCsrf,$e) || !in_array($oauthProvider,$oauthProviders,true)) {http_response_code(404);exit;}
?>
<form class="mail-oauth-setup" method="post" data-provider="<?= $e($oauthProvider) ?>" data-csrf="<?= $e($setupCsrf) ?>">
<label>Dirección de correo <input type="email" name="email" required maxlength="254" autocomplete="off"></label>
<p>La autorización utilizará una ventana externa. No introduzcas aquí tu contraseña.</p>
<button type="submit" disabled>Preparar autorización</button>
<p data-oauth-status role="status" aria-live="polite"></p>
<a data-oauth-continue target="_blank" rel="noopener noreferrer" hidden>Continuar con el proveedor</a>
</form>

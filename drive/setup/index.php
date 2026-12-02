<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Setup\BootstrapSetupAuth;

$driveRoot = dirname(__DIR__);
require_once $driveRoot . '/src/Setup/BootstrapSetupAuth.php';

$auth = new BootstrapSetupAuth();
$token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';
if ($token !== '') {
    $ok = $auth->acceptActivationToken($token);
    header('Location: ./' . ($ok ? '' : '?activation=invalid'));
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <link rel="icon" href="../assets/esforzados-favicon.svg" type="image/svg+xml">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>ArcadeCloud Setup</title>
  <style>
    :root{color-scheme:dark}*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,Segoe UI,sans-serif;background:#111827;color:#e5e7eb}main{max-width:1100px;margin:0 auto;padding:32px 18px 60px}.card{background:#1f2937;border:1px solid #374151;border-radius:14px;padding:20px;margin:16px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}.field{display:flex;flex-direction:column;gap:6px}label{font-size:.9rem;color:#cbd5e1}input,select{width:100%;padding:10px 12px;border-radius:8px;border:1px solid #4b5563;background:#111827;color:#fff}button,.button{border:0;border-radius:8px;padding:10px 15px;background:#0891b2;color:#fff;font-weight:600;cursor:pointer;text-decoration:none;display:inline-block}button.secondary{background:#374151}.muted{color:#9ca3af}.ok{color:#34d399}.warn{color:#fbbf24}.error{color:#f87171}.hidden{display:none!important}.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.status{padding:10px 12px;border-radius:8px;background:#111827;margin:12px 0;white-space:pre-wrap}.secret-note{font-size:.82rem;color:#9ca3af}h1,h2,h3{margin-top:0}code{color:#67e8f9}
  </style>
</head>
<body>
<main>
  <h1>ArcadeCloud Setup</h1>
  <p class="muted">Instalación básica en 3 pasos: Base de datos → AWS/S3 → primer superadmin. Lo demás se configura después desde ArcadeCloud.</p>
  <div id="globalStatus" class="status">Cargando estado…</div>

  <section id="loginCard" class="card hidden">
    <h2>Supervisor temporal</h2>
    <p class="muted">Este acceso sólo administra la instalación inicial. No abre el Drive ni FederationCloud.</p>
    <div class="grid">
      <div class="field"><label>Usuario</label><input id="setupUsername" value="arcadecloud" autocomplete="username"></div>
      <div class="field"><label>Contraseña inicial</label><input id="setupPassword" type="password" autocomplete="current-password"></div>
    </div>
    <div class="row" style="margin-top:14px"><button id="btnSetupLogin">Entrar al setup</button></div>
  </section>

  <section id="setupPanel" class="hidden">
    <div class="card">
      <h2>1. Base de datos</h2>
      <div id="databaseFields" class="grid"></div>
      <div class="row" style="margin-top:14px"><button data-save-group="database">Probar y guardar MySQL</button></div>
    </div>

    <div class="card">
      <h2>2. AWS / S3</h2>
      <div id="awsFields" class="grid"></div>
      <div class="row" style="margin-top:14px"><button data-save-group="aws">Guardar AWS</button></div>
    </div>

    <div class="card">
      <h2>3. Primer superadmin</h2>
      <p class="muted">Correo SMTP, tokens AWS, mirrors y otras funciones quedan para Configuración avanzada dentro de ArcadeCloud.</p>
      <p class="muted">Al crear este usuario se elimina la credencial temporal y <code>/setup</code> queda bloqueado.</p>
      <div class="grid">
        <div class="field"><label>Nombre</label><input id="adminFirstname" autocomplete="given-name"></div>
        <div class="field"><label>Apellido</label><input id="adminLastname" autocomplete="family-name"></div>
        <div class="field"><label>Identificador</label><input id="adminCurp" maxlength="18"></div>
        <div class="field"><label>Sexo</label><select id="adminGender"><option value="Masculino">Masculino</option><option value="Femenino">Femenino</option><option value="Otro">Otro</option></select></div>
        <div class="field"><label>Fecha de nacimiento</label><input id="adminBirthdate" type="date"></div>
        <div class="field"><label>Correo</label><input id="adminEmail" type="email" autocomplete="email"></div>
        <div class="field"><label>Contraseña</label><input id="adminPassword" type="password" autocomplete="new-password"><span class="secret-note">Mínimo 10 caracteres.</span></div>
        <div class="field"><label>Dirección</label><input id="adminAddress"></div>
        <div class="field"><label>Colonia</label><input id="adminNeighborhood"></div>
        <div class="field"><label>Código postal</label><input id="adminPostalcode" maxlength="10"></div>
        <div class="field"><label>Estado</label><input id="adminState"></div>
        <div class="field"><label>País</label><input id="adminCountry"></div>
        <div class="field"><label>Teléfono de casa</label><input id="adminHomephone" maxlength="15"></div>
        <div class="field"><label>Teléfono móvil</label><input id="adminMobilephone" maxlength="15"></div>
      </div>
      <div class="row" style="margin-top:14px"><button id="btnCreateSuperadmin">Crear superadmin y finalizar instalación</button><button id="btnSetupLogout" class="secondary">Cerrar sesión temporal</button></div>
    </div>
  </section>

  <section id="completedCard" class="card hidden">
    <h2>Instalación cerrada</h2>
    <p>El supervisor temporal ya no está disponible. HTTPS y FederationCloud quedaron finalizados y registrados.</p>
    <a class="button" href="../">Abrir ArcadeCloud Drive</a>
  </section>
</main>
<script src="../js/setup.js"></script>
</body>
</html>

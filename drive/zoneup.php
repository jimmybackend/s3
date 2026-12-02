<?php
declare(strict_types=1);

require_once __DIR__ . '/app_bootstrap.php';

use ArcadeCloud\Drive\Sharing\ShareTokenStore;
use ArcadeCloud\Drive\Upload\AdminMultipartUploadService;
use ArcadeCloud\Drive\Upload\PublicUploadInvitation;
use ArcadeCloud\Drive\View\UserIdentityPresenter;

$app = \ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session = $app->session();
$session->start();
$actorUserId = $session->isAuthenticated() ? $session->userId() : 0;
$adminUploadCsrf = (string)$session->get('admin_upload_csrf', '');
if (!preg_match('/\A[a-f0-9]{64}\z/', $adminUploadCsrf)) {
    $adminUploadCsrf = bin2hex(random_bytes(32));
    $session->set('admin_upload_csrf', $adminUploadCsrf);
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$adminUpload = $app->adminMultipartUploadService();
$action = (string)($_POST['action'] ?? '');
$renderForm = in_array($action, ['', 'select'], true);
$photoLimit = AdminMultipartUploadService::MAX_PHOTO_BYTES;
if (function_exists('ini_parse_quantity')) {
    foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
        $limit = ini_parse_quantity((string)ini_get($setting));
        if ($limit > 32768) {
            $photoLimit = min($photoLimit, $limit - ($setting === 'post_max_size' ? 32768 : 0));
        }
    }
}
$invitationToken = (string)($action === '' ? ($_GET['invitacion'] ?? '') : ($_POST['invitation'] ?? ''));
$selection = (string)($_POST['selection'] ?? '');
$selections = array_filter((array)$session->get('public_upload_selections', []),
    static fn(array $entry): bool => $entry['until'] > time());
$scope = $selections[$selection] ?? null;
$targetUser = null;
$destination = $scope['folder_scope'] ?? null;
$invite = null;
$availableUsers = [];
$formError = '';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $action === '' && !empty($_SERVER['CONTENT_LENGTH'])) {
        $renderForm = false;
        throw new RuntimeException('La foto supera el tamaño aceptado por el servidor.', 413);
    }
    if ($action !== '' && !hash_equals($adminUploadCsrf, (string)($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('La página venció. Vuelve a abrir el enlace.', 403);
    }
    $invitationToken = $scope['token'] ?? $invitationToken;
    if ($invitationToken !== '') {
        $dir = sys_get_temp_dir() . '/arcadecloud-public-upload-invitations';
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo abrir el almacén de invitaciones.');
        }
        $invitations = new PublicUploadInvitation(new ShareTokenStore($dir . '/tokens.json'));
        $invite = $invitations->find($invitationToken);
        if ($invite === null) {
            throw new RuntimeException('El enlace de carga venció o no es válido.', 403);
        }
    }

    $destination = $invite ?? $destination;
    $allowedUserId = (int)($destination['user_id'] ?? $actorUserId);
    $allowPublicSelection = $destination === null;
    // Direct ZoneUp lists only active aliases. An invitation stays restricted
    // to its original recipient, including when opened through ZoneUp.
    if ($allowPublicSelection && $renderForm) {
        foreach ($adminUpload->users() as $user) {
            if ($user['userstatus'] === 'Activo') {
                $availableUsers[(int)$user['id']] = $user;
            }
        }
    } elseif ($allowedUserId > 0) {
        $user = $adminUpload->targetUser($allowedUserId);
        if ($user['userstatus'] === 'Activo') {
            $availableUsers[$allowedUserId] = $user;
        }
    }

    if ($action === 'select') {
        $chosenId = filter_var($_POST['target_user_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$chosenId || !isset($availableUsers[$chosenId])) {
            throw new RuntimeException('Selecciona un destinatario disponible.', 403);
        }
        if ($allowPublicSelection) {
            $destination = PublicUploadInvitation::folderScope($chosenId, (string)($_POST['reference'] ?? ''));
        }
        $id = bin2hex(random_bytes(16));
        $selections[$id] = [
            'user_id' => $chosenId,
            'token' => $invitationToken,
            'folder_scope' => $invite === null ? $destination : null,
            'until' => time() + 86400,
        ];
        $session->set('public_upload_selections', array_slice($selections, -30, null, true));
        // Render this upload session in the POST response. The selection
        // identifier is sent only in subsequent upload request bodies.
        $selection = $id;
        $scope = $selections[$id];
        $allowedUserId = $chosenId;
    }

    if ($scope !== null && $scope['user_id'] === $allowedUserId) {
        $targetUser = $availableUsers[$allowedUserId] ?? null;
    }
    if (!$renderForm) {
        if ($targetUser === null || $destination === null) {
            throw new RuntimeException('Primero confirma el destinatario en el enlace de carga.', 403);
        }
        // Several photo requests may run at once. Release the browser session lock.
        $session->closeWrite();
        if ($action !== 'photo') {
            throw new RuntimeException('Acción de carga inválida.', 400);
        }
        $result = $adminUpload->uploadPhoto(
            $actorUserId, $allowedUserId, $destination, $_FILES['photo'] ?? [], $_POST['relative_folder'] ?? ''
        );
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    if (!in_array($status, [400, 403, 409, 413], true)) {
        $status = 500;
        error_log('[ArcadeCloud public upload] ' . $error::class);
    }
    http_response_code($status);
    $message = $status === 500 ? 'No se pudo guardar la carga. Intenta de nuevo.' : $error->getMessage();
    if (!$renderForm) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message, 'moderation_blocked' => $status === 409], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $formError = $message;
}

$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$stylesVersion = is_file(__DIR__ . '/css/styles.css') ? (int)filemtime(__DIR__ . '/css/styles.css') : 1;
$responsiveVersion = is_file(__DIR__ . '/css/responsive.css') ? (int)filemtime(__DIR__ . '/css/responsive.css') : 1;
$upCssVersion = is_file(__DIR__ . '/css/up-page.css') ? (int)filemtime(__DIR__ . '/css/up-page.css') : 1;
$themeBridgeVersion = is_file(__DIR__ . '/js/theme-state-bridge.js') ? (int)filemtime(__DIR__ . '/js/theme-state-bridge.js') : 1;

// ========================== UI ==========================
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8" />
<title>Subir fotos de un expediente · ArcadeCloud</title>
<link rel="icon" href="assets/esforzados-favicon.svg" type="image/svg+xml">
<meta name="viewport" content="width=device-width,initial-scale=1" />
<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="css/styles.css?v=<?= $stylesVersion ?>">
<link rel="stylesheet" href="css/responsive.css?v=<?= $responsiveVersion ?>">
<style>
  :root { --bg:#0b1020; --card:#0f172a; --muted:#9ca3af; --text:#e5e7eb; --accent:#4f46e5; --success:#16a34a; --warn:#f59e0b; --danger:#ef4444; }
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--text);font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Arial}
  .panel{width:min(1200px,95vw);margin:5vh auto;background:linear-gradient(to bottom right,#0c1428,#070b16);
         border:1px solid #1f2937;border-radius:18px;padding:28px 28px 32px;box-shadow:0 10px 40px rgba(0,0,0,.5)}
  h1{margin:0 0 10px;font-weight:700;font-size:28px}
  p.sub{margin:0 0 22px;color:var(--muted);font-size:15px}
  .grid{display:grid;gap:14px;grid-template-columns:1fr}
  @media(min-width:900px){.grid{grid-template-columns:2fr 1fr}}
  .uploader{border:1px dashed #334155;border-radius:16px;padding:24px;display:grid;gap:14px;background:#0b1222}
  .uploader input[type=file]{width:100%;padding:12px;background:#0b1222;color:var(--muted);border:1px solid #1f2937;border-radius:12px;font-size:15px}
  .row{display:flex;gap:12px;flex-wrap:wrap;align-items:center}
  .btn{appearance:none;border:0;background:var(--accent);color:#fff;padding:12px 18px;border-radius:12px;cursor:pointer;font-weight:700;font-size:15px;transition:transform .06s ease,opacity .2s ease}
  .btn.secondary{background:transparent;color:var(--muted);border:1px solid #273046}
  .btn[disabled]{opacity:.55;cursor:not-allowed}
  .btn:active{transform:translateY(1px)}
  .progress{width:100%;height:12px;background:#0b1020;border-radius:999px;overflow:hidden;border:1px solid #1f2937}
  .bar{height:100%;width:0;background:linear-gradient(90deg,#4f46e5,#22c55e);transition:width .2s ease}
  .status{margin-top:12px;font-size:15px;color:var(--muted);display:grid;gap:6px;max-height:260px;overflow:auto}
  .status .ok{color:var(--success)} .status .warn{color:var(--warn)} .status .err{color:var(--danger)}
  .meta{color:var(--muted);font-size:14px;display:grid;gap:6px}
  code.key{font-family:ui-monospace,Menlo,Consolas,monospace;color:#a78bfa;word-break:break-all}
  .pill{display:inline-block;padding:6px 10px;border-radius:999px;background:#0f172a;border:1px solid #1f2937;color:var(--muted);font-size:13px}
  .result-wrap{width:min(1200px,95vw);margin:18px auto 36px}
  .result{background:#0f172a;border:1px solid #1f2937;border-radius:16px;padding:16px 18px;display:none}
  .result h2{margin:0 0 10px;font-size:18px}
  .result .k{color:#9aa7ff}
</style>
<link rel="stylesheet" href="css/up-page.css?v=<?= $upCssVersion ?>">
<script defer src="js/theme-state-bridge.js?v=<?= $themeBridgeVersion ?>"></script>
</head>
<body class="ui-theme theme-neon-green theme-dark vision-normal ascii-on up-page">

<nav class="navbar navbar-expand-lg navbar-dark px-3 drive-navbar">
  <span class="navbar-brand d-flex align-items-center">
    <img src="ellogo.png" width="48" height="38" class="drive-brand-logo mr-2" alt="">
    Cloud Drive
  </span>
</nav>

<?php if ($formError !== ''): ?>
  <div class="panel" role="alert"><?= $e($formError) ?></div>
<?php endif; ?>

<?php if ($targetUser === null): ?>
<div class="panel">
  <h1>Subir fotos de un expediente</h1>
  <?php if ($availableUsers !== []): ?>
    <form method="post" action="zoneup.php" class="uploader">
      <input type="hidden" name="action" value="select">
      <input type="hidden" name="csrf" value="<?= $e($adminUploadCsrf) ?>">
      <input type="hidden" name="invitation" value="<?= $e($invitationToken) ?>">
      <label for="upload-user">Seleccionar destinatario</label>
      <select id="upload-user" name="target_user_id" class="form-control" required>
        <option value="">Elige el destinatario</option>
        <?php foreach ($availableUsers as $user): ?>
          <option value="<?= (int)$user['id'] ?>"><?= $e(UserIdentityPresenter::alias($user['email'])) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($destination !== null): ?>
        <p>Expediente: <strong><?= $e($destination['label']) ?></strong></p>
      <?php else: ?>
        <label for="zone-reference">Nombre de la carpeta o referencia del expediente</label>
        <input id="zone-reference" name="reference" class="form-control" maxlength="80" required>
      <?php endif; ?>
      <button class="btn" type="submit">Abrir zona de carga</button>
    </form>
  <?php elseif ($formError === ''): ?>
    <p class="sub">No hay destinatarios disponibles para recibir fotos.</p>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="panel">
  <h1>Subir fotos de un expediente</h1>
  <p class="sub">Destinatario: <strong><?= $e(UserIdentityPresenter::alias($targetUser['email'])) ?></strong>
    · Carpeta: <strong><?= $e($destination['label']) ?></strong></p>
  <div class="uploader" id="zoneup" data-max-bytes="<?= $photoLimit ?>" data-selection="<?= $e($selection) ?>" data-csrf="<?= $e($adminUploadCsrf) ?>">
    <button id="photo-dropzone" type="button" aria-describedby="photo-limit">
      <i class="fas fa-cloud-arrow-up" aria-hidden="true"></i>
      <strong>Arrastra fotos o carpetas aquí</strong>
      <span>Pulsa esta zona para elegir fotos</span>
    </button>
    <input id="photos" type="file" multiple hidden accept="image/jpeg,image/png,image/webp,image/avif,image/heic,image/heif,.heic,.heif">
    <input id="photo-folder" type="file" webkitdirectory multiple hidden>
    <div class="zoneup-toolbar">
      <button id="choose-photo-folder" type="button" class="btn secondary" aria-describedby="photo-limit" hidden>Elegir carpeta</button>
      <p id="photo-limit" class="sub">Hasta <?= $e(number_format(floor($photoLimit / 104857.6) / 10, 1, ',', '') . ' MB') ?> por foto.</p>
    </div>
    <p id="photo-folder-message" class="sub" role="status" hidden></p>
    <div class="zoneup-toolbar">
      <p id="photo-status" role="status">Todavía no has seleccionado fotos.</p>
      <button class="btn secondary" type="button" id="retry-photos" hidden>Reintentar fallidas</button>
    </div>
    <ul id="photo-list" aria-label="Estado de las fotos" hidden></ul>
    <noscript>Activa JavaScript para usar la carga de fotos.</noscript>
  </div>
  <form class="mt-3" method="get" action="zoneup.php">
    <button type="submit" class="btn btn-outline-light">Subir en nueva carpeta o expediente</button>
  </form>
</div>
<script defer src="js/zoneup.js?v=<?= (int)filemtime(__DIR__ . '/js/zoneup.js') ?>"></script>
<?php endif; ?>
</body>
</html>

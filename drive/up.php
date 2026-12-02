<?php
declare(strict_types=1);

require_once __DIR__ . '/app_bootstrap.php';

use ArcadeCloud\Drive\Sharing\ShareTokenStore;
use ArcadeCloud\Drive\Upload\AdminMultipartUploadService;
use ArcadeCloud\Drive\Upload\PublicUploadInvitation;
use ArcadeCloud\Drive\View\UserIdentityPresenter;

$app = \ArcadeCloud\Drive\Core\ApplicationKernel::app();
$bulkUpload = $bulkUpload ?? false;
$page = $bulkUpload ? 'zoneup.php' : 'up.php';
$pageTitle = $bulkUpload ? 'Subir fotos de un expediente' : 'Subida reanudable a S3';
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
$renderForm = in_array($action, ['', 'select', 'issue'], true);
$photoLimit = AdminMultipartUploadService::MAX_PHOTO_BYTES;
if ($bulkUpload && function_exists('ini_parse_quantity')) {
    foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
        $limit = ini_parse_quantity((string)ini_get($setting));
        if ($limit > 32768) {
            $photoLimit = min($photoLimit, $limit - ($setting === 'post_max_size' ? 32768 : 0));
        }
    }
}
$invitationToken = (string)($action === '' ? ($_GET['invitacion'] ?? '') : ($_POST['invitation'] ?? ''));
$selection = (string)($action === '' && !$bulkUpload ? ($_GET['carga'] ?? '') : ($_POST['selection'] ?? ''));
$selections = array_filter((array)$session->get('public_upload_selections', []),
    static fn(array $entry): bool => $entry['until'] > time());
$scope = $selections[$selection] ?? null;
if (!$bulkUpload && isset($scope['folder_scope'])) {
    $scope = null;
}
$targetUser = null;
$destination = $scope['folder_scope'] ?? null;
$invite = null;
$availableUsers = [];
$issuedToken = '';
$formError = '';

try {
    if ($bulkUpload && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $action === '' && !empty($_SERVER['CONTENT_LENGTH'])) {
        $renderForm = false;
        throw new RuntimeException('La foto supera el tamaño aceptado por el servidor.', 413);
    }
    if ($action !== '' && !hash_equals($adminUploadCsrf, (string)($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('La página venció. Vuelve a abrir el enlace.', 403);
    }
    $invitationToken = $scope['token'] ?? $invitationToken;
    if ($action === 'issue' || $invitationToken !== '') {
        $dir = sys_get_temp_dir() . '/arcadecloud-public-upload-invitations';
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo abrir el almacén de invitaciones.');
        }
        $invitations = new PublicUploadInvitation(new ShareTokenStore($dir . '/tokens.json'));
        if ($action === 'issue') {
            if ($bulkUpload || $actorUserId <= 0) {
                throw new RuntimeException('Inicia sesión en Drive para crear un enlace.', 403);
            }
            $issuedToken = $invitations->issue($actorUserId, (string)($_POST['reference'] ?? ''));
            $invitationToken = $issuedToken;
        }

        $invite = $invitations->find($invitationToken);
        if ($invite === null) {
            throw new RuntimeException('El enlace de carga venció o no es válido.', 403);
        }
    }

    $destination = $invite ?? $destination;
    $allowedUserId = (int)($destination['user_id'] ?? $actorUserId);
    $allowPublicSelection = $bulkUpload && $destination === null;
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
        if (!$bulkUpload) {
            header('Location: ' . $page . '?carga=' . $id, true, 303);
            exit;
        }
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
        if ($targetUser === null || ($bulkUpload && $destination === null)) {
            throw new RuntimeException('Primero confirma el destinatario en el enlace de carga.', 403);
        }
        // Several photo requests may run at once. Release the browser session lock.
        $session->closeWrite();
        if ($bulkUpload && $action === 'photo') {
            $result = $adminUpload->uploadPhoto(
                $actorUserId, $allowedUserId, $destination, $_FILES['photo'] ?? [], $_POST['relative_folder'] ?? ''
            );
        } elseif (!$bulkUpload) {
            $result = $adminUpload->handle($actorUserId, $allowedUserId, $action, $_POST, $_FILES, $destination);
        } else {
            throw new RuntimeException('Acción de carga inválida.', 400);
        }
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
$selectionQuery = $bulkUpload || $targetUser === null ? '' : '?carga=' . $selection;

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
<title><?= $e($pageTitle) ?> · ArcadeCloud</title>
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
  <?php if ($bulkUpload): ?>
    <span class="navbar-brand d-flex align-items-center">
      <img src="ellogo.png" width="48" height="38" class="drive-brand-logo mr-2" alt="">
      Cloud Drive
    </span>
  <?php else: ?>
    <a class="navbar-brand d-flex align-items-center" href="s3.php" title="Volver al Drive">
      <img src="ellogo.png" width="48" height="38" class="drive-brand-logo mr-2" alt="Logo">
      Cloud Drive
    </a>
    <div class="ml-auto d-flex align-items-center">
      <a class="btn btn-outline-light btn-sm" href="s3.php"><i class="fas fa-arrow-left mr-1"></i>Drive</a>
    </div>
  <?php endif; ?>
</nav>

<?php if ($formError !== ''): ?>
  <div class="panel" role="alert"><?= $e($formError) ?></div>
<?php endif; ?>

<?php if ($targetUser === null): ?>
<div class="panel">
  <h1><?= $e($pageTitle) ?></h1>
  <?php if ($issuedToken !== ''): ?>
    <p class="sub">Comparte el enlace con quien tenga que enviar las fotos. Vence en 7 días.</p>
    <p><a href="zoneup.php?invitacion=<?= $e($issuedToken) ?>">Enlace para subir fotos</a></p>
    <p><a href="up.php?invitacion=<?= $e($issuedToken) ?>">Enlace para subir un archivo</a></p>
  <?php endif; ?>
  <?php if ($availableUsers !== []): ?>
    <form method="post" action="<?= $e($page) ?>" class="uploader">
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
      <?php elseif ($bulkUpload): ?>
        <label for="zone-reference">Nombre de la carpeta o referencia del expediente</label>
        <input id="zone-reference" name="reference" class="form-control" maxlength="80" required>
      <?php endif; ?>
      <button class="btn" type="submit"><?= $bulkUpload ? 'Abrir zona de carga' : 'Continuar' ?></button>
    </form>
  <?php elseif ($bulkUpload && $formError === ''): ?>
    <p class="sub">No hay destinatarios disponibles para recibir fotos.</p>
  <?php elseif ($actorUserId === 0 && $formError === ''): ?>
    <p class="sub">Abre el enlace de carga que te compartió el destinatario.</p>
  <?php endif; ?>
  <?php if (!$bulkUpload && $actorUserId > 0 && $destination === null): ?>
  <details class="mt-3">
    <summary>Crear un enlace con destinatario fijo</summary>
    <form method="post" action="<?= $e($page) ?>" class="uploader mt-3">
      <input type="hidden" name="action" value="issue">
      <input type="hidden" name="csrf" value="<?= $e($adminUploadCsrf) ?>">
      <label for="upload-reference">Nombre o referencia del expediente</label>
      <input id="upload-reference" name="reference" class="form-control" maxlength="80" required>
      <button class="btn" type="submit">Crear enlace para recibir archivos</button>
    </form>
  </details>
  <?php endif; ?>
  <?php if (!$bulkUpload): ?>
    <p class="mt-3"><a href="zoneup.php<?= $invitationToken !== '' ? '?invitacion=' . $e($invitationToken) : '' ?>">Subir varias fotos</a></p>
  <?php endif; ?>
</div>
</body>
</html>
<?php return; endif; ?>

<?php if ($bulkUpload && $destination !== null): ?>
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
</body>
</html>
<?php return; endif; ?>

<div class="panel">

  <div style="margin-bottom:15px;">
    <span class="pill">
      Usuario destino:
      <strong>
        <?= htmlspecialchars(\ArcadeCloud\Drive\View\UserIdentityPresenter::alias((string)$targetUser['email']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </strong>
    </span>

    <a
      href="up.php<?= $invitationToken === '' ? '' : '?invitacion=' . $e($invitationToken) ?>"
      style="margin-left:10px;color:#9aa7ff;"
    >
      Seleccionar destinatario
    </a>
    <a class="ml-2" href="zoneup.php<?= $e($selectionQuery) ?>">Subir varias fotos</a>

    <button
      type="button"
      id="refreshPageBtn"
      class="btn secondary"
      style="margin-left:10px;padding:6px 10px;"
      title="Recargar esta página como F5"
    >
      <i class="fas fa-rotate-right" aria-hidden="true"></i>
      Actualizar página
    </button>
  </div>
  <h1>Subida reanudable a S3 (Directo)</h1>
  <p class="sub">
    Subida multipart directa a Amazon S3.
    PHP únicamente autoriza y registra la operación;
    los datos del archivo viajan directamente desde tu navegador a S3.
  </p>

  <div class="grid">
    <div class="uploader">
      <input id="file" type="file" />
      <div class="row">
        <button class="btn" id="startBtn">Iniciar subida</button>
        <button class="btn secondary" id="pauseBtn" disabled>Pausar</button>
        <button class="btn secondary" id="resumeBtn" disabled>Reanudar</button>
        <span class="pill" id="chunkInfo">Tamaño de paquete: 15 MB</span>
      </div>

      <div class="progress"><div class="bar" id="bar"></div></div>
      <div class="status" id="status"></div>
    </div>

    <div>
      <div class="meta">
        <div><strong>Archivo:</strong> <span id="fn">—</span></div>
        <div><strong>Peso:</strong> <span id="fs">—</span></div>
        <div><strong>UploadId:</strong> <code class="key" id="uploadId">—</code></div>
        <div><strong>Objeto S3:</strong> <code class="key" id="s3key">—</code></div>
      </div>
    </div>
  </div>
</div>

<div class="result-wrap">
  <div class="result" id="result">
    <h2>Resultado</h2>
    <div><span class="k">Objeto S3:</span> <code class="key" id="resKey">—</code></div>
    <div><span class="k">Ruta:</span> <code class="key" id="resUrl">—</code></div>
    <div id="resLinkWrap" style="margin-top:8px;display:none;">
      <a id="resLink" href="#" target="_blank" style="text-decoration:none;border:1px solid #334155;padding:8px 10px;border-radius:10px;color:#e5e7eb;">Abrir enlace temporal</a>
    </div>
  </div>
</div>

<script>
(() => {
  const $ = (id) => document.getElementById(id);

  const UPLOAD_SELECTION = <?= json_encode($selection) ?>;
  const ADMIN_UPLOAD_CSRF =
    <?= json_encode($adminUploadCsrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const fileInput = $('file'), startBtn=$('startBtn'), pauseBtn=$('pauseBtn'), resumeBtn=$('resumeBtn');
  const refreshPageBtn=$('refreshPageBtn');
  const bar=$('bar'), status=$('status'), fn=$('fn'), fs=$('fs'), uploadIdEl=$('uploadId'), s3keyEl=$('s3key');
  const resultBox=$('result'), resKey=$('resKey'), resUrl=$('resUrl'), resLink=$('resLink'), resLinkWrap=$('resLinkWrap');

  // =====================================================
  // MULTIPART DIRECT-TO-S3
  // =====================================================
  // Los archivos NO atraviesan PHP.
  // PHP solo crea el multipart, firma partes y completa.
  let CHUNK_SIZE = 32 * 1024 * 1024;

  // Dos conexiones en móvil y tres en escritorio.
  const MAX_WORKERS =
    /Android|iPhone|iPad|Mobile/i.test(navigator.userAgent)
      ? 2
      : 3;

  function elegirChunk(file) {
    const connection =
      navigator.connection ||
      navigator.mozConnection ||
      navigator.webkitConnection ||
      null;

    const type =
      String(connection?.effectiveType || '').toLowerCase();

    const downlink =
      Number(connection?.downlink || 0);

    /*
     * Ya no estamos limitados por upload_max_filesize/post_max_size,
     * porque el chunk no atraviesa PHP.
     *
     * Valores conservadores pero rápidos:
     *
     * lenta       -> 8 MB
     * 3G          -> 16 MB
     * normal      -> 32 MB
     * rápida      -> 64 MB
     * muy rápida  -> 128 MB
     */
    let mb = 32;

    if (
      type === 'slow-2g' ||
      type === '2g'
    ) {
      mb = 8;

    } else if (
      type === '3g' ||
      (downlink > 0 && downlink < 5)
    ) {
      mb = 16;

    } else if (downlink >= 50) {
      mb = 128;

    } else if (
      downlink >= 10 ||
      type === '4g'
    ) {
      mb = 64;
    }

    /*
     * Para archivos pequeños no necesitamos bloques enormes.
     */
    if (file && file.size < 100 * 1024 * 1024) {
      mb = Math.min(mb, 16);
    }

    /*
     * S3 multipart admite hasta 10,000 partes.
     * Dejamos margen y aumentamos automáticamente el chunk
     * cuando el archivo sea extraordinariamente grande.
     */
    if (file && file.size > 0) {
      const MB = 1024 * 1024;

      const minimumByParts =
        Math.ceil(
          file.size /
          9900 /
          MB
        );

      mb = Math.max(
        mb,
        minimumByParts
      );
    }

    /*
     * Límite práctico del uploader web.
     */
    mb = Math.max(8, Math.min(256, mb));

    return mb * 1024 * 1024;
  }

  // Si una conexión directa navegador -> S3 falla temporalmente,
  // reintentamos el mismo paquete antes de pausar la subida.
  const MAX_RETRIES = 5;
  const RETRY_BASE_MS = 1500;

  const sleep = (ms) => new Promise(resolve => setTimeout(resolve, ms));

  function createIdleState() {
    return {
      paused:false,
      failed:false,
      file:null,
      uploadId:null,
      s3key:null,
      taskId:null,
      etags:{},
      totalParts:0,
      nextPart:1,
      inFlight:0,
      uploadedBytes:0,
      aborters:new Map(),
      progressBytes:new Map()
    };
  }

  let state = createIdleState();

  const humanSize = (n)=>{const u=['B','KB','MB','GB','TB'];let i=0,v=n;while(v>1024&&i<u.length-1){v/=1024;i++;}return `${v.toFixed(1)} ${u[i]}`;};
  const msg = (t,c='')=>{const d=document.createElement('div'); if(c)d.classList.add(c); d.textContent=t; status.appendChild(d); status.scrollTop=status.scrollHeight;};
  const setProgress=(p)=>{
    bar.style.width = `${Math.max(0, Math.min(100, p))}%`;
  };

  function resetUploaderForNextFile() {
    for (const controller of state.aborters.values()) {
      try { controller.abort(); } catch (_e) {}
    }

    state = createIdleState();

    if (fileInput) fileInput.value = '';
    fn.textContent = '—';
    fs.textContent = '—';
    uploadIdEl.textContent = '—';
    s3keyEl.textContent = '—';

    setProgress(0);

    startBtn.disabled = false;
    pauseBtn.disabled = true;
    resumeBtn.disabled = true;

    msg('Listo para seleccionar y subir otro archivo.', 'ok');
  }

  function actualizarProgresoDirecto() {
    if (!state.file || !state.file.size) {
      setProgress(0);
      return;
    }

    let inFlightBytes = 0;

    for (const bytes of state.progressBytes.values()) {
      inFlightBytes += Number(bytes || 0);
    }

    const total =
      Math.min(
        state.file.size,
        state.uploadedBytes + inFlightBytes
      );

    setProgress(
      (total / state.file.size) * 100
    );
  }

  async function postForm(action, data, signal) {
    const form=new FormData();

    form.append('action', action);
    form.append('selection', UPLOAD_SELECTION);
    form.append('csrf', ADMIN_UPLOAD_CSRF);

    for (const [k,v] of Object.entries(data)) {
      if(v!==undefined && v!==null) {
        form.append(k,v);
      }
    }

    const res=await fetch(location.pathname,{method:'POST',body:form,signal});
    const raw=await res.text().catch(()=> '');
    let payload=null;
    try { payload=raw ? JSON.parse(raw) : null; } catch(_e) {}

    if(!res.ok){
      const error=new Error(
        payload && payload.error
          ? payload.error
          : (`HTTP ${res.status}: ${raw || res.statusText}`)
      );
      if(payload && payload.moderation_blocked) {
        error.moderationBlocked=true;
      }
      throw error;
    }

    if(!payload || typeof payload!=='object') {
      throw new Error('El servidor no devolvió una respuesta JSON válida.');
    }

    return payload;
  }

  function calcNextMissingPart(et){const nums=Object.keys(et).map(n=>+n).sort((a,b)=>a-b); let e=1; for(const n of nums){ if(n!==e) return e; e++; } return e; }

  async function initUpload(){
    state.file=fileInput.files?.[0];
    state.failed=false;
    if(!state.file){ msg('Selecciona un archivo para comenzar.','warn'); return; }
    fn.textContent=state.file.name;
    fs.textContent=humanSize(state.file.size);

    CHUNK_SIZE =
      elegirChunk(state.file);

    const chunkInfo =
      document.getElementById('chunkInfo');

    if (chunkInfo) {
      chunkInfo.textContent =
        'Directo a S3 · ' +
        humanSize(CHUNK_SIZE) +
        ' · ' +
        MAX_WORKERS +
        (MAX_WORKERS === 1 ? ' conexión' : ' conexiones');
    }

    msg('Verificando sesión previa…');
    let data={found:false};
    try { data = await postForm('resume',{filename:state.file.name,filesize:state.file.size}); }
    catch(e){ msg(`No se pudo verificar sesión previa, se iniciará una nueva. Detalle: ${e.message}`,'warn'); }

    if(data && data.found){

      if (data.chunk_size) {
        CHUNK_SIZE =
          Number(data.chunk_size);
      }

      state.uploadId=data.uploadId; state.s3key=data.key; state.etags=data.etags||{};
      state.taskId=String(data.task_id||'');
      msg('Sesión previa encontrada. Sincronizando…','ok');
    } else {
      try{
        const init=await postForm('init',{
          filename:state.file.name,
          filesize:state.file.size,
          mime:state.file.type||'application/octet-stream',
          chunk_size:CHUNK_SIZE
        });

        if (init.chunk_size) {
          CHUNK_SIZE =
            Number(init.chunk_size);
        }
        state.uploadId=init.uploadId; state.s3key=init.key; state.etags={};
        state.taskId=String(init.task_id||'');
        msg('Sesión creada en S3 y registrada en Tareas.','ok');
      }catch(e){ msg(`No se pudo iniciar la subida: ${e.message}`,'err'); return; }
    }

    uploadIdEl.textContent=state.uploadId||'—'; s3keyEl.textContent=state.s3key||'—';

    state.totalParts=Math.max(1, Math.ceil(state.file.size/CHUNK_SIZE));
    // Calcular bytes ya subidos según ETags conocidos
    let uploadedParts = Object.keys(state.etags).map(n=>+n).filter(n=>n>0);
    let uploadedBytes = 0;
    for(const pn of uploadedParts){ const end=Math.min(state.file.size, pn*CHUNK_SIZE); const start=(pn-1)*CHUNK_SIZE; uploadedBytes += Math.max(0, end-start); }
    state.uploadedBytes = uploadedBytes;
    state.nextPart = calcNextMissingPart(state.etags);
    setProgress(Math.min(100,(uploadedBytes/state.file.size)*100));

    startBtn.disabled=true; pauseBtn.disabled=false; resumeBtn.disabled=true;
    state.paused=false;
    scheduleWorkers();
  }

  function scheduleWorkers(){
    while(!state.paused && state.inFlight < MAX_WORKERS && state.nextPart <= state.totalParts){
      const partNumber = state.nextPart++;
      uploadPartParallel(partNumber).catch(e=>{
        const aborted =
          e && (
            e.name === 'AbortError' ||
            String(e.message || '').toLowerCase().includes('abort')
          );

        // Pausar manualmente no debe marcar la sesión como fallida.
        if (state.paused && aborted) {
          return;
        }

        msg(`Error definitivo en paquete ${partNumber}: ${e.message}`,'err');
        state.failed=true;
        state.paused=true;
        if (state.taskId) {
          postForm('fail', {task_id:state.taskId, detail:`Error en paquete ${partNumber}: ${e.message}`}).catch(() => {});
        }
        pauseBtn.disabled=true;
        resumeBtn.disabled=false;
      });
    }
    if (!state.paused && !state.failed && state.inFlight===0 && state.nextPart>state.totalParts) {
      if (Object.keys(state.etags).length >= state.totalParts) {
        completeUpload();
      } else {
        msg('No se completa: faltan paquetes confirmados.', 'err');
      }
    }
  }

  async function solicitarUrlParte(partNumber, signal) {
    const signed = await postForm(
      'sign',
      {
        uploadId: state.uploadId,
        key: state.s3key,
        partNumber: partNumber
      },
      signal
    );

    if (!signed || !signed.url) {
      throw new Error(
        `No se pudo obtener URL presignada para la parte ${partNumber}.`
      );
    }

    return signed.url;
  }

  function putDirectoS3(
    url,
    blob,
    partNumber,
    signal
  ) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();

      xhr.open(
        'PUT',
        url,
        true
      );

      xhr.timeout = 0;

      xhr.upload.onprogress = function (event) {
        if (!event.lengthComputable) {
          return;
        }

        state.progressBytes.set(
          partNumber,
          event.loaded
        );

        actualizarProgresoDirecto();
      };

      xhr.onload = function () {
        state.progressBytes.delete(partNumber);

        if (
          xhr.status < 200 ||
          xhr.status >= 300
        ) {
          reject(
            new Error(
              `S3 respondió HTTP ${xhr.status} en la parte ${partNumber}.`
            )
          );
          return;
        }

        const etag =
          String(
            xhr.getResponseHeader('ETag') || ''
          )
          .replace(/^"|"$/g, '')
          .trim();

        if (!etag) {
          reject(
            new Error(
              'S3 recibió la parte pero no expuso ETag. ' +
              'Verifica ExposeHeaders: ETag en CORS.'
            )
          );
          return;
        }

        resolve(etag);
      };

      xhr.onerror = function () {
        state.progressBytes.delete(partNumber);
        actualizarProgresoDirecto();

        reject(
          new Error(
            `Error de red enviando directamente a S3 la parte ${partNumber}.`
          )
        );
      };

      xhr.onabort = function () {
        state.progressBytes.delete(partNumber);
        actualizarProgresoDirecto();

        const error = new Error(
          `Parte ${partNumber} cancelada.`
        );

        error.name = 'AbortError';

        reject(error);
      };

      if (signal) {
        if (signal.aborted) {
          xhr.abort();
          return;
        }

        signal.addEventListener(
          'abort',
          () => {
            try {
              xhr.abort();
            } catch (_) {}
          },
          { once: true }
        );
      }

      xhr.send(blob);
    });
  }

  async function uploadPartDirecto(
    partNumber,
    blob,
    signal
  ) {
    /*
     * Pedimos una URL nueva en cada intento.
     * La petición a PHP pesa apenas unos bytes.
     */
    const url = await solicitarUrlParte(
      partNumber,
      signal
    );

    return putDirectoS3(
      url,
      blob,
      partNumber,
      signal
    );
  }

  async function uploadPartParallel(partNumber){
    const f=state.file;
    const start=(partNumber-1)*CHUNK_SIZE, end=Math.min(start+CHUNK_SIZE,f.size), blob=f.slice(start,end);
    msg(`Subiendo paquete ${partNumber}/${state.totalParts}…`);
    const controller = new AbortController();
    state.aborters.set(partNumber, controller);
    state.inFlight++;

    try {
      // Direct-to-S3 real: PHP solo genera la URL presignada.
      // El mismo paquete puede reintentarse sin reiniciar el multipart.
      let etag = '';
      let lastError = null;

      for (let attempt = 1; attempt <= MAX_RETRIES; attempt++) {
        try {
          etag = await uploadPartDirecto(
            partNumber,
            blob,
            controller.signal
          );

          if (etag) {
            if (attempt > 1) {
              msg(
                `Paquete ${partNumber}: recuperado correctamente en intento ${attempt}/${MAX_RETRIES}.`,
                'ok'
              );
            }
            break;
          }

        } catch (e) {
          lastError = e;

          if (controller.signal.aborted) {
            throw e;
          }

          if (attempt < MAX_RETRIES) {
            const delay = RETRY_BASE_MS * attempt;

            msg(
              `Paquete ${partNumber}: intento ${attempt}/${MAX_RETRIES} falló. Reintentando en ${(delay / 1000).toFixed(1)} s…`,
              'warn'
            );

            await sleep(delay);
          }
        }
      }

      if (!etag) {
        throw lastError || new Error(
          `No se pudo confirmar el paquete ${partNumber} después de ${MAX_RETRIES} intentos.`
        );
      }

      state.progressBytes.delete(partNumber);
      state.etags[partNumber] = etag;
      state.uploadedBytes += (end - start);
      actualizarProgresoDirecto();
      if (state.taskId) {
        const pct = state.file && state.file.size
          ? Math.min(99, Math.floor((state.uploadedBytes / state.file.size) * 100))
          : 0;
        postForm('progress', {
          task_id: state.taskId,
          status: 'running',
          progress: pct,
          detail: `Paquete ${partNumber} de ${state.totalParts} confirmado.`,
          bytes_total: state.file?.size || 0,
          bytes_uploaded: state.uploadedBytes,
          parts_total: state.totalParts,
          part_number: Object.keys(state.etags).length
        }).catch(() => {});
      }
      msg(`Paquete ${partNumber} confirmado (${( (end-start)/1024/1024 ).toFixed(1)} MB).`,'ok');

    } finally {
      state.inFlight--;
      state.aborters.delete(partNumber);
      state.progressBytes.delete(partNumber);
      // Programar más trabajos si hay pendientes
      if(!state.paused && !state.failed) scheduleWorkers();
    }
  }

  async function completeUpload(){
    msg('Completando subida en S3…');
    try{
      const r=await postForm('complete',{
        uploadId:state.uploadId,
        key:state.s3key,
        etags:JSON.stringify(state.etags),
        filename:state.file.name,
        filesize:state.file.size,
        task_id:state.taskId||''
      });
      setProgress(100);
      msg(`Subida finalizada. Objeto: ${r.objectUrl || state.s3key}`,'ok');
      if (r.registered) {
        msg(`Registrado en Mi Drive · ${r.registered_route || 'uploads/'} · ${r.registered_at_utc || ''} UTC`,'ok');
      }

      // Bloque Resultado
      const objectUrl = r.objectUrl || ('s3://' + (state.s3key || ''));
      resKey.textContent = r.key || state.s3key || '—';
      resUrl.textContent = objectUrl;
      if (r.url) { resLink.href = r.url; resLinkWrap.style.display='block'; }
      resultBox.style.display='block';

      resetUploaderForNextFile();
    }catch(e){
      if(e && e.moderationBlocked){
        msg(`Bloqueado por moderación: ${e.message}`,'err');
        resetUploaderForNextFile();
        return;
      }

      msg(`Error al completar: ${e.message}`,'err');
      pauseBtn.disabled=true; resumeBtn.disabled=false;
    }
  }

  if (refreshPageBtn) {
    refreshPageBtn.addEventListener('click', () => {
      window.location.reload();
    });
  }

  startBtn.addEventListener('click', initUpload);
  pauseBtn.addEventListener('click',()=>{
    state.paused=true;
    for (const c of state.aborters.values()) { try{ c.abort(); }catch(_e){} }
    state.aborters.clear();
    if (state.taskId) {
      postForm('progress', {
        task_id:state.taskId,
        status:'pending',
        progress:state.file?.size ? Math.floor((state.uploadedBytes/state.file.size)*100) : 0,
        detail:'Subida pausada; puede reanudarse.',
        bytes_total:state.file?.size||0,
        bytes_uploaded:state.uploadedBytes,
        parts_total:state.totalParts,
        part_number:Object.keys(state.etags||{}).length
      }).catch(() => {});
    }
    pauseBtn.disabled=true; resumeBtn.disabled=false; msg('Subida pausada.','warn');
  });
  resumeBtn.addEventListener('click', async ()=>{
    if(!state.file || !state.uploadId){ msg('No hay sesión para reanudar.','warn'); return; }
    state.paused=false; resumeBtn.disabled=true; pauseBtn.disabled=false;
    try{
      const r=await postForm('resume',{filename:state.file.name,filesize:state.file.size,uploadId:state.uploadId,key:state.s3key,task_id:state.taskId||''});
      if(r.found){
        state.taskId=String(r.task_id||state.taskId||'');
        state.etags=r.etags||state.etags;
        // recalcular bytes subidos
        let uploadedBytes=0;
        for(const pn of Object.keys(state.etags)){ const n=+pn; if(!n) continue; const end=Math.min(state.file.size, n*CHUNK_SIZE); const start=(n-1)*CHUNK_SIZE; uploadedBytes += Math.max(0,end-start); }
        state.uploadedBytes = uploadedBytes;
        setProgress(Math.min(100,(uploadedBytes/state.file.size)*100));
        // reprogramar a partir del siguiente faltante
        const nums=Object.keys(state.etags).map(n=>+n).sort((a,b)=>a-b);
        let e=1; for(const n of nums){ if(n!==e) break; e++; }
        state.nextPart = e;
        if (state.taskId) {
          postForm('progress', {
            task_id:state.taskId,
            status:'running',
            progress:state.file.size ? Math.floor((state.uploadedBytes/state.file.size)*100) : 0,
            detail:'Subida reanudada.',
            bytes_total:state.file.size,
            bytes_uploaded:state.uploadedBytes,
            parts_total:state.totalParts,
            part_number:Object.keys(state.etags).length
          }).catch(() => {});
        }
        scheduleWorkers();
        msg(`Sesión sincronizada. Continuando en el paquete ${state.nextPart}.`,'ok');
      } else {
        msg('No se encontró sesión previa.','warn');
      }
    }catch(e){ msg(`No se pudo sincronizar: ${e.message}`,'warn'); }
  });
})();
</script>
</body>
</html>

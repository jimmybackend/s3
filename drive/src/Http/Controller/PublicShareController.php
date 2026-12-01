<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Http\Request;
use ArcadeCloud\Drive\Sharing\ShareException;
use ArcadeCloud\Drive\View\FileViewHelper;
use ArcadeCloud\Drive\View\SharePageRenderer;
use Throwable;

final class PublicShareController
{
    public function __construct(
        private DriveApplication $app,
        private Request $request,
        private ?SharePageRenderer $renderer = null
    ) {
        $this->renderer ??= new SharePageRenderer();
    }

    public function handle(string $endpointKind): void
    {
        $this->securityHeaders();
        if ($this->request->method() === 'POST' && $endpointKind === 'texto' && $this->request->postString('action') === 'book_ai_layout') {
            $this->handleBookLayout();
            return;
        }
        if ($this->request->method() === 'POST' && $endpointKind === 'texto' && $this->request->postString('action') === 'link_transcript_video') {
            $this->linkTranscriptVideo();
            return;
        }
        if ($this->request->method() === 'POST') {
            $this->handlePrivatePost($endpointKind);
            return;
        }

        if ($this->request->method() !== 'GET') {
            $this->renderError(new ShareException('Método no permitido.', 405));
            return;
        }

        $this->handleGet($endpointKind);
    }

    public function legacy(): void
    {
        $this->securityHeaders();
        if ($this->request->method() !== 'GET') {
            $this->renderError(new ShareException('Método no permitido.', 405));
            return;
        }

        try {
            $token = $this->request->queryString(
                't',
                $this->request->queryString('token')
            );

            if ($token === '') {
                throw new ShareException('Falta parámetro de token.', 400);
            }

            $share = $this->app->shareAccessService()->publicToken($token,$this->request->hasQuery('download'));

            if ($this->request->hasQuery('direct') || $this->request->hasQuery('download')) {
                header('Location: ' . (string)$share['url']);
                exit;
            }

            $kind = $this->renderer->resolveKind(
                '',
                (string)($share['tipo'] ?? 'otro'),
                (string)$share['key']
            );

            $content = $kind === 'text'
                ? $this->app->shareAccessService()->readPublicContent($share)
                : null;

            header('Content-Type: text/html; charset=UTF-8');
            echo $this->renderer->render($kind, $share, $content, $this->request->queryString('Transcripcion') === '1', $this->request->queryString('Extraccion') === '1');
        } catch (ShareException $e) {
            $this->renderError($e);
        } catch (Throwable $e) {
            $this->renderError(new ShareException('No se pudo abrir el enlace compartido.', 500));
        }
    }

    private function handleBookLayout(): void
    {
        try {
            $origin = $this->request->serverString('HTTP_ORIGIN');
            $host = $this->request->serverString('HTTP_HOST');
            $originHost = (string)parse_url($origin, PHP_URL_HOST);
            $originPort = parse_url($origin, PHP_URL_PORT);
            if ($originPort !== null && $originPort !== false) $originHost .= ':' . $originPort;
            if ($host === '' || $originHost === '' || !hash_equals(strtolower($host), strtolower($originHost))) throw new ShareException('Origen no permitido.', 403);
            $token = $this->request->queryString('t');
            if ($token !== '') {
                $share = $this->app->shareAccessService()->publicToken($token);
                $content = $this->app->shareAccessService()->readPublicContent($share);
            } else {
                $key = $this->request->queryString('archivo', $this->request->queryString('key'));
                $userId = $this->authenticatedUserId();
                $content = $this->app->shareAccessService()->privateContent($userId, $key)['contenido'];
                $token = 'private|' . $userId . '|' . $key;
            }
            // Only a server-loaded page is sent to Bedrock; client-supplied text is ignored.
            $pages = (new \ArcadeCloud\Drive\View\ExtractedTextReader())->pages(json_decode((string)$content, true));
            $rawPage = $this->request->postString('page');
            if (!ctype_digit($rawPage)) throw new ShareException('Hoja inválida.', 400);
            $index = (int)$rawPage;
            if (!isset($pages[$index])) throw new ShareException('Hoja no disponible.', 404);
            (new \ArcadeCloud\Drive\Security\UserDirectoryRepository($this->app->db()))->requireById(1);
            $result = (new \ArcadeCloud\Drive\Book\BookAiLayoutService(
                \Config::getBedrockRuntime(),
                \ArcadeCloud\Drive\Activity\ActivityCostRecorder::fromDatabase($this->app->db()),
                new \ArcadeCloud\Drive\Book\BookLayoutStore()
            ))->format($pages[$index]['text'], $token, $this->request->serverString('REMOTE_ADDR'), $index + 1);
            JsonResponse::send($result);
        } catch (ShareException $e) {
            JsonResponse::send(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
        } catch (Throwable $e) {
            // No provider errors, credentials, source text or bearer token in public responses.
            JsonResponse::send(['ok' => false, 'message' => 'Formato IA no disponible. Se conserva el texto original.'], 503);
        }
    }

    private function handlePrivatePost(string $endpointKind): void
    {
        try {
            $userId = $this->authenticatedUserId();
            $key = $this->request->postString('archivo');
            if ($key === '') {
                throw new ShareException('Archivo no especificado.', 400);
            }

            if ($endpointKind === 'texto') {
                $result = $this->app->shareAccessService()->privateContent($userId, $key);
                JsonResponse::send([
                    'estado' => 'ok',
                    'contenido' => $result['contenido'],
                ]);
            }

            $result = $this->app->shareAccessService()->privateUrl($userId, $key);
            JsonResponse::send([
                'estado' => 'ok',
                'url' => $result['url'],
            ]);
        } catch (ShareException $e) {
            JsonResponse::send([
                'estado' => 'error',
                'mensaje' => $e->getMessage(),
            ], $e->httpStatus());
        } catch (Throwable $e) {
            JsonResponse::send([
                'estado' => 'error',
                'mensaje' => 'No se pudo procesar el archivo.',
            ], 500);
        }
    }

    private function handleGet(string $endpointKind): void
    {
        try {
            $token = $this->request->queryString('t');

            if ($token !== '') {
                $share = $this->app->shareAccessService()->publicToken($token,$this->request->hasQuery('download'));
            } else {
                $key = $this->request->queryString(
                    'archivo',
                    $this->request->queryString('key')
                );
                if ($key === '') {
                    throw new ShareException('Archivo no especificado.', 400);
                }

                $share = $this->app->shareAccessService()->privateUrl(
                    $this->authenticatedUserId(),
                    $key
                );
                $share['tipo'] = 'otro';
            }

            if ($this->request->hasQuery('direct') || $this->request->hasQuery('download')) {
                header('Location: ' . (string)$share['url']);
                exit;
            }

            $kind = $this->renderer->resolveKind(
                $endpointKind,
                (string)($share['tipo'] ?? 'otro'),
                (string)$share['key']
            );

            if ($this->request->hasQuery('json')) {
                if ($kind === 'text') {
                    JsonResponse::send([
                        'estado' => 'ok',
                        'archivo' => $share['key'],
                        'contenido' => $this->contentFor($share, $token !== ''),
                    ]);
                }

                JsonResponse::send([
                    'estado' => 'ok',
                    'archivo' => $share['key'],
                    'url' => $share['url'],
                ]);
            }

            $transcription = $this->request->queryString('Transcripcion') === '1';
            $extraction = $this->request->queryString('Extraccion') === '1';
            $videoEnabled = $endpointKind === 'texto' && $kind === 'text' && $transcription && !$extraction;
            $canLink = $videoEnabled && $token !== '' && $this->canLinkTranscriptVideo($share);
            $origin = $videoEnabled ? $this->transcriptionOrigin($share) : null;
            $video = $videoEnabled ? $this->transcriptionVideo($share, $origin) : null;
            if ($videoEnabled && $this->request->queryString('video_stream') === '1') {
                if ($video === null) {
                    throw new ShareException('El video no está disponible para este enlace.', 404);
                }
                header('Location: ' . $video, true, 302);
                exit;
            }

            $content = $kind === 'text' ? $this->contentFor($share, $token !== '') : null;
            $videoOptions = $videoEnabled ? [
                'available' => $video !== null,
                'link_csrf' => $canLink ? $this->transcriptLinkCsrf() : '',
                'has_origin' => $origin !== null,
                'linked' => !empty($share['transcript_video_token']) || !empty($share['transcript_video_file_id']),
            ] : null;
            header('Content-Type: text/html; charset=UTF-8');
            echo $this->renderer->render($kind, $share, $content, $transcription, $extraction, $videoOptions);
        } catch (ShareException $e) {
            $this->renderError($e);
        } catch (Throwable $e) {
            $this->renderError(new ShareException('No se pudo abrir el enlace compartido.', 500));
        }
    }

    private function transcriptionVideo(array $transcript, ?array $origin): ?string
    {
        try {
            $videoToken = $this->request->queryString('video_token');
            if ($videoToken === '' && (!empty($transcript['transcript_video_token']) || !empty($transcript['transcript_video_file_id']))) {
                $this->app->fileRecordLocator()->requireReadableByKey((int)$transcript['owner_id'], (string)$transcript['key']);
                $videoToken = (string)($transcript['transcript_video_token'] ?? '');
            }
            if ($videoToken !== '') {
                try {
                    $video = $this->sharedVideo($videoToken);
                    return $this->app->shareAccessService()->transcriptVideoUrl($transcript, $video);
                } catch (\RuntimeException $e) {
                    // A withdrawn pairing should still allow an owner to use the original.
                }
            }
            if (!empty($transcript['transcript_video_file_id'])) {
                try {
                    $video = $this->app->shareFileRepository()->requireStableOwnedById(
                        (int)$transcript['owner_id'],
                        (int)$transcript['transcript_video_file_id']
                    );
                    return $this->app->shareAccessService()->transcriptVideoUrl($transcript, ['key' => $video['_key']]);
                } catch (ShareException $e) {
                    // A removed or locked source is unavailable to the public.
                }
            }
            return $origin === null ? null : $this->app->shareObjectStorage()->presignedUrl((string)$origin['_key']);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function transcriptionOrigin(array $transcript): ?array
    {
        try {
            $userId = $this->authenticatedUserId();
            $locator = $this->app->fileRecordLocator();
            $file = $locator->requireReadableByKey($userId, (string)$transcript['key']);
            $metadata = FileViewHelper::metadataArray($file['Metadatos'] ?? null);
            if (($metadata['servicio'] ?? '') !== 'Amazon Transcribe' || !is_string($metadata['origen_encriptado'] ?? null)) {
                return null;
            }

            $video = $locator->requireReadableByKey($userId, $metadata['origen_encriptado']);
            $origin = FileViewHelper::metadataArray($video['Metadatos'] ?? null);
            if (($origin['servicio'] ?? '') === 'ArcadeCloud Media Worker'
                && ($origin['operacion'] ?? '') === 'extract_mp3'
                && is_string($origin['origen_encriptado'] ?? null)) {
                $video = $locator->requireReadableByKey($userId, $origin['origen_encriptado']);
            }
            $kind = $this->renderer->resolveKind('', '', (string)$video['Nombre']);
            return $kind === 'video' ? $video : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function sharedVideo(string $token): array
    {
        $video = $this->app->shareAccessService()->publicToken($token);
        $owner = (int)$video['owner_id'];
        if ($owner > 0) {
            $this->app->fileRecordLocator()->requireReadableByKey($owner, (string)$video['key']);
        }
        if ($this->renderer->resolveKind('', '', (string)$video['nombre']) !== 'video'
            && $this->renderer->resolveKind('', '', (string)$video['key']) !== 'video') {
            throw new ShareException('El enlace debe corresponder a un video.', 400);
        }
        return $video;
    }

    private function canLinkTranscriptVideo(array $share): bool
    {
        $owner = (int)($share['owner_id'] ?? 0);
        if ($owner <= 0 || ($share['legal_bridge'] ?? false)) return false;
        try {
            return $this->authenticatedUserId() === $owner;
        } catch (ShareException $e) {
            return false;
        }
    }

    private function transcriptLinkCsrf(): string
    {
        $session = $this->app->session();
        $csrf = (string)$session->get('upload_csrf', '');
        if ($csrf === '') {
            $csrf = bin2hex(random_bytes(32));
            $session->set('upload_csrf', $csrf);
        }
        return $csrf;
    }

    private function linkTranscriptVideo(): void
    {
        try {
            $userId = $this->authenticatedUserId();
            $expected = (string)$this->app->session()->get('upload_csrf', '');
            $sent = $this->request->serverString('HTTP_X_DRIVE_CSRF');
            if ($expected === '' || !hash_equals($expected, $sent) || $this->request->queryString('Transcripcion') !== '1') {
                throw new ShareException('No se pudo validar la solicitud.', 403);
            }
            $token = $this->request->queryString('t');
            $share = $this->app->shareAccessService()->publicToken($token);
            if (!$this->canLinkTranscriptVideo($share)
                || $this->renderer->resolveKind('texto', (string)$share['tipo'], (string)$share['key']) !== 'text') {
                throw new ShareException('El enlace de transcripción debe pertenecer a tu cuenta.', 403);
            }
            $this->app->fileRecordLocator()->requireReadableByKey($userId, (string)$share['key']);
            if ($this->request->postString('unlink') === '1') {
                $this->app->shareTokenStore()->linkTranscriptVideo($token, $userId, null);
                JsonResponse::send(['ok' => true]);
            }
            $videoToken = $this->request->postString('video_token');
            $fileId = 0;
            if ($this->request->postString('use_original') === '1') {
                $origin = $this->transcriptionOrigin($share);
                if ($origin === null) {
                    throw new ShareException('La transcripción no tiene un video original disponible.', 404);
                }
                $fileId = (int)$origin['id_'];
                $this->app->shareFileRepository()->requireStableOwnedById($userId, $fileId);
                $videoToken = '';
            } else {
                $video = $this->sharedVideo($videoToken);
                if ((int)$video['owner_id'] !== $userId) {
                    throw new ShareException('Selecciona un video compartido desde tu cuenta.', 403);
                }
            }
            $this->app->shareTokenStore()->linkTranscriptVideo($token, $userId, $videoToken, $fileId);
            JsonResponse::send(['ok' => true]);
        } catch (ShareException $e) {
            JsonResponse::send(['ok' => false, 'message' => $e->getMessage()], $e->httpStatus());
        } catch (Throwable $e) {
            JsonResponse::send(['ok' => false, 'message' => 'No se pudo vincular el video.'], 400);
        }
    }

    private function contentFor(array $share, bool $public): string
    {
        if ($public) {
            return $this->app->shareAccessService()->readPublicContent($share);
        }

        return (string)$this->app->shareAccessService()->privateContent(
            $this->authenticatedUserId(),
            (string)$share['key']
        )['contenido'];
    }

    private function authenticatedUserId(): int
    {
        $session = $this->app->session();
        $session->start();
        if (!$session->isAuthenticated() || $session->userId() <= 0) {
            throw new ShareException('Sesión inválida.', 401);
        }

        return $session->userId();
    }

    private function securityHeaders(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
    }

    private function renderError(ShareException $e): void
    {
        http_response_code($e->httpStatus());
        header('Content-Type: text/html; charset=UTF-8');
        echo $this->renderer->error($e->getMessage());
    }
}

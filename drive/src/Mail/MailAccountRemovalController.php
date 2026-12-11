<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\Accounts\MailAccountRepository;
use ArcadeCloud\Drive\Mail\Setup\MailSetupHttpGuard;
use JsonException;
use RuntimeException;

final class MailAccountRemovalController
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function remove(array $server, callable $readBody): void
    {
        $session = $this->app->session();
        $session->start();
        try {
            $owner = $session->userId();
            if (!$session->isAuthenticated() || $owner < 1) {
                throw new RuntimeException('Inicia sesión en ArcadeCloud.', 401);
            }
            MailSetupHttpGuard::authorize($server, (string)$session->get('mail_account_removal_csrf', ''));
            $body = $readBody();
            if (!is_string($body) || strlen($body) > 256) {
                throw new RuntimeException('Solicitud inválida.', 400);
            }
            try {
                $input = json_decode($body, true, 3, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('Solicitud inválida.', 400);
            }
            $value = $input['account'] ?? null;
            $accountId = is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) ? (int)$value : 0;
            if (!is_array($input) || count($input) !== 2 || ($input['acknowledge'] ?? null) !== true
                || $accountId < 1 || (string)$accountId !== $value) {
                throw new RuntimeException('Solicitud inválida.', 400);
            }

            $db = $this->app->db();
            (new MailRuntimeCapacity($db))->run($owner, static function () use ($db, $owner, $accountId): array {
                if (!(new MailAccountRepository($db, $owner))->remove($accountId)) {
                    throw new RuntimeException('La cuenta ya no está disponible.', 404);
                }
                return [];
            });
            $session->set('mail_account_removed', true);
        } finally {
            $session->closeWrite();
        }
    }
}

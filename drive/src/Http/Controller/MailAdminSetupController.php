<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Admin\PrivilegedServerHelper;
use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
use ArcadeCloud\Drive\Mail\Setup\MailCloudSchemaMigrationService;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use ArcadeCloud\Drive\Mail\Setup\MailSetupHttpGuard;
use ArcadeCloud\Drive\Mail\Submission\MailRuntimeSmtp;
use ArcadeCloud\Drive\Security\SuperAdminReauthenticationService;
use InvalidArgumentException;
use JsonException;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;
use Throwable;

final class MailAdminSetupController
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function handle(array $server): void
    {
        $session = $this->app->session();
        $session->start();
        $response = ['ok'=>false, 'error'=>'Configuración de correo no disponible.'];
        $status = 503;
        try {
            if (!$session->isAuthenticated() || !$session->isSuperAdmin() || $session->userId() < 1) {
                throw new RuntimeException('Se requiere una sesión de superusuario.', 403);
            }
            MailSetupHttpGuard::authorize($server, (string)$session->get('mail_admin_setup_csrf', ''));
            $db = $this->app->db();
            $access = $db->prepare("SELECT 1 FROM Users WHERE id=? AND userstatus='Activo' AND system_role='superadmin'");
            $actor = $session->userId();
            $access->bind_param('i', $actor);
            $authorized = $access->execute() && is_array($access->get_result()->fetch_row());
            $access->close();
            if (!$authorized) throw new RuntimeException('Se requiere un superusuario activo.', 403);

            $raw = file_get_contents('php://input', false, null, 0, 16385);
            if (!is_string($raw) || strlen($raw) > 16384) throw new RuntimeException('Solicitud demasiado grande.', 413);
            $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new RuntimeException('Solicitud inválida.', 400);
            $helper = new PrivilegedServerHelper();
            if ($data === ['action'=>'diagnostics']) {
                $settings = $this->diagnostics($db);
            } elseif ($data === ['action'=>'read']) {
                $settings = $helper->mailSetupSettings();
            } elseif (($data['action'] ?? null) === 'save') {
                $changes = $data['settings'] ?? null;
                $password = $data['password'] ?? null;
                if (!is_array($changes) || !is_string($password) || $password === '' || strlen($password) > 1024
                    || !is_int($changes['owner_id'] ?? null) || $changes['owner_id'] < 1 || $changes['owner_id'] > 2147483647) {
                    throw new RuntimeException('Revisa el ID de usuario y confirma tu contraseña.', 400);
                }
                $now = time();
                if ((int)$session->get('mail_admin_setup_last_attempt', 0) > $now - 3) {
                    throw new RuntimeException('Espera antes de volver a intentar.', 429);
                }
                $session->set('mail_admin_setup_last_attempt', $now);
                (new SuperAdminReauthenticationService($this->app))->verify($password);
                $owner = $changes['owner_id'];
                if (!empty($changes['mailboxes'])) {
                    $target = $db->prepare("SELECT 1 FROM Users WHERE id=? AND userstatus='Activo'");
                    $target->bind_param('i', $owner);
                    $active = $target->execute() && is_array($target->get_result()->fetch_row());
                    $target->close();
                    if (!$active) throw new RuntimeException('El usuario asignado debe estar activo.', 400);
                }

                $needsKeys = ($changes['enabled'] ?? null) === true && ($changes['desktop_setup_enabled'] ?? null) === true
                    && (($changes['institutional'] ?? null) === true || ($changes['custom'] ?? null) === true);
                if ($needsKeys || ($changes['submission_enabled'] ?? false) === true || ($changes['archive_enabled'] ?? false) === true
                    || ($changes['automatic_archive_enabled'] ?? false) === true || ($changes['backup_enabled'] ?? false) === true) {
                    try {
                        (new MailCloudSchemaMigrationService($db))->reconcile();
                    } catch (Throwable $error) {
                        error_log('Mail Cloud archive schema reconciliation failed with code ' . (int)$error->getCode());
                        throw new RuntimeException(MailCloudSchemaMigrationService::failureMessage($error), 503);
                    }
                }

                // Generate a first key only when the installed mail schema has no saved credentials.
                $changes['initialize_keys'] = false;
                if ($needsKeys) {
                    try {
                        $result = $db->query('SELECT 1 FROM MailCloudCredentials LIMIT 1');
                        if ($result === false) throw new RuntimeException('Esquema no disponible.');
                        $changes['initialize_keys'] = $result->fetch_row() === null;
                    } catch (Throwable $error) {
                        error_log('Mail Cloud schema reconciliation failed with code ' . (int)$error->getCode());
                        throw new RuntimeException(MailCloudSchemaMigrationService::failureMessage($error), 503);
                    }
                }
                $settings = $helper->mailSetupSettings($changes);
            } else {
                throw new RuntimeException('Acción inválida.', 400);
            }
            $response = ['ok'=>true, 'settings'=>$settings];
            $status = 200;
        } catch (InvalidArgumentException $error) {
            $response['error'] = $error->getMessage();
            $status = 403;
        } catch (JsonException) {
            $response['error'] = 'Solicitud inválida.';
            $status = 400;
        } catch (RuntimeException $error) {
            if (!$error instanceof mysqli_sql_exception) $response['error'] = $error->getMessage();
            if (in_array($error->getCode(), [400,403,405,413,415,429,503], true)) $status = $error->getCode();
        } catch (Throwable) {
            // Do not return database, process or request details.
        } finally {
            if (function_exists('sodium_memzero')) {
                if (is_string($password ?? null)) sodium_memzero($password);
                if (is_string($data['password'] ?? null)) sodium_memzero($data['password']);
                if (is_string($raw ?? null)) sodium_memzero($raw);
            }
            $session->closeWrite();
        }
        JsonResponse::send($response, $status);
    }

    private function diagnostics(mysqli $db): array
    {
        $extensions = [];
        foreach (['mailparse', 'mbstring', 'sodium', 'curl', 'mysqli'] as $name) {
            $extensions[$name] = extension_loaded($name);
        }
        $extensions['dom'] = class_exists(\Dom\HTMLDocument::class);

        $schema = null;
        $config = null;
        $keys = false;
        try {
            $schema = (new MailCloudSchemaMigrationService($db))->isReady();
        } catch (Throwable) {
            // A failed check is distinct from a confirmed incomplete schema.
        }
        try {
            $config = MailDesktopConfig::load();
        } catch (Throwable) {
            // Keep the runtime report available before initial configuration.
        }
        try {
            MailCredentialKeyFile::load();
            $keys = true;
        } catch (Throwable) {
            // Never include key metadata, filenames or loader error details.
        }

        return [
            'php_version'=>PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
            'extensions'=>$extensions,
            'schema'=>$schema,
            'keys'=>$keys,
            'configured'=>is_array($config),
            'inbox'=>($config['enabled'] ?? false) && ($config['runtime_enabled'] ?? false),
            'submission'=>($config['enabled'] ?? false) && ($config['submission_enabled'] ?? false),
            'institutional_smtp_configured'=>isset($config['institutional_submission']),
            'institutional_smtp_credentials'=>MailRuntimeSmtp::institutionalCredentialsAvailable(),
            'archive'=>($config['enabled'] ?? false) && ($config['archive']['enabled'] ?? false),
        ];
    }

}

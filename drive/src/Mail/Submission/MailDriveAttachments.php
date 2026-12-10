<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use ArcadeCloud\Drive\Application\{FileAccessService, FileListService};
use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\View\FileViewHelper;
use RuntimeException;
use Throwable;

final class MailDriveAttachments
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function listing(int $owner, string $requested, int $page): array
    {
        $paths = $this->app->userStoragePath();
        $root = $paths->rootForUser($owner);
        $prefix = $paths->normalizeForUser($requested, $owner);
        $folders = $this->app->folderRepository();
        if ($prefix !== $root && $folders->listRowsByPrefixes($owner, [$prefix]) === []) {
            throw new RuntimeException('Drive folder unavailable.');
        }
        $limit = FileListService::WEB_OS_PAGE_SIZE;
        $children = $folders->listChildrenPage($owner, $prefix, $limit + 1, ($page - 1) * $limit);
        $files = $this->app->fileListService()->load($owner, $prefix, ['pagina'=>$page, 'limite'=>$limit]);
        $items = [];
        if ($files['page'] === $page) foreach ($files['rows'] as $row) {
            if (FileViewHelper::isLocked($row) || (int)$row['Tamano'] > MailMimeComposer::ATTACHMENT_LIMIT) continue;
            $items[] = ['key'=>FileViewHelper::buildS3Key($row['Ruta'], $row['Encriptado']),
                'name'=>$row['Nombre'], 'bytes'=>(int)$row['Tamano']];
        }
        $parent = $prefix === $root ? null : rtrim(dirname(rtrim($prefix, '/')), '/').'/';
        return [
            'folder'=>$prefix, 'parent'=>$parent, 'page'=>$page,
            'folders'=>array_map(static fn(array $row): array => ['prefix'=>$row['Prefix'],'name'=>$row['Nombre']], array_slice($children,0,$limit)),
            'files'=>$items, 'more'=>count($children) > $limit || $files['pages'] > $page,
        ];
    }

    public function spool(int $owner, array $keys, int $remainingBytes): array
    {
        $access = new FileAccessService($this->app->fileRecordLocator(), $this->app->s3(), $this->app->bucket());
        $attachments = [];
        try {
            foreach ($keys as $key) {
                $root = $this->app->userStoragePath()->rootForUser($owner);
                if (!str_starts_with($key, $root)) throw new RuntimeException('Drive attachment outside owner storage.');
                $file = $access->downloadStream($owner, $key, '', $remainingBytes);
                $source = $file['body'];
                $temporary = tmpfile();
                if ($temporary === false) {
                    $source->close();
                    throw new RuntimeException('Attachment spool unavailable.');
                }
                try {
                    $size = 0;
                    while (!$source->eof()) {
                        $chunk = $source->read(min(65536, $file['length'] - $size + 1));
                        if ($chunk === '' && !$source->eof()) throw new RuntimeException('Attachment download stalled.');
                        $size += strlen($chunk);
                        if ($size > $file['length'] || fwrite($temporary, $chunk) !== strlen($chunk)) {
                            throw new RuntimeException('Drive object changed during read.');
                        }
                    }
                    if ($size !== $file['length']) throw new RuntimeException('Incomplete Drive attachment.');
                    rewind($temporary);
                    $attachments[] = ['filename'=>mb_strcut($file['name'],0,180,'UTF-8'), 'stream'=>$temporary, 'bytes'=>$size];
                    $remainingBytes -= $size;
                } catch (Throwable $error) {
                    fclose($temporary);
                    throw $error;
                } finally {
                    $source->close();
                }
            }
            return $attachments;
        } catch (Throwable $error) {
            foreach ($attachments as $attachment) fclose($attachment['stream']);
            throw $error;
        }
    }
}

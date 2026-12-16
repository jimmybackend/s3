<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;
use ArcadeCloud\Drive\Core\DriveApplication;
final class ZipManagerCatalog
{
    public function __construct(private DriveApplication $app) {}
    public function browse(int $userId, array $query): array
    {
        $clean = [];
        foreach (['route', 'search'] as $key) {
            $value = $query[$key] ?? '';
            if (!is_string($value) || strlen($value) > ($key === 'route' ? 2048 : 200)) throw new \InvalidArgumentException('Entrada inválida.');
            $clean[$key] = $value;
        }
        foreach (['page','folder_page'] as $key) {
            $value = filter_var($query[$key] ?? 1, FILTER_VALIDATE_INT);
            $clean[$key] = max(1, min(10000, $value === false ? 1 : $value));
        }
        $mode = $query['mode'] ?? 'compress';
        if (!in_array($mode, ['compress','extract','browse','destination'], true)) throw new \InvalidArgumentException('Modo inválido.');
        $clean['type'] = in_array($mode, ['extract','browse'], true) ? 'zip' : '';
        $data = (new NativeDriveService($this->app))->browse($userId, $clean);
        $data['files'] = $mode === 'destination' ? [] : array_map(static fn(array $f): array =>
            array_intersect_key($f, array_flip(['id','name','key','route','bytes','locked','protected'])), $data['files']);
        return $data;
    }
}

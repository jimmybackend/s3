<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

final class TemporaryZip
{
    private bool $cleaned = false;

    public function __construct(
        public readonly string $path,
        public readonly string $downloadName,
        private array $temporaryFiles = [],
        private ?\ArcadeCloud\Drive\System\LocalDiskAdmission $lease = null,
        private ?\ArcadeCloud\Drive\System\ZipWorkDirectory $workspace = null
    ) {
    }

    public function cleanup(): void
    {
        if ($this->cleaned) return;
        $this->cleaned = true;
        if ($this->workspace !== null) {
            $this->workspace->cleanup();
            // Retain the workspace object: repeated cleanup must not fall back
            // to unlinking paths after releasing its lease.
        } else {
            foreach ($this->temporaryFiles as $path) @unlink($path);
            @unlink($this->path);
        }
        $this->temporaryFiles = [];
        $this->lease?->release();
        $this->lease = null;
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}

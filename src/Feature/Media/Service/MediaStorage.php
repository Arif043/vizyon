<?php

declare(strict_types=1);

namespace App\Feature\Media\Service;

use RuntimeException;

/** Stores originals and generated files outside the public document root. */
final class MediaStorage
{
    /** Receives an operator-controlled private directory. */
    public function __construct(private string $directory)
    {
    }

    /** Returns a validated internal path and ensures private storage exists. */
    public function path(string $id, string $extension): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id) || !in_array($extension, ['source', 'webp', 'png', 'mp4'], true)) {
            throw new RuntimeException('Invalid internal media path.');
        }
        $this->ensureDirectory();
        return $this->directory . '/' . $id . '.' . $extension;
    }

    /** Holds one worker lock per shared media directory for its entire lifetime. */
    public function workerLock()
    {
        $this->ensureDirectory();
        $lock = fopen($this->directory . '/worker.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('A media worker is already running or storage is unavailable.');
        }
        return $lock;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Media storage is unavailable.');
        }
    }
}

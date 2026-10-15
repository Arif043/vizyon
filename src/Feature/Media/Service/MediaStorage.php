<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use RuntimeException;
use Vizyon\Feature\Media\Model\FaviconSet;

/** Stores temporary processing inputs and optimized files outside the document root. */
final class MediaStorage
{
    /** Receives an operator-controlled private directory. */
    public function __construct(private string $directory)
    {
    }

    /** Returns a validated internal path and ensures private storage exists. */
    public function path(string $id, string $extension): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id) || !in_array($extension, self::extensions(), true)) {
            throw new RuntimeException('Invalid internal media path.');
        }
        $this->ensureDirectory();
        return $this->directory . '/' . $id . '.' . $extension;
    }

    /** Deletes a temporary input; failure prevents publication and can be retried. */
    public function removeSource(string $id): void
    {
        $this->unlink($this->path($id, 'source'));
    }

    /** Removes every file owned by one validated ID, including interrupted encoder outputs. */
    public function remove(string $id): void
    {
        foreach (self::extensions() as $extension) $this->unlink($this->path($id, $extension));
        $this->removeParts($id);
    }

    /** Lists the explicit ownership allowlist used for delivery and complete deletion. */
    public static function extensions(): array { return array_unique(['source', 'webp', 'png', 'mp4', ...FaviconSet::extensions()]); }

    /** Clears encoder staging after a crashed worker, never an unrelated file. */
    public function removeParts(string $id): void
    {
        $this->path($id, 'mp4');
        foreach (new \DirectoryIterator($this->directory) as $file) {
            if (preg_match('/\A' . $id . '\.mp4\.[a-f0-9]{16}\.part\.mp4\z/', $file->getFilename())) {
                $this->unlink($file->getPathname());
            }
        }
    }

    private function unlink(string $path): void
    {
        if ((file_exists($path) || is_link($path)) && !unlink($path)) {
            throw new RuntimeException('Unable to delete media file.');
        }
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

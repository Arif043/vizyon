<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** A private scratch directory for file-based services of one test. */
final class TemporaryDirectory
{
    /** Creates a new directory readable only by the current user. */
    public static function create(string $prefix = 'vizyon-test-'): string
    {
        $directory = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create a temporary directory.');
        return realpath($directory);
    }

    /** Deletes the directory with its contents; links are removed, never followed. */
    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) return;
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}

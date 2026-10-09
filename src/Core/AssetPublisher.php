<?php

declare(strict_types=1);

namespace Vizyon\Core;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Publishes only core assets into the website's reserved assets/vizyon directory. */
final class AssetPublisher
{
    /** Copies release assets without touching website assets, templates or media. */
    public function publish(string $projectDirectory): int
    {
        $projectDirectory = $this->projectDirectory($projectDirectory);
        $target = $projectDirectory . '/public/assets/vizyon';
        $source = ApplicationFactory::directory() . '/public/assets';
        if (str_starts_with($target, $source . '/')) throw new RuntimeException('Publish assets from a separate website project, not the core directory.');
        $this->directory($projectDirectory, $target);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        $count = 0;
        foreach ($files as $file) {
            if ($file->isLink()) throw new RuntimeException('Core assets must not contain symlinks.');
            if (!$file->isFile()) continue;
            $destination = $target . substr($file->getPathname(), strlen($source));
            $this->directory($projectDirectory, dirname($destination));
            $this->copy($file->getPathname(), $destination);
            $count++;
        }
        return $count;
    }

    private function projectDirectory(string $directory): string
    {
        $directory = realpath($directory);
        if ($directory === false || !is_file($directory . '/composer.json')) {
            throw new RuntimeException('Expected an existing Composer website project.');
        }
        return $directory;
    }

    private function directory(string $root, string $directory): void
    {
        $current = $root;
        foreach (explode('/', substr($directory, strlen($root) + 1)) as $part) {
            $current .= '/' . $part;
            if (is_link($current)) throw new RuntimeException('Asset destinations must not contain symlinks.');
            if (!is_dir($current) && !mkdir($current, 0755) && !is_dir($current)) {
                throw new RuntimeException('Could not create asset directory.');
            }
        }
    }

    private function copy(string $source, string $destination): void
    {
        if (is_link($destination)) throw new RuntimeException('Asset files must not be symlinks.');
        $temporary = tempnam(dirname($destination), '.vizyon-');
        if ($temporary === false) throw new RuntimeException('Could not prepare an asset file.');
        try {
            if (!copy($source, $temporary) || !chmod($temporary, 0644) || !rename($temporary, $destination)) {
                throw new RuntimeException('Could not publish an asset file.');
            }
        } finally {
            if (is_file($temporary)) unlink($temporary);
        }
    }
}

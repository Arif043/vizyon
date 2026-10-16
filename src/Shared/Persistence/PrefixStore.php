<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Closure;
use RuntimeException;

/** Persists the installation namespace outside the database, with serialized setup writes. */
final readonly class PrefixStore
{
    /** Receives private project-local storage, never a public or vendor directory. */
    public function __construct(private string $directory) {}

    /** Reads a bounded validated manifest; malformed configuration fails closed. */
    public function read(): ?array
    {
        $file = $this->directory . '/prefix.json';
        if (is_link($file)) throw new RuntimeException('Database prefix configuration must not be a symlink.');
        if (!file_exists($file)) return null;
        $text = @file_get_contents($file, false, null, 0, 2049);
        if ($text === false || strlen($text) > 2048) throw new RuntimeException('Database prefix configuration is unreadable.');
        $data = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['prefix'] ?? null)
            || !in_array($data['state'] ?? null, ['pending', 'ready'], true)) throw new RuntimeException('Invalid database prefix configuration.');
        new TablePrefix($data['prefix']);
        return $data;
    }

    /** Allows CLI and HTTP bootstrap to select identical names without a database query. */
    public static function configured(string $project): string
    {
        $saved = (new self($project . '/var/database'))->read();
        $environment = getenv('DATABASE_TABLE_PREFIX');
        $default = getenv('DATABASE_TABLE_PREFIX_DEFAULT') ?: '';
        $prefix = ($saved['state'] ?? null) === 'ready' ? $saved['prefix'] : ($environment === false ? $default : $environment);
        if (($saved['state'] ?? null) === 'ready' && $environment !== false && $prefix !== $environment) {
            throw new RuntimeException('DATABASE_TABLE_PREFIX conflicts with the saved installation prefix.');
        }
        return (new TablePrefix($prefix))->value;
    }

    /** Serializes first-registration requests across PHP processes on this installation. */
    public function locked(Closure $operation): mixed
    {
        $this->ensureDirectory();
        $file = $this->directory . '/setup.lock';
        if (is_link($file)) throw new RuntimeException('Invalid database setup lock.');
        $lock = @fopen($file, 'c');
        if ($lock === false) throw new RuntimeException('Could not open database setup lock.');
        try {
            if (!flock($lock, LOCK_EX) || !chmod($file, 0600)) throw new RuntimeException('Could not lock database setup.');
            return $operation();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    /** A pending record owns staged tables; ready atomically activates their namespace. */
    public function write(TablePrefix $prefix, string $state): void
    {
        if (!in_array($state, ['pending', 'ready'], true)) throw new RuntimeException('Invalid prefix publication state.');
        $this->ensureDirectory();
        $destination = $this->directory . '/prefix.json';
        if (is_link($destination)) throw new RuntimeException('Invalid database prefix destination.');
        $temporary = @tempnam($this->directory, '.prefix-');
        if ($temporary === false) throw new RuntimeException('Could not stage database prefix.');
        try {
            if (realpath(dirname($temporary)) !== realpath($this->directory)) throw new RuntimeException('Database prefix must be staged in its destination directory.');
            $json = json_encode(['prefix' => $prefix->value, 'state' => $state], JSON_THROW_ON_ERROR) . "\n";
            $this->flush($temporary, $json);
            if (!rename($temporary, $destination)) throw new RuntimeException('Could not publish database prefix.');
        } finally { if (is_file($temporary)) unlink($temporary); }
    }

    private function flush(string $file, string $json): void
    {
        $stream = @fopen($file, 'wb');
        if ($stream === false) throw new RuntimeException('Could not open staged database prefix.');
        try {
            if (!chmod($file, 0600) || fwrite($stream, $json) !== strlen($json) || !fflush($stream) || !fsync($stream)) {
                throw new RuntimeException('Could not finish database prefix publication.');
            }
        } finally { fclose($stream); }
    }

    private function ensureDirectory(): void
    {
        if (is_link($this->directory) || (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory))) {
            throw new RuntimeException('Private database configuration directory is not writable.');
        }
    }
}

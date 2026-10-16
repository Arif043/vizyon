<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Closure;
use Vizyon\Shared\Http\ApiException;

/** Owns one private, immutable installation secret without exposing it through HTTP. */
final readonly class PasswordPepper
{
    /** The initialization guard must reject creation if the database already contains peppered hashes. */
    public function __construct(private string $directory, private Closure $mayInitialize, private ?string $publicDirectory = null) {}

    /** Reads only; verification must never replace a missing or invalid secret. */
    public function read(): string
    {
        $this->checkDirectory();
        $file = $this->directory . '/password-pepper';
        clearstatcache(true, $file);
        if (is_link($file) || !is_file($file) || (fileperms($file) & 0077) !== 0) $this->unavailable();
        $secret = @file_get_contents($file, false, null, 0, 33);
        if ($secret === false || strlen($secret) !== 32) $this->unavailable();
        return $secret;
    }

    /** Creates a cryptographically random secret only before the first peppered hash exists. */
    public function forHashing(): string
    {
        $file = $this->directory . '/password-pepper';
        clearstatcache(true, $file);
        if (file_exists($file) || is_link($file)) return $this->read();
        $this->ensureDirectory();
        $lockFile = $this->directory . '/password-pepper.lock';
        if (is_link($lockFile) || (file_exists($lockFile) && !is_file($lockFile))) $this->unavailable();
        $lock = @fopen($lockFile, 'c');
        if ($lock === false) $this->unavailable();
        try {
            if (!flock($lock, LOCK_EX) || !chmod($lockFile, 0600)) $this->unavailable();
            clearstatcache(true, $file);
            if (file_exists($file) || is_link($file)) return $this->read();
            if (!(($this->mayInitialize)())) $this->unavailable();
            $this->publish(random_bytes(32));
            return $this->read();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    /** Produces a stable API error without paths or key material. */
    public function unavailable(): never
    {
        throw new ApiException(503, 'password_pepper_unavailable', 'Die Passwort-Sicherheitskonfiguration ist nicht verfügbar. Bitte den Betreiber kontaktieren.');
    }

    private function checkDirectory(): void
    {
        if (is_link($this->directory) || !is_dir($this->directory) || (fileperms($this->directory) & 0077) !== 0) $this->unavailable();
        $directory = realpath($this->directory);
        $public = $this->publicDirectory === null ? false : realpath($this->publicDirectory);
        if ($directory === false || ($public !== false && ($directory === $public || str_starts_with($directory, $public . DIRECTORY_SEPARATOR)))) $this->unavailable();
    }

    private function ensureDirectory(): void
    {
        if (is_link($this->directory) || (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory))) $this->unavailable();
        $this->checkDirectory();
    }

    private function publish(#[\SensitiveParameter] string $secret): void
    {
        $temporary = @tempnam($this->directory, '.pepper-');
        if ($temporary === false) $this->unavailable();
        try {
            if (realpath(dirname($temporary)) !== realpath($this->directory)) $this->unavailable();
            $this->write($temporary, $secret);
            // Linking publishes a complete file atomically and refuses to replace any existing path.
            if (!@link($temporary, $this->directory . '/password-pepper')) $this->unavailable();
        } finally { @unlink($temporary); }
    }

    private function write(string $file, #[\SensitiveParameter] string $secret): void
    {
        $stream = @fopen($file, 'wb');
        if ($stream === false) $this->unavailable();
        try {
            if (!chmod($file, 0600) || fwrite($stream, $secret) !== 32 || !fflush($stream) || !fsync($stream)) $this->unavailable();
        } finally { fclose($stream); }
    }
}

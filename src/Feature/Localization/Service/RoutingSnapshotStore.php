<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Service;

use Vizyon\Feature\Localization\Model\RoutingSnapshot;
use Vizyon\Shared\Http\ApiException;
use Closure;
use RuntimeException;
use Throwable;

/** Stores complete routing generations using a writer lock and same-directory rename. */
class RoutingSnapshotStore
{
    private const MAX_BYTES = 8388608;

    /** Receives the website project's private runtime directory, not a vendor/public path. */
    public function __construct(private string $directory) {}

    /** Exposes the fixed publication path for deployment checks and diagnostics. */
    public function file(): string { return $this->directory . '/routing.json'; }

    /** Reads only the local publication; never falls back to the database. */
    public function read(): RoutingSnapshot
    {
        try {
            if (is_link($this->file()) || !is_file($this->file())) throw new RuntimeException('Missing routing snapshot.');
            $json = @file_get_contents($this->file(), false, null, 0, self::MAX_BYTES + 1);
            if ($json === false || strlen($json) > self::MAX_BYTES) throw new RuntimeException('Unreadable routing snapshot.');
            return RoutingSnapshot::fromData(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            throw new ApiException(503, 'routing_unavailable', 'Das Website-Routing ist nicht verfügbar. Bitte die Routingdatei durch den Betreiber neu veröffentlichen lassen.');
        }
    }

    /** Serializes all CMS saves and rebuilds so older writes cannot publish out of order. */
    public function locked(Closure $operation): mixed
    {
        $this->ensureDirectory();
        $file = $this->directory . '/routing.lock';
        if (is_link($file)) throw new RuntimeException('Routing lock must not be a symlink.');
        $lock = @fopen($file, 'c');
        if ($lock === false) throw new RuntimeException('Could not open routing lock.');
        try {
            if (!flock($lock, LOCK_EX) || !chmod($file, 0660)) throw new RuntimeException('Could not acquire routing lock.');
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Stages a validated generation; unchanged routing does not rewrite the active file. */
    public function prepare(RoutingSnapshot $snapshot): ?string
    {
        $this->ensureDirectory();
        $this->checkDestination();
        $json = json_encode($snapshot->data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (strlen($json) > self::MAX_BYTES) throw new RuntimeException('Routing snapshot exceeds the size limit.');
        if (is_file($this->file()) && @file_get_contents($this->file(), false, null, 0, self::MAX_BYTES + 1) === $json) return null;
        $temporary = @tempnam($this->directory, '.routing-');
        if ($temporary === false || realpath(dirname($temporary)) !== realpath($this->directory)) {
            if ($temporary !== false) @unlink($temporary);
            throw new RuntimeException('Could not stage routing snapshot.');
        }
        try { $this->write($temporary, $json); }
        catch (Throwable $error) { $this->discard($temporary); throw $error; }
        return $temporary;
    }

    /** Activates one fully written generation after the settings transaction commits. */
    public function activate(?string $temporary): void
    {
        if ($temporary === null) return;
        $this->checkDestination();
        if (!@rename($temporary, $this->file())) throw new RuntimeException('Could not activate routing snapshot.');
    }

    /** Removes only the explicitly staged temporary file after failure. */
    public function discard(?string $temporary): void
    {
        if ($temporary !== null && is_file($temporary)) @unlink($temporary);
    }

    private function write(string $temporary, string $json): void
    {
        $file = @fopen($temporary, 'wb');
        if ($file === false) throw new RuntimeException('Could not write routing snapshot.');
        try {
            if (!chmod($temporary, 0640) || fwrite($file, $json) !== strlen($json) || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Could not finish routing snapshot.');
            }
        } finally { fclose($file); }
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create private routing directory.');
        }
    }

    private function checkDestination(): void
    {
        if (is_link($this->file()) || (file_exists($this->file()) && !is_file($this->file()))) {
            throw new RuntimeException('Invalid routing snapshot destination.');
        }
    }
}

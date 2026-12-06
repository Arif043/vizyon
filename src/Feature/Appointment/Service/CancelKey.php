<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use RuntimeException;

/** The private key for cancel tokens: created once in the secrets directory, never sent over HTTP or stored in the database. */
final class CancelKey
{
    private const FILE = 'appointment-cancel-key';
    private ?string $key = null;

    /** Receives the private secrets directory (outside the web root, backed up with the installation). */
    public function __construct(private string $directory) {}

    /** Returns the key, creating it under a file lock on first use. */
    public function read(): string
    {
        if ($this->key !== null) return $this->key;
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new RuntimeException('Cannot create the secrets directory.');
        $path = $this->directory . '/' . self::FILE;
        $file = @fopen($path, 'c+b');
        if ($file === false) throw new RuntimeException('Cannot open the appointment key.');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('Cannot lock the appointment key.');
            $key = stream_get_contents($file);
            if ($key === '') { $key = bin2hex(random_bytes(32)); if (fwrite($file, $key) !== 64 || !fflush($file)) throw new RuntimeException('Cannot write the appointment key.'); }
            if (!is_string($key) || preg_match('/\A[a-f0-9]{64}\z/', $key) !== 1) throw new RuntimeException('Invalid appointment key.');
            chmod($path, 0600);
            return $this->key = $key;
        } finally { fclose($file); }
    }
}

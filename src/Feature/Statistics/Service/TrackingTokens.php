<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Service;

use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Shared\Http\ApiException;

/** Signs rendered public paths without starting a session or reading the database. */
final class TrackingTokens
{
    private ?string $secret = null;
    /** Uses private project-local storage, never public assets or committed credentials. */
    public function __construct(private string $directory) {}
    /** A token permits bounded measurements for this canonical page for 24 hours. */
    public function issue(string $path): string
    {
        $this->validatePath($path);
        $payload = rtrim(strtr(base64_encode(json_encode(['path' => $path, 'expires' => time() + 86400], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        return $payload . '.' . hash_hmac('sha256', $payload, $this->secret());
    }
    /** Validates the signature before interpreting or persisting any path. */
    public function path(string $token): string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', $parts[0], $this->secret()), $parts[1])) throw $this->invalid();
        $data = json_decode(base64_decode(strtr($parts[0], '-_', '+/'), true) ?: '', true);
        if (!is_array($data) || !is_int($data['expires'] ?? null) || $data['expires'] < time() || !is_string($data['path'] ?? null)) throw $this->invalid();
        $this->validatePath($data['path']); return $data['path'];
    }
    /** Stored visit keys cannot be reused across independently installed websites. */
    public function visitKey(string $id): string { return hash_hmac('sha256', $id, $this->secret()); }
    private function validatePath(string $path): void
    {
        if (strlen($path) > 512 || !str_starts_with($path, '/') || str_starts_with($path, '//') || WebsitePath::reserved($path)
            || preg_match('/[?#\\\\\p{C}]/u', $path) !== 0) throw $this->invalid();
    }
    private function secret(): string
    {
        if ($this->secret !== null) return $this->secret;
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new \RuntimeException('Cannot create statistics storage.');
        $file = fopen($this->directory . '/key', 'c+b');
        if ($file === false) throw new \RuntimeException('Cannot open statistics key.');
        try {
            if (!flock($file, LOCK_EX)) throw new \RuntimeException('Cannot lock statistics key.');
            $key = stream_get_contents($file);
            if ($key === '') { $key = bin2hex(random_bytes(32)); if (fwrite($file, $key) !== 64 || !fflush($file)) throw new \RuntimeException('Cannot write statistics key.'); }
            if (!preg_match('/\A[a-f0-9]{64}\z/', $key)) throw new \RuntimeException('Invalid statistics key.');
            chmod($this->directory . '/key', 0600); return $this->secret = $key;
        } finally { fclose($file); }
    }
    private function invalid(): ApiException { return new ApiException(403, 'invalid_tracking_token', 'Die Statistikfreigabe ist abgelaufen oder ungültig. Bitte die Seite neu laden.'); }
}

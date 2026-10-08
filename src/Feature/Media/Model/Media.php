<?php

declare(strict_types=1);

namespace App\Feature\Media\Model;

use Doctrine\ORM\Mapping as ORM;

/** Private upload and its publishable, optimized derivative. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_media')]
#[ORM\Index(columns: ['status'], name: 'cms_media_status')]
final class Media
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 16)]
    private string $kind;
    #[ORM\Column(length: 16)]
    private string $status = 'queued';
    #[ORM\Column(type: 'boolean')]
    private bool $favicon;
    #[ORM\Column(type: 'integer')]
    private int $attempts = 0;

    /** Generates server-controlled paths independently of client filenames. */
    public function __construct(string $kind, bool $favicon = false)
    {
        $this->id = bin2hex(random_bytes(16));
        $this->kind = $kind;
        $this->favicon = $favicon;
    }

    /** Returns the opaque identifier. */
    public function id(): string { return $this->id; }
    /** Returns the media kind. */
    public function kind(): string { return $this->kind; }
    /** Reports publishability. */
    public function ready(): bool { return $this->status === 'ready'; }
    /** Reports whether a compatibility icon is present. */
    public function isFavicon(): bool { return $this->favicon; }
    /** Records an attempt before starting an encoder. */
    public function start(): void { $this->status = 'processing'; $this->attempts++; }
    /** Publishes only completely written derivatives. */
    public function complete(): void { $this->status = 'ready'; }
    /** Keeps failed originals private and permits bounded operator retries. */
    public function fail(): void { $this->status = 'failed'; }
    /** Requeues interrupted or explicitly retried processing. */
    public function retry(): void { $this->status = $this->attempts < 3 ? 'queued' : 'failed'; }

    /** Exposes URLs only after successful processing; never exposes private paths. */
    public function toArray(string $basePath = ''): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'status' => $this->status,
            'url' => $this->ready() ? "$basePath/media/{$this->id}/file" : null,
            'faviconUrl' => $this->ready() && $this->favicon ? "$basePath/media/{$this->id}/icon" : null];
    }
}

<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Model;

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
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $faviconSet = false;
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
    /** Distinguishes complete icon sets from older single-PNG favicons. */
    public function hasFaviconSet(): bool { return $this->faviconSet; }
    /** Records a successfully generated family before the ready state is committed. */
    public function markFaviconSet(): void { $this->faviconSet = true; }
    /** Exposes the internal lifecycle to processing services. */
    public function status(): string { return $this->status; }
    /** Records an attempt before starting an encoder. */
    public function start(): void { $this->status = 'processing'; $this->attempts++; }
    /** Records a durable checkpoint before removing the temporary input. */
    public function optimized(): void { $this->status = 'optimized'; }
    /** Publishes only completely written derivatives. */
    public function complete(): void { $this->status = 'ready'; }
    /** Marks a terminal failure; its files must be removed. */
    public function fail(): void { $this->status = 'failed'; }
    /** Records a durable deletion job without making the old file public. */
    public function delete(): void { $this->status = 'deleting'; }
    /** Requeues interrupted or explicitly retried processing. */
    public function retry(): void { $this->status = $this->attempts < 3 ? 'queued' : 'failed'; }

    /** Exposes URLs only after successful processing; never exposes private paths. */
    public function toArray(string $basePath = ''): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'status' => $this->status === 'optimized' ? 'processing' : $this->status,
            'url' => $this->ready() ? "$basePath/media/{$this->id}/file" : null,
            'faviconUrl' => $this->ready() && $this->favicon ? "$basePath/media/{$this->id}/icon" : null,
            'faviconSet' => $this->ready() && $this->faviconSet];
    }
}

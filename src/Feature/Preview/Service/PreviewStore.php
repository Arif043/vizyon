<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Closure;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Preview\Model\PreviewDocument;
use Vizyon\Shared\Http\ApiException;

/**
 * Keeps unsaved previews in the editor's own session: invisible to other users and devices,
 * bounded in number, size and lifetime, and gone with logout. Nothing reaches the database.
 */
final class PreviewStore
{
    private const KEY = 'vizyon_previews';
    private const LIMIT = 10;
    private const LIFETIME = 3600;
    private const BYTES = 4194304;

    /** @param Closure(): int $clock */
    public function __construct(private SessionStore $session, private ?Closure $clock = null) {}

    /** Stores one preview for the given user and returns its unguessable token. */
    public function put(int $userId, PreviewDocument $document): string
    {
        $entry = ['user' => $userId, 'created' => $this->now(), 'document' => $document->toArray()];
        if (strlen(serialize($entry)) > self::BYTES) throw new ApiException(422, 'preview_too_large', 'Die Vorschau ist zu groß. Bitte weniger Inhalte auf einmal ansehen.');
        $entries = array_slice($this->fresh(), -(self::LIMIT - 1), null, true);
        $token = bin2hex(random_bytes(16));
        $this->session->set(self::KEY, [...$entries, $token => $entry]);
        return $token;
    }

    /** Returns a still valid preview of this user, or null. */
    public function get(int $userId, string $token): ?PreviewDocument
    {
        $entry = $this->fresh()[$token] ?? null;
        return ($entry['user'] ?? null) === $userId ? PreviewDocument::fromArray($entry['document'] ?? null) : null;
    }

    private function fresh(): array
    {
        $entries = $this->session->get(self::KEY);
        if (!is_array($entries)) return [];
        $oldest = $this->now() - self::LIFETIME;
        return array_filter($entries, static fn ($entry) => is_array($entry) && is_int($entry['created'] ?? null) && $entry['created'] >= $oldest);
    }

    private function now(): int { return $this->clock === null ? time() : ($this->clock)(); }
}

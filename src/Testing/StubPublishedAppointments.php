<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Api\PublishedAppointments;
use Vizyon\Shared\Http\ApiException;

/** Fixed appointment types for website templates, with the language fallback of the real list. */
final class StubPublishedAppointments implements PublishedAppointments
{
    private array $services = [];

    /** A disabled module answers services() with 404, like the CMS. */
    public function __construct(public bool $enabled = true, private string $defaultLocale = 'de-DE') {}

    /** @param array<string, array{name: string, description?: string}> $translations By locale. */
    public function addService(string $name, int $duration = 30, string $description = '', array $translations = []): self
    {
        $translations[$this->defaultLocale] ??= ['name' => $name, 'description' => $description];
        $this->services[] = ['id' => count($this->services) + 1, 'duration' => $duration, 'texts' => $translations];
        return $this;
    }

    /** See `$enabled`. */
    public function enabled(): bool
    {
        return $this->enabled;
    }

    /** Returns the types in the order they were added. */
    public function services(string $locale): array
    {
        if (!$this->enabled) throw new ApiException(404, 'appointments_disabled', 'Terminbuchung ist nicht verfügbar.');
        return array_map(function (array $service) use ($locale): array {
            $text = $service['texts'][$locale] ?? $service['texts'][$this->defaultLocale];
            return ['id' => $service['id'], 'name' => $text['name'], 'description' => $text['description'] ?? '',
                'duration' => $service['duration']];
        }, $this->services);
    }
}

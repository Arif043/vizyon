<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Model;

use Vizyon\Feature\General\Model\WebsiteLanguages;
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use InvalidArgumentException;

/** Immutable routing publication without website content or administrative data. */
final readonly class RoutingSnapshot
{
    private function __construct(public array $presentation, public array $pages, public array $routing,
        private WebsiteRouter $router) {}

    /** Validates a complete routing generation before any persistent setting is changed. */
    public static function fromSettings(array $presentation, array $pages): self
    {
        $presentation = WebsiteLanguages::normalize($presentation);
        $presentation = ['language' => $presentation['language'] ?? null, 'languages' => $presentation['languages']];
        WebsiteLanguages::validate($presentation['languages'], $presentation['language']);
        $pages = WebsitePagePaths::fromDefinitions($pages);
        $router = new WebsiteRouter($presentation, $pages);
        return new self($presentation, $pages, WebsiteLanguages::policy($presentation), $router);
    }

    /** Rejects corrupt versions, extra content fields and inconsistent prefix policies. */
    public static function fromData(mixed $data): self
    {
        if (!is_array($data) || ($data['version'] ?? null) !== 1
            || array_diff(array_keys($data), ['version', 'presentation', 'routing', 'pages'])
            || !is_array($data['presentation'] ?? null) || !is_array($data['pages'] ?? null)) {
            throw new InvalidArgumentException('Invalid routing snapshot.');
        }
        $snapshot = self::fromSettings($data['presentation'], $data['pages']);
        if ($snapshot->data() !== $data) throw new InvalidArgumentException('Inconsistent routing snapshot.');
        return $snapshot;
    }

    /** Serializes the routing-only contract for PHP and optional frontend JavaScript. */
    public function data(): array
    {
        return ['version' => 1, 'presentation' => $this->presentation, 'routing' => $this->routing, 'pages' => $this->pages];
    }

    /** Reuses the already validated path index instead of building it a second time. */
    public function router(): WebsiteRouter { return $this->router; }
}

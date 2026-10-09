<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Model;

use Vizyon\Feature\General\Model\WebsiteLanguages;
use InvalidArgumentException;

/** Projects website definitions onto routing-only data, never content or templates. */
final class WebsitePagePaths
{
    /** Keeps the authoritative path/paths definitions in stable key order. */
    public static function fromDefinitions(array $pages): array
    {
        $paths = [];
        foreach ($pages as $key => $page) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key) || !is_array($page)) {
                throw new InvalidArgumentException('Invalid website page definition.');
            }
            $paths[$key] = self::definition($page);
        }
        ksort($paths);
        return $paths;
    }

    private static function definition(array $page): array
    {
        $paths = isset($page['paths']) ? ['paths' => $page['paths']] : ['path' => $page['path'] ?? null];
        if (isset($paths['paths'])) {
            if (!is_array($paths['paths']) || $paths['paths'] === []) throw new InvalidArgumentException('Expected locale paths.');
            WebsiteLanguages::validate(array_keys($paths['paths']), array_key_first($paths['paths']));
            ksort($paths['paths']);
        }
        foreach ($paths['paths'] ?? [$paths['path']] as $path) {
            if (!is_string($path)) throw new InvalidArgumentException('Expected string website paths.');
        }
        return $paths;
    }
}

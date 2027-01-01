<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Model;

/** Protects infrastructure paths from configured website pages. */
final class WebsitePath
{
    /** Includes legacy authentication aliases until their redirects are retired. */
    public static function reserved(string $path): bool
    {
        return strcasecmp($path, '/llms.txt') === 0
            || (bool) preg_match('~\A/(?:admin|api|assets|funnels|media|health|login|register)(?:/|\z)~i', $path);
    }
}

<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** A button target that names another funnel instead of an address: "funnel:<id of that funnel>". */
final class FunnelTarget
{
    private const PATTERN = '/\Afunnel:([a-f0-9]{32})\z/';

    /** The id of the funnel the target names, or '' for an ordinary address. */
    public static function funnelId(mixed $url): string
    {
        return is_string($url) && preg_match(self::PATTERN, $url, $match) === 1 ? $match[1] : '';
    }

    /** The campaign source visitors from a funnel arrive with at the next one. */
    public static function source(string $fromId): string
    {
        return "funnel-{$fromId}";
    }

    /** The id of the funnel a campaign source names, or ''. */
    public static function from(mixed $source): string
    {
        return is_string($source) && preg_match('/\Afunnel-([a-f0-9]{32})\z/', $source, $match) === 1 ? $match[1] : '';
    }
}

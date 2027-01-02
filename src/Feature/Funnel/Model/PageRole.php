<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** The stations of a funnel that are website pages, and which kind of funnel needs or allows them. */
final class PageRole
{
    public const NAMES = ['optin' => 'Landingpage', 'thanks' => 'Dankeseite', 'sales' => 'Verkaufsseite',
        'upsell' => 'Zusatzangebot', 'downsell' => 'Alternativangebot', 'apply' => 'Bewerbungsseite'];

    /** Pages a variant may show differently: the first page and the application. */
    private const VARIANTS = ['optin', 'sales', 'apply'];

    public static function hasVariants(string $role): bool
    {
        return in_array($role, self::VARIANTS, true);
    }

    /** The templates list stations under `for`; upsell and downsell share the station "offer". */
    public static function station(string $role): string
    {
        return $role === 'upsell' || $role === 'downsell' ? 'offer' : $role;
    }

    /** Stations every funnel of this kind has. @return list<string> */
    public static function required(Funnel $funnel): array
    {
        if (!$funnel->requiresEmail()) return [];
        if ($funnel->isSale()) return ['sales', 'thanks'];
        return $funnel->isApplication() ? ['optin', 'apply', 'thanks'] : ['optin', 'thanks'];
    }

    /** Stations that can be added and removed again. @return list<string> */
    public static function optional(Funnel $funnel): array
    {
        return $funnel->requiresEmail() && $funnel->isSale() ? ['upsell', 'downsell'] : [];
    }

    /** The station a visitor enters the funnel on. */
    public static function entry(Funnel $funnel): string
    {
        return $funnel->isSale() ? 'sales' : 'optin';
    }
}

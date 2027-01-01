<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\Funnel;

/** The first texts of a new page, so a new funnel can be published right away. */
final class StartTexts
{
    /** @return array<string, string> field key => text */
    public static function of(Funnel $funnel, string $role): array
    {
        $title = $funnel->title();
        return match ($role) {
            'optin' => ['heading' => $title, 'intro' => (string) ($funnel->publicView()['description'] ?? '')],
            'bridge' => ['heading' => $title, 'button' => 'Weiter'],
            'thanks' => $funnel->isSale() ? ['heading' => 'Danke für deine Bestellung', 'text' => 'Vielen Dank für deinen Kauf.'] : [],
            'sales' => ['heading' => 'Dein nächster Schritt'],
            'upsell' => ['heading' => 'Noch ein Angebot für dich'],
            'downsell' => ['heading' => 'Vielleicht passt das besser'],
            'apply' => ['heading' => "Bewerbung: {$title}"],
            default => [],
        };
    }
}

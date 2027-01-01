<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\PageTemplates;

/** The template chosen for a station. */
final class PageTemplatesChoice
{
    public static function of(array $templates, string $role, mixed $key, array &$errors): ?array
    {
        $allowed = PageTemplates::forRole($templates, $role);
        if (is_string($key) && isset($allowed[$key])) return $allowed[$key];
        $errors['template'] = 'Diese Vorlage gibt es für diese Seite nicht. Bitte neu wählen.';
        return null;
    }
}

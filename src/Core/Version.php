<?php

declare(strict_types=1);

namespace Vizyon\Core;

/** Reads release metadata from the installed package, independently of the consuming website. */
final class Version
{
    /** Missing metadata never prevents access to the dashboard. */
    public static function current(): ?string
    {
        $value = @file_get_contents(ApplicationFactory::directory() . '/VERSION');
        return $value === false || trim($value) === '' ? null : trim($value);
    }
}

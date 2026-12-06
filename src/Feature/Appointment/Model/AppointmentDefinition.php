<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use InvalidArgumentException;

/** Reads the `appointments` block of cms.json; the module stays off unless it is enabled explicitly. */
final class AppointmentDefinition
{
    /** Accepts a missing block or exactly `{ "enabled": true|false }`. */
    public static function fromConfig(mixed $block): array
    {
        if ($block === null) return ['enabled' => false];
        if (!is_array($block) || array_keys($block) !== ['enabled'] || !is_bool($block['enabled'])) {
            throw new InvalidArgumentException('appointments must be { "enabled": true|false }.');
        }
        return ['enabled' => $block['enabled']];
    }
}

<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Validates an appointment type form; names are required in the default website language. */
final class TypeInput
{
    private const RANGES = ['duration' => [5, 480], 'bufferBefore' => [0, 120], 'bufferAfter' => [0, 120],
        'slotInterval' => [5, 240], 'leadMinutes' => [0, 43200], 'windowDays' => [1, 730], 'position' => [0, 999]];

    /** Returns values for AppointmentType::apply(). */
    public static function read(mixed $input, array $locales, string $defaultLocale): array
    {
        $fields = FieldReader::from($input, ['version', 'texts', 'location', 'active', ...array_keys(self::RANGES)]);
        $values = ['texts' => self::texts($fields, $locales, $defaultLocale)];
        foreach (self::RANGES as $key => [$minimum, $maximum]) $values[$key] = $fields->int($key, $minimum, $maximum);
        if ($values['slotInterval'] % 5 !== 0) $fields->fail('slotInterval', 'Bitte ein Vielfaches von 5 Minuten wählen.');
        $values['location'] = $fields->text('location', 0, 120);
        $values['active'] = $fields->bool('active');
        $fields->done();
        return $values;
    }

    private static function texts(FieldReader $fields, array $locales, string $defaultLocale): array
    {
        $texts = $fields->raw('texts');
        if (!is_array($texts) || array_diff(array_keys($texts), $locales)) {
            $fields->fail('texts', 'Bitte nur aktive Website-Sprachen verwenden.');
            return [];
        }
        $result = [];
        foreach ($texts as $locale => $text) {
            $entry = FieldReader::from($text, ['name', 'description']);
            $name = $entry->text('name', $locale === $defaultLocale ? 1 : 0, 120);
            $description = $entry->text('description', 0, 1000, true);
            self::merge($fields, $entry, "texts.{$locale}");
            if ($name !== '' || $description !== '') $result[$locale] = ['name' => $name, 'description' => $description];
        }
        if (!isset($result[$defaultLocale])) $fields->fail("texts.{$defaultLocale}.name", 'Bitte einen Namen in der Standardsprache eingeben.');
        return $result;
    }

    private static function merge(FieldReader $target, FieldReader $entry, string $prefix): void
    {
        foreach ($entry->errors() as $key => $message) $target->fail("{$prefix}.{$key}", $message);
    }
}

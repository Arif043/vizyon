<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Model;

/**
 * Invisible markers for the visual editor. Content accessors attach one to every value they hand
 * to a template; the annotator later removes them and names the HTML element that shows the value.
 * Markers use Unicode plane-15 private-use characters, which survive HTML escaping and never
 * collide with icon fonts (they use the basic plane). Only the visual editor's render creates them.
 */
final class FieldMarks
{
    private const OPEN = 0xF0000;
    private const CLOSE = 0xF0001;
    private const END = 0xF0002;
    private const DIGIT = 0xF0010;
    private const ANY = '/[\x{F0000}-\x{F001F}]/u';
    private const DATE = '/\A\d{4}-\d{2}-\d{2}\z/D';
    private const MARKER = '/([\x{F0000}\x{F0002}])([\x{F0010}-\x{F0019}]{1,6})\x{F0001}/u';

    /** @var list<string> field names: `section:editor.path` */
    private array $fields = [];
    /** @var array<string, array{trail: list<string>, value: int|float|string, kind: string}> */
    private array $probes = [];

    /**
     * Marks a value read from a page section. The trail is the section key followed by element keys
     * and instance IDs; shorter or missing trails (general content, raw arrays) stay unmarked.
     * Text is enclosed by a start and an end marker, so a template that splits it into several
     * elements (one span per word) still names the element around all of them. URLs carry a single
     * marker at the end, so prefix checks in templates keep working.
     */
    public function mark(string $value, ?array $trail, bool $after = false): string
    {
        $field = self::name($trail);
        if ($field === null) return $value;
        $id = array_search($field, $this->fields, true);
        if ($id === false) { $id = count($this->fields); $this->fields[] = $field; }
        $digits = self::digits($id) . mb_chr(self::CLOSE);
        return $after ? $value . mb_chr(self::OPEN) . $digits : mb_chr(self::OPEN) . $digits . $value . mb_chr(self::END) . $digits;
    }

    /**
     * Records a number or calendar date: such values cannot carry a marker without changing their type,
     * so FieldProbe finds their element by rendering the page once more with a changed value.
     */
    public function probe(?array $trail, int|float|string $value, string $kind): void
    {
        $field = self::name($trail);
        if ($field !== null && $trail !== null) $this->probes[$field] ??= ['trail' => $trail, 'value' => $value, 'kind' => $kind];
    }

    /** @return array<string, array{trail: list<string>, value: int|float|string, kind: string}> field name => read */
    public function probes(): array { return $this->probes; }

    /** Raw values (`value()`): strings and link parts are marked, numbers and dates probed, other shapes untouched. */
    public function raw(mixed $value, ?array $trail): mixed
    {
        if (is_int($value) || (is_float($value) && is_finite($value)) || (is_string($value) && preg_match(self::DATE, $value))) {
            $this->probe($trail, $value, is_string($value) ? 'date' : 'number');
        } elseif (is_string($value) && trim($value) !== '') return $this->mark($value, $trail);
        elseif (is_array($value) && is_string($value['url'] ?? null) && !isset($value['elements'])) {
            $value['url'] = $this->mark($value['url'], $trail, true);
            if (is_string($value['label'] ?? null) && trim($value['label']) !== '') $value['label'] = $this->mark($value['label'], $trail);
        }
        return $value;
    }

    /** Marks the addresses of a resolved image or video, desktop and mobile. */
    public function medium(?array $item, ?array $trail): ?array
    {
        if ($item === null) return null;
        $item['src'] = $this->mark($item['src'], $trail, true);
        if (isset($item['mobile']['src'])) $item['mobile']['src'] = $this->mark($item['mobile']['src'], $trail, true);
        return $item;
    }

    /** Whether a text still contains any marker character, complete or truncated. */
    public static function contains(string $text): bool { return preg_match(self::ANY, $text) === 1; }

    /** @return array{string, list<string>} the text without marker characters and the fields it named */
    public function extract(string $text): array
    {
        $fields = [];
        foreach ($this->events($text) as [, $field]) if (!in_array($field, $fields, true)) $fields[] = $field;
        return [(string) preg_replace(self::ANY, '', $text), $fields];
    }

    /** @return list<array{bool, string}> the markers of a text in order: whether it ends a value, and its field */
    public function events(string $text): array
    {
        preg_match_all(self::MARKER, $text, $matches, PREG_SET_ORDER);
        $events = [];
        foreach ($matches as [, $kind, $digits]) {
            $field = $this->fields[self::number($digits)] ?? null;
            if ($field !== null) $events[] = [mb_ord($kind) === self::END, $field];
        }
        return $events;
    }

    private static function name(?array $trail): ?string
    {
        return $trail === null || count($trail) < 2 ? null : $trail[0] . ':elements.' . implode('.', array_slice($trail, 1));
    }

    private static function digits(int $id): string
    {
        return implode('', array_map(static fn (string $digit): string => mb_chr(self::DIGIT + (int) $digit), str_split((string) $id)));
    }

    private static function number(string $digits): int
    {
        return (int) implode('', array_map(static fn (string $char): string => (string) (mb_ord($char) - self::DIGIT), mb_str_split($digits)));
    }
}

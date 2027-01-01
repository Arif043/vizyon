<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Content\Model\{SectionDefaults, SectionInput};
use Vizyon\Feature\Content\Service\SectionMedia;
use Vizyon\Shared\Http\ApiException;

/**
 * Checks the field values of one page save and of the deviations of its hooks like blog elements, and stages their
 * uploads. Problems are noted under "values.<field>" and "variants.<hook>.<field>".
 */
final class PageValuesInput
{
    private ?SectionMedia $uploads = null;
    private array $definitions = [];
    private array $values = [];

    public function __construct(private SectionMedia $media) {}

    /** An isolated instance for one save; media already used by the funnel may be referenced again. */
    public function batch(array $files, array $used): self
    {
        $batch = clone $this; $batch->uploads = $this->media->batch($files, $used);
        return $batch;
    }

    /** Reads the page itself; values of fields the template no longer has are dropped. */
    public function page(array $elements, mixed $sent, array $stored, string $namespace, array &$errors): void
    {
        $old = array_intersect_key($stored, $elements);
        $input = [...SectionDefaults::values($elements, $namespace), ...$old, ...(is_array($sent) ? array_intersect_key($sent, $elements) : [])];
        $this->read('page', $elements, $input, $old, 'values', $errors);
    }

    /** Reads the deviations of one hook: only the fields it sends. */
    public function variant(string $hook, array $elements, mixed $sent, array $stored, array &$errors): void
    {
        $elements = is_array($sent) ? array_intersect_key($elements, $sent) : [];
        if ($elements === []) return;
        $this->read("h{$hook}", $elements, array_intersect_key($sent, $elements), array_intersect_key($stored, $elements), "variants.{$hook}", $errors);
    }

    /** Optimizes the uploads and returns the values of the page and of the hooks. @return array{values: array, variants: array} */
    public function prepare(): array
    {
        $wrapped = array_map(static fn (array $values): array => ['elements' => $values], $this->values);
        $prepared = $this->uploads->prepare($wrapped, $this->definitions);
        $result = ['values' => [], 'variants' => []];
        foreach ($prepared as $key => $container) {
            if ($key === 'page') $result['values'] = $container['elements'];
            else $result['variants'][substr($key, 1)] = $container['elements'];
        }
        return $result;
    }

    /** The staged media of this save. */
    public function items(): array { return array_values($this->uploads->items()); }

    /** Removes the staged files of a refused or failed save. */
    public function discard(): void { $this->uploads->discard(); }

    private function read(string $name, array $elements, array $input, array $old, string $field, array &$errors): void
    {
        $accept = fn (array $definition, mixed $value, string $path): ?array => $this->uploads->accept($definition, $value, self::path($field, $path));
        try { $values = (new SectionInput($accept))->values($elements, $input, $old); }
        catch (ApiException $error) {
            if ($error->status !== 422) throw $error;
            foreach ($error->fields as $path => $message) $errors[self::path($field, $path)] = $message;
            return;
        }
        $this->definitions[$name] = ['type' => 'container', 'repeatable' => false, 'elements' => $elements];
        $this->values[$name] = $values;
    }

    private static function path(string $field, string $path): string
    {
        return str_starts_with($path, $field . '.') ? $path : $field . '.' . preg_replace('/\Aelements\./', '', $path);
    }
}

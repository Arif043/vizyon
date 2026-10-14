<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates recursive values and permitted instance operations against the previous draft. */
final class SectionInput
{
    private array $errors = [];
    private array $ids = [];
    private int $count = 0;

    /** Media resolution is supplied by the application service, never by the controller. */
    public function __construct(private \Closure $media) {}

    /** Rejects arbitrary fields and preserves config-removed data until explicitly migrated. */
    public function values(array $definitions, mixed $input, array $old): array
    {
        $result = $this->map($definitions, $input, $old, 'elements');
        if ($this->errors) throw new ApiException(422, 'invalid_section', 'Bitte die markierten Felder korrigieren.', $this->errors);
        return $result;
    }
    private function map(array $definitions, mixed $input, array $old, string $path): array
    {
        if (!is_array($input) || array_diff(array_keys($input), array_keys($definitions))) ElementValue::fail($path, 'Unbekannte oder ungültige Elemente übermittelt.');
        if (array_diff(array_keys($old), array_keys($definitions))) throw new ApiException(409, 'content_config_changed', 'Gespeicherte Elemente fehlen in der Config. Bitte zuerst eine Inhaltsmigration durchführen.');
        $result = [];
        foreach ($definitions as $key => $definition) {
            if (++$this->count > 500) ElementValue::fail($path, 'Maximal 500 Felder erlaubt.');
            try { $result[$key] = $this->value($definition, $input[$key] ?? null, $old[$key] ?? null, $path . '.' . $key); }
            catch (ApiException $error) { if ($error->status !== 422) throw $error; $this->errors += $error->fields; }
        }
        return $result;
    }
    private function value(array $definition, mixed $value, mixed $old, string $path): mixed
    {
        return match ($definition['type']) {
            'container' => $this->container($definition, $value, $old, $path),
            'image', 'video' => ($this->media)($definition, $value, $path),
            'image_series' => $this->series($definition, $value, $path),
            default => ElementValue::scalar($definition, $value, $path),
        };
    }
    private function container(array $definition, mixed $value, mixed $old, string $path): array
    {
        $repeatable = $definition['repeatable'] ?? false;
        $items = $repeatable ? $value : [$value]; $previous = $repeatable ? ($old ?? []) : ($old ? [$old] : []);
        if (!is_array($items) || !array_is_list($items) || count($items) > ($definition['maxInstances'] ?? 100)) ElementValue::fail($path, 'Die Anzahl der Instanzen ist ungültig.');
        $oldById = array_column($previous, null, 'id'); $result = [];
        foreach ($items as $item) {
            if (++$this->count > 500) ElementValue::fail($path, 'Maximal 500 Felder und Instanzen erlaubt.');
            if (!is_array($item) || array_diff(array_keys($item), ['id', 'elements'])) ElementValue::fail($path, 'Ungültige Containerinstanz.');
            $id = $this->id($item['id'] ?? null, $path);
            if ($repeatable && $old !== null && !isset($oldById[$id]) && !($definition['allowAdd'] ?? false)) ElementValue::fail($path, 'Weitere Instanzen sind nicht freigegeben.');
            if (!$repeatable && $previous && !isset($oldById[$id])) ElementValue::fail($path, 'Die feste Containerinstanz darf nicht ersetzt werden.');
            $result[] = ['id' => $id, 'elements' => $this->map($definition['elements'], $item['elements'] ?? null, $oldById[$id]['elements'] ?? [], $path . '.' . $id . '.elements')];
        }
        if ($repeatable && $old === null && !($definition['allowAdd'] ?? false) && count($result) > count($definition['initialInstances'] ?? [])) ElementValue::fail($path, 'Weitere Instanzen sind nicht freigegeben.');
        if ($repeatable && $old === null && !($definition['allowDelete'] ?? false) && count($result) < count($definition['initialInstances'] ?? [])) ElementValue::fail($path, 'Vorgegebene Instanzen dürfen nicht entfernt werden.');
        if ($repeatable) $this->operations($definition, array_keys($oldById), array_column($result, 'id'), $path);
        return $repeatable ? $result : $result[0];
    }
    private function operations(array $definition, array $old, array $new, string $path): void
    {
        if (!($definition['allowDelete'] ?? false) && array_diff($old, $new)) ElementValue::fail($path, 'Instanzen dürfen nicht entfernt werden.');
        if ($definition['sortable'] ?? false) return;
        $remaining = array_values(array_intersect($old, $new));
        if (array_slice($new, 0, count($remaining)) !== $remaining) ElementValue::fail($path, 'Die Reihenfolge darf nicht geändert werden; neue Instanzen müssen am Ende stehen.');
    }
    private function series(array $definition, mixed $value, string $path): array
    {
        if ($value === null) $value = [];
        if (!is_array($value) || !array_is_list($value) || count($value) > ($definition['validation']['maxItems'] ?? 100)) ElementValue::fail($path, 'Die Bilderserie ist zu groß oder ungültig.');
        $result = [];
        foreach ($value as $item) {
            if (++$this->count > 500) ElementValue::fail($path, 'Maximal 500 Felder und Einträge erlaubt.');
            if (!is_array($item)) ElementValue::fail($path, 'Ungültiger Bildeintrag.');
            $id = $this->id($item['id'] ?? null, $path); unset($item['id']);
            $result[] = ['id' => $id, ...($this->media)(['type' => 'image', 'decorative' => $definition['decorative'] ?? false], $item, $path . '.' . $id)];
        }
        return $result;
    }
    private function id(mixed $id, string $path): string
    {
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_-]{1,80}\z/', $id) || isset($this->ids[$id])) ElementValue::fail($path, 'Instanz-IDs müssen gültig und eindeutig sein.');
        $this->ids[$id] = true;
        return $id;
    }
}

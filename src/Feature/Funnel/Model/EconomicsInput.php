<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use DateTimeImmutable;

/** Validates what a funnel costs and what a customer is worth; money arrives in the currency unit and is kept in cents. */
final class EconomicsInput
{
    public const BASES = ['booking', 'click'];
    private const MOST = 10_000_000;
    private const COSTS = 200;

    /** Returns {basis, value, rate, costs}; problems are named "value", "rate", "costs" or "costs.<nr>.<field>". */
    public static function read(mixed $input, array $sourceIds, array $hookIds, array &$errors): array
    {
        $input = is_array($input) ? $input : [];
        $basis = in_array($input['basis'] ?? null, self::BASES, true) ? $input['basis'] : 'booking';
        $value = self::number($input['value'] ?? null, self::MOST);
        if ($value === false) $errors['value'] = 'Bitte einen Betrag ab 0 eingeben oder leer lassen.';
        $rate = self::number($input['rate'] ?? null, 100);
        if ($rate === false) $errors['rate'] = 'Bitte eine Zahl von 0 bis 100 eingeben oder leer lassen.';
        $costs = $input['costs'] ?? [];
        if (!is_array($costs) || count($costs) > self::COSTS) { $errors['costs'] = 'Höchstens ' . self::COSTS . ' Einträge.'; $costs = []; }
        $read = [];
        foreach (array_values($costs) as $index => $entry) $read[] = self::cost(is_array($entry) ? $entry : [], "costs.$index", $sourceIds, $hookIds, $errors);
        return ['basis' => $basis, 'value' => is_float($value) ? (int) round($value * 100) : null, 'rate' => is_float($rate) ? $rate : null, 'costs' => $read];
    }

    private static function cost(array $entry, string $key, array $sourceIds, array $hookIds, array &$errors): array
    {
        $source = $entry['source'] ?? ''; $hook = $entry['hook'] ?? ''; $note = $entry['note'] ?? ''; $id = $entry['id'] ?? '';
        if ($source !== '' && $source !== 'other' && !in_array($source, $sourceIds, true)) $errors["$key.source"] = 'Bitte eine Quelle dieses Funnels wählen.';
        if ($hook !== '' && !in_array($hook, $hookIds, true)) $errors["$key.hook"] = 'Bitte einen Aufhänger dieses Funnels wählen.';
        $amount = self::number($entry['amount'] ?? null, self::MOST);
        if (!is_float($amount) || $amount <= 0) $errors["$key.amount"] = 'Bitte einen Betrag über 0 eingeben.';
        $from = self::day($entry['from'] ?? null); $to = self::day($entry['to'] ?? null);
        if ($from === null) $errors["$key.from"] = 'Bitte ein Datum wählen.';
        if ($to === null || ($from !== null && $to < $from)) $errors["$key.to"] = 'Bitte ein Datum ab dem Beginn wählen.';
        if (!is_string($note) || mb_strlen(trim($note)) > 120) $errors["$key.note"] = 'Höchstens 120 Zeichen.';
        return ['id' => is_string($id) && preg_match('/\A[a-f0-9]{16}\z/', $id) ? $id : bin2hex(random_bytes(8)), 'source' => is_string($source) ? $source : '',
            'hook' => is_string($hook) ? $hook : '', 'amount' => is_float($amount) ? (int) round($amount * 100) : 0, 'from' => $from ?? '', 'to' => $to ?? '',
            'note' => is_string($note) ? trim($note) : ''];
    }

    /** A number from 0 to `$most`, null when empty, false when unusable; "1.234,50" and "12,5" are read as German. */
    private static function number(mixed $value, int $most): float|false|null
    {
        if ($value === null || (is_string($value) && trim($value) === '')) return null;
        if (is_string($value)) $value = str_contains($value, ',') ? str_replace(['.', ','], ['', '.'], trim($value)) : trim($value);
        return is_numeric($value) && $value >= 0 && $value <= $most ? (float) $value : false;
    }

    private static function day(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $day !== false && $day->format('Y-m-d') === $value && $value >= '2000-01-01' && $value <= '2100-12-31' ? $value : null;
    }
}

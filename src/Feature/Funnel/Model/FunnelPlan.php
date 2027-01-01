<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/**
 * The place of a funnel among the others: its step on the value ladder with an optional price, and what happens
 * after the last follow-up e-mail. What a client does not send stays as stored.
 */
final class FunnelPlan
{
    /** Steps of the value ladder, from the bottom. */
    public const STAGES = ['lead', 'entry', 'core', 'premium'];
    /** After the series: nothing, the series of another funnel, or a tag for ongoing e-mails in the newsletter service. */
    public const NOTHING = '';
    public const FUNNEL = 'funnel';
    public const BROADCAST = 'broadcast';
    public const EMPTY = ['stage' => 'lead', 'price' => null, 'kind' => self::NOTHING, 'funnel' => '', 'tag' => ''];

    /** Returns the stored plan with the sent parts {ladder: {stage, price}, after: {kind, funnel, tag}} applied. */
    public static function read(mixed $input, array $stored, array &$errors): array
    {
        $input = is_array($input) ? $input : [];
        $plan = [...self::EMPTY, ...$stored];
        if (is_array($input['ladder'] ?? null)) $plan = [...$plan, ...self::ladder($input['ladder'], $errors)];
        if (is_array($input['after'] ?? null)) $plan = [...$plan, ...self::after($input['after'], $errors)];
        return $plan;
    }

    /** Stage and price; the price is euros as a number or typed text, empty for none. */
    private static function ladder(array $ladder, array &$errors): array
    {
        $stage = $ladder['stage'] ?? '';
        if (!in_array($stage, self::STAGES, true)) $errors['ladder.stage'] = 'Bitte eine Stufe wählen.';
        $price = $ladder['price'] ?? null;
        if (is_string($price)) $price = str_replace(',', '.', trim($price));
        if ($price !== null && $price !== '' && (!is_numeric($price) || $price < 0 || $price > 1000000)) {
            $errors['ladder.price'] = 'Bitte einen Preis zwischen 0 und 1.000.000 Euro eingeben.';
            $price = null;
        }
        return ['stage' => $stage, 'price' => $price === null || $price === '' ? null : round((float) $price, 2)];
    }

    private static function after(array $after, array &$errors): array
    {
        $kind = $after['kind'] ?? '';
        if (!in_array($kind, [self::NOTHING, self::FUNNEL, self::BROADCAST], true)) { $errors['after.kind'] = 'Bitte wählen, was danach passiert.'; $kind = self::NOTHING; }
        $funnel = $kind === self::FUNNEL && is_string($after['funnel'] ?? null) ? $after['funnel'] : '';
        $tag = $kind === self::BROADCAST && is_string($after['tag'] ?? null) ? trim($after['tag']) : '';
        if ($kind === self::FUNNEL && $funnel === '') $errors['after.funnel'] = 'Bitte einen Funnel wählen.';
        if ($kind === self::BROADCAST && (preg_match('/\A[^\x00-\x1F\x7F,]{1,50}\z/u', $tag) !== 1)) $errors['after.tag'] = 'Bitte einen Namen mit höchstens 50 Zeichen ohne Komma eingeben.';
        return ['kind' => $kind, 'funnel' => $funnel, 'tag' => $tag];
    }
}

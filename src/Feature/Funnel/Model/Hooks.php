<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/**
 * The hooks of a funnel: the entry messages a funnel is tested with. An ordered list of
 * {id, name, channelText, temperature, bridge}; the first one is the standard hook. What a hook shows differently on a
 * page is stored with the page (FunnelPage::variants). channelText is the message used outside (ad, post, e-mail),
 * temperature how well its readers know the sender and bridge whether its link leads over the bridge page first.
 */
final class Hooks
{
    /** Most hooks of one funnel, and the longest internal name. */
    public const MAX = 10;
    private const NAME = 80;

    /** How well the readers of a hook know the sender; "" when not chosen. */
    public const TEMPERATURES = ['', 'hot', 'warm', 'cold'];

    /** The settings for the way from outside, with their empty values. */
    public const OUTSIDE = ['channelText' => '', 'temperature' => '', 'bridge' => false];

    /** A new hook with its own stable id. */
    public static function create(string $name): array
    {
        return ['id' => bin2hex(random_bytes(4)), 'name' => $name, ...self::OUTSIDE];
    }

    /** True for a value that has the shape of a hook id. */
    public static function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{8}\z/', $value) === 1;
    }

    /** The hook with this id; unknown ids mean the standard hook. */
    public static function find(array $hooks, string $id): array
    {
        foreach ($hooks as $hook) if ($hook['id'] === $id) return $hook;
        return $hooks[0];
    }

    /** Returns the clean list or notes errors under "<field>" and "<field>.<index>.<key>"; a hook without id is new. */
    public static function read(mixed $input, string $field, array &$errors): array
    {
        if (!is_array($input) || !array_is_list($input) || $input === [] || count($input) > self::MAX) {
            $errors[$field] = 'Ein Funnel hat 1 bis ' . self::MAX . ' Aufhänger.';
            return [];
        }
        $hooks = [];
        foreach ($input as $index => $item) $hooks[] = self::one(is_array($item) ? $item : [], $index, "{$field}.{$index}", $errors);
        if (count(array_unique(array_column($hooks, 'id'))) !== count($hooks)) $errors[$field] = 'Ein Aufhänger ist doppelt. Bitte neu laden.';
        return $hooks;
    }

    private static function one(array $item, int $index, string $field, array &$errors): array
    {
        $name = PlainText::read($item['name'] ?? '', false, self::NAME, "{$field}.name", $errors);
        $hook = ['id' => self::isId($item['id'] ?? null) ? $item['id'] : bin2hex(random_bytes(4)),
            'name' => $name !== '' ? $name : ($index === 0 ? 'Standard' : 'Aufhänger ' . ($index + 1))];
        // What a client does not send is left out, so the stored value stays (see FunnelHooks).
        return [...$hook, ...self::outside($item, $field, $errors)];
    }

    private static function outside(array $item, string $field, array &$errors): array
    {
        $values = [];
        if (array_key_exists('channelText', $item)) $values['channelText'] = PlainText::read($item['channelText'], true, 2000, "{$field}.channelText", $errors);
        if (array_key_exists('temperature', $item)) {
            $values['temperature'] = in_array($item['temperature'], self::TEMPERATURES, true) ? $item['temperature'] : '';
            if ($values['temperature'] !== $item['temperature']) $errors["{$field}.temperature"] = 'Bitte heiß, warm oder kalt wählen.';
        }
        if (array_key_exists('bridge', $item)) $values['bridge'] = $item['bridge'] === true;
        return $values;
    }
}

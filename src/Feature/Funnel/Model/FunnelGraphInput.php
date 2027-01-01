<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/**
 * Reads the diagram the dashboard sends: steps with id, title, position and settings, and connections. The id
 * decides the type: "other", "magnet", "optin", "welcome", "confirm", "thanks" and "goal" are fixed, "reach" too; "s" with eight hex digits is a source,
 * "m" with a number an e-mail, "l" with hex digits a tracked link and "r" with a digit an e-mail of the automation. Settings are checked later, per step.
 */
final class FunnelGraphInput
{
    private const FIXED = ['other' => 'source', 'magnet' => 'magnet', 'optin' => 'optin', 'welcome' => 'welcome', 'confirm' => 'confirm', 'thanks' => 'thanks', 'goal' => 'goal', 'reach' => 'reach'];
    private const NUMBERED = ['source' => '/\As[a-f0-9]{8}\z/', 'mail' => '/\Am\d{1,3}\z/', 'link' => '/\Al[a-f0-9]{8,16}\z/', 'reachmail' => '/\Ar\d\z/'];
    private const STEPS = 64;
    private const PLANE = 20000;
    public const TITLE = 80;

    /** Returns steps by id and connections as [from, to]; notes a problem of the shape under "graph". */
    public static function read(mixed $input, array &$errors): array
    {
        $nodes = self::nodes(is_array($input) ? ($input['nodes'] ?? null) : null);
        $edges = $nodes === null ? null : self::edges($input['edges'] ?? null, $nodes);
        if ($nodes === null || $edges === null) { $errors['graph'] = 'Das Diagramm konnte nicht gelesen werden. Bitte neu laden.'; return ['nodes' => [], 'edges' => []]; }
        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /** The type an id stands for, or null for an unknown id. */
    public static function type(mixed $id): ?string
    {
        if (!is_string($id)) return null;
        if (isset(self::FIXED[$id])) return self::FIXED[$id];
        foreach (self::NUMBERED as $type => $pattern) if (preg_match($pattern, $id)) return $type;
        return null;
    }

    /** One line of plain text without control characters, cut to a length. */
    public static function line(mixed $value, int $maximum): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) return '';
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value)), 0, $maximum);
    }

    /** @return array<string, array>|null */
    private static function nodes(mixed $input): ?array
    {
        if (!is_array($input) || !array_is_list($input) || count($input) > self::STEPS) return null;
        $nodes = [];
        foreach ($input as $node) {
            $type = is_array($node) ? self::type($node['id'] ?? null) : null;
            if ($type === null || isset($nodes[$node['id']]) || ($node['type'] ?? $type) !== $type) return null;
            $nodes[$node['id']] = ['id' => $node['id'], 'type' => $type, 'title' => self::line($node['title'] ?? '', self::TITLE),
                'x' => self::point($node['x'] ?? 0), 'y' => self::point($node['y'] ?? 0), 'settings' => is_array($node['settings'] ?? null) ? $node['settings'] : []];
        }
        return $nodes;
    }

    /** @return list<array{string, string}>|null */
    private static function edges(mixed $input, array $nodes): ?array
    {
        if (!is_array($input) || !array_is_list($input) || count($input) > self::STEPS * 2) return null;
        $edges = [];
        foreach ($input as $edge) {
            $from = is_array($edge) ? ($edge['from'] ?? null) : null; $to = is_array($edge) ? ($edge['to'] ?? null) : null;
            if (!is_string($from) || !is_string($to) || !isset($nodes[$from], $nodes[$to])) return null;
            $edges["$from>$to"] = [$from, $to];
        }
        return array_values($edges);
    }

    private static function point(mixed $value): int
    {
        return is_int($value) || is_float($value) ? max(0, min(self::PLANE, (int) round($value))) : 0;
    }
}

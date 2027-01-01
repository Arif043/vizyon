<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Download\Model\SeriesInput;

/**
 * Which steps a lead funnel has and which may follow each other; the same rules as the diagram in the dashboard
 * (funnel-rules.js). A graph is a map of steps by id and a list of connections [from, to].
 */
final class FunnelRules
{
    public const TYPES = ['source', 'magnet', 'optin', 'welcome', 'confirm', 'thanks', 'mail', 'goal'];
    /** Most sources beside "other", and most e-mails. */
    public const SOURCES = 12;
    public const MAILS = SeriesInput::MAILS;
    private const ALLOWED = ['source' => ['optin'], 'magnet' => ['optin'], 'optin' => ['confirm', 'welcome'], 'welcome' => [], 'confirm' => ['thanks'], 'thanks' => ['goal', 'mail'], 'mail' => ['mail'], 'goal' => []];
    private const ONCE = ['magnet' => 'den Lead-Magnet', 'optin' => 'die Eintragungsseite', 'confirm' => 'die Bestätigungs-E-Mail', 'thanks' => 'die Dankeseite'];
    private const LIMITS = ['goal' => [1, 'Ein Funnel hat höchstens ein Ziel.'], 'mail' => [self::MAILS, 'Höchstens ' . self::MAILS . ' E-Mails.'], 'source' => [self::SOURCES + 1, 'Höchstens ' . self::SOURCES . ' Quellen.']];

    /**
     * Returns the first broken rule as a sentence for the operator, or null for a sound graph. A funnel with a file
     * has the lead magnet, a newsletter sign-up has none; the step right after signing up is optional.
     */
    public static function broken(array $nodes, array $edges, bool $file = true): ?string
    {
        return self::steps($nodes, $file) ?? self::connections($nodes, $edges) ?? self::sources($nodes, $edges) ?? (self::circular($nodes, $edges) ? 'Die E-Mails dürfen keinen Kreis bilden.' : null);
    }

    /** The e-mails that are sent, in order: the chain that starts at the thank-you page. @return list<string> */
    public static function chain(array $nodes, array $edges): array
    {
        $next = []; $chain = [];
        foreach ($edges as [$from, $to]) if ($nodes[$to]['type'] === 'mail') $next[$from] = $to;
        for ($id = $next['thanks'] ?? null; $id !== null && !in_array($id, $chain, true); $id = $next[$id] ?? null) $chain[] = $id;
        return $chain;
    }

    /** True when the thank-you page leads to the goal. */
    public static function offers(array $nodes, array $edges): bool
    {
        foreach ($edges as [$from, $to]) if ($from === 'thanks' && $nodes[$to]['type'] === 'goal') return true;
        return false;
    }

    private static function steps(array $nodes, bool $file): ?string
    {
        $counts = array_count_values(array_column($nodes, 'type'));
        if (!$file && isset($counts['magnet'])) return 'Eine Newsletter-Anmeldung hat keinen Lead-Magnet.';
        foreach (array_diff_key(self::ONCE, $file ? [] : ['magnet' => true]) as $type => $name) if (($counts[$type] ?? 0) !== 1 || !isset($nodes[$type])) return "Ein Funnel braucht genau einmal {$name}.";
        if (($nodes['other']['type'] ?? '') !== 'source') return 'Die Quelle „Direkt und andere Wege“ gehört zu jedem Funnel.';
        foreach (self::LIMITS as $type => [$most, $message]) if (($counts[$type] ?? 0) > $most) return $message;
        return isset($nodes['goal']) && $nodes['goal']['type'] !== 'goal' ? 'Das Ziel hat eine falsche Kennung.' : null;
    }

    private static function connections(array $nodes, array $edges): ?string
    {
        $out = []; $in = [];
        foreach ($edges as [$from, $to]) {
            [$a, $b] = [$nodes[$from], $nodes[$to]];
            if (!in_array($b['type'], self::ALLOWED[$a['type']], true)) return "„{$a['title']}“ kann nicht zu „{$b['title']}“ führen.";
            if (isset($out[$from][$b['type']])) return "„{$a['title']}“ hat schon einen nächsten Schritt dieser Art.";
            if (in_array($b['type'], ['mail', 'goal'], true) && isset($in[$to])) return "„{$b['title']}“ ist schon mit einem Schritt davor verbunden.";
            $out[$from][$b['type']] = true; $in[$to] = true;
        }
        return null;
    }

    private static function sources(array $nodes, array $edges): ?string
    {
        $linked = [];
        foreach ($edges as [$from, $to]) if ($to === 'optin') $linked[$from] = true;
        foreach ($nodes as $id => $node) if ($node['type'] === 'source' && !isset($linked[$id])) return "Die Quelle „{$node['title']}“ muss zur Eintragungsseite führen.";
        return null;
    }

    private static function circular(array $nodes, array $edges): bool
    {
        $next = [];
        foreach ($edges as [$from, $to]) if ($nodes[$from]['type'] === 'mail') $next[$from] = $to;
        foreach (array_keys($next) as $start) {
            $seen = [];
            for ($id = $start; isset($next[$id]); $id = $next[$id]) { if (isset($seen[$id])) return true; $seen[$id] = true; }
        }
        return false;
    }
}

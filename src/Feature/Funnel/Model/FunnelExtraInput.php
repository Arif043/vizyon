<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Email\Model\LinkTarget;

/**
 * The steps of a diagram that do not change the funnel: tracked links in e-mails, the automation of the
 * newsletter service and its e-mails, which come from the service and are not read. Their connections are drawn by Vizyon, so they are not read back.
 */
final class FunnelExtraInput
{
    /** Most tracked links of one funnel, and most e-mails of an automation shown. */
    public const LINKS = 20;
    public const MAILS = 10;
    private const TYPES = ['link', 'reach', 'reachmail'];
    private const EXTERNAL = '/\A[A-Za-z0-9-]{1,64}\z/';

    /** @return array{array, array} The graph without these steps, and the steps by id. */
    public static function split(array $graph): array
    {
        $extra = array_filter($graph['nodes'], static fn (array $node) => in_array($node['type'], self::TYPES, true));
        $edges = array_values(array_filter($graph['edges'], static fn (array $edge) => !isset($extra[$edge[0]]) && !isset($extra[$edge[1]])));
        return [['nodes' => array_diff_key($graph['nodes'], $extra), 'edges' => $edges], $extra];
    }

    /**
     * Returns links, the automation (null without its step) and the positions under the ids after saving. A link
     * the funnel does not know yet gets its id here.
     * @return array{links: list<array{id: string, title: string, target: string}>, reach: ?array{automation: string}, layout: array}
     */
    public static function read(array $nodes, array $stored, array &$errors): array
    {
        $links = []; $reach = null; $layout = []; $known = array_column($stored, 'id');
        foreach ($nodes as $id => $node) {
            $key = $id;
            if ($node['type'] === 'link') {
                $link = self::link($node, $known, $errors);
                $links[] = $link; $key = "l{$link['id']}";
            }
            if ($node['type'] === 'reach') $reach = self::reach($node['settings'], $errors);
            $layout[$key] = ['x' => $node['x'], 'y' => $node['y']];
        }
        if (count($links) > self::LINKS) $errors['graph'] = 'Höchstens ' . self::LINKS . ' Links je Funnel.';
        return ['links' => $links, 'reach' => $reach, 'layout' => $layout];
    }

    private static function link(array $node, array $known, array &$errors): array
    {
        $id = substr($node['id'], 1);
        $target = LinkTarget::read($node['settings']['target'] ?? '');
        if ($target === '') $errors["{$node['id']}.target"] = 'Bitte einen Pfad der Website wie /termin oder eine Adresse mit https:// eingeben.';
        if (!in_array($id, $known, true)) $id = bin2hex(random_bytes(6));
        return ['id' => $id, 'title' => $node['title'] !== '' ? $node['title'] : mb_substr($target, 0, FunnelGraphInput::TITLE), 'target' => $target];
    }

    /** External ids are opaque; whether the service still knows them is shown in the diagram, not checked here. */
    private static function reach(array $settings, array &$errors): array
    {
        $automation = $settings['automation'] ?? '';
        $valid = is_string($automation) && preg_match(self::EXTERNAL, $automation) === 1;
        if ($automation !== '' && !$valid) $errors['reach.automation'] = 'Bitte eine Automation aus der Liste wählen.';
        return ['automation' => $valid ? $automation : ''];
    }
}

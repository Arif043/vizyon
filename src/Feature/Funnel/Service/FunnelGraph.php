<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelSetup, PageRole, SeriesInput};
use Vizyon\Feature\Email\Model\Email;

/**
 * Draws a funnel as a diagram: sources, lead magnet (only with a file), opt-in page, the page right after signing up, confirmation e-mail, thank-you page,
 * goal and follow-up e-mails, with the connections that are live. The funnel holds the texts, the stored funnel
 * the positions, the sources and what is not connected.
 */
final class FunnelGraph
{
    private const PLACES = ['magnet' => [400, 40], 'optin' => [400, 230], 'welcome' => [760, 420], 'confirm' => [760, 230], 'thanks' => [1120, 230], 'goal' => [1480, 100]];

    /** Receives the builder of the link and automation steps, of the hook addresses, the e-mails and the funnel pages. */
    public function __construct(private FunnelExtraSteps $extra, private HookAddresses $addresses,
        private EntityManagerInterface $manager, private FunnelPages $pages) {}

    /** Returns the steps and connections of a funnel; without a stored funnel everything gets its standard place. */
    public function view(Funnel $funnel, ?FunnelSetup $setup): array
    {
        $view = $funnel->view();
        $layout = $setup?->layout() ?? []; $sent = SeriesInput::active($view['series'])['mails'] ?? [];
        $loose = $setup?->loose() ?? ['mails' => $sent === [] ? $view['series']['mails'] : [], 'goal' => false, 'goalTitle' => ''];
        $nodes = [...$this->sources($setup?->sources() ?? []), ...$this->fixed($funnel, $view), ...$this->goal($view['nextStep'], $loose), ...$this->mails($sent, $loose['mails'])];
        [$extraNodes, $extraEdges] = $this->extra->of($funnel->id(), $setup);
        $nodes = [...$nodes, ...$extraNodes];
        foreach ($nodes as &$node) [$node['x'], $node['y']] = [(int) ($layout[$node['id']]['x'] ?? $node['x']), (int) ($layout[$node['id']]['y'] ?? $node['y'])];
        return ['nodes' => $nodes, 'edges' => [...$this->edges($nodes, $view['nextStep']['enabled'], count($sent)), ...$extraEdges]];
    }

    private function sources(array $stored): array
    {
        $nodes = [$this->node('other', 'source', 'Direkt und andere Wege', 40, 60, ['kind' => 'other'], true)];
        foreach ($stored as $index => $source) {
            $nodes[] = $this->node($source['id'], 'source', $source['title'], 40, 60 + 170 * ($index + 1), ['kind' => $source['kind'], 'target' => $source['target']]);
        }
        return $nodes;
    }

    private function fixed(Funnel $funnel, array $view): array
    {
        $step = $view['nextStep']; $file = $view['file']['name'] ?? null;
        $hooks = $this->addresses->hooks($view, $this->pages->publicPath($funnel, PageRole::entry($funnel)), $this->pages->publicPath($funnel, 'bridge'));
        $settings = [...($file === null ? [] : ['magnet' => ['file' => $file]]), 'optin' => ['hooks' => $hooks, 'hookRandom' => $view['hookRandom']],
            'welcome' => $view['welcome'], 'confirm' => [], 'thanks' => ['heading' => $step['heading'], 'text' => $step['text'], 'label' => $step['label']]];
        $titles = ['magnet' => $file, 'optin' => 'Eintragungsseite', 'welcome' => 'Sofort sichtbares Angebot', 'confirm' => 'Adresse bestätigen',
            'thanks' => $view['application'] ? 'Bestätigung und Bewerbung' : ($file === null ? 'Anmeldung und Angebot' : 'Download und Angebot')];
        return array_map(fn (string $id) => $this->node($id, $id, $titles[$id], self::PLACES[$id][0], self::PLACES[$id][1], $settings[$id], true), array_keys($settings));
    }

    private function goal(array $step, array $loose): array
    {
        if (!$step['enabled'] && $step['url'] === '' && !$loose['goal']) return [];
        return [$this->node('goal', 'goal', $loose['goalTitle'] ?: 'Angebot', self::PLACES['goal'][0], self::PLACES['goal'][1], ['url' => $step['url']])];
    }

    /** Sent e-mails first, as m0, m1 …; unconnected ones follow below them. Each refers to a reusable e-mail. */
    private function mails(array $sent, array $loose): array
    {
        $nodes = [];
        foreach ([...$sent, ...$loose] as $index => $mail) {
            $email = $this->manager->find(Email::class, $mail['email']);
            $title = $email === null ? 'E-Mail fehlt' : "Tag {$mail['day']}: {$email->view()['subject']}";
            $nodes[] = $this->node("m{$index}", 'mail', $title, 1480 + 360 * $index, $index < count($sent) ? 360 : 530, ['day' => $mail['day'], 'email' => $mail['email']]);
        }
        return $nodes;
    }

    private function edges(array $nodes, bool $funnels, int $sent): array
    {
        $edges = [];
        foreach ($nodes as $node) if (in_array($node['type'], ['source', 'magnet'], true)) $edges[] = ['from' => $node['id'], 'to' => 'optin'];
        array_push($edges, ['from' => 'optin', 'to' => 'welcome'], ['from' => 'optin', 'to' => 'confirm'], ['from' => 'confirm', 'to' => 'thanks']);
        if ($funnels) $edges[] = ['from' => 'thanks', 'to' => 'goal'];
        for ($index = 0; $index < $sent; $index++) $edges[] = ['from' => $index === 0 ? 'thanks' : 'm' . ($index - 1), 'to' => "m{$index}"];
        return $edges;
    }

    private function node(string $id, string $type, string $title, int $x, int $y, array $settings, bool $fixed = false): array
    {
        return ['id' => $id, 'type' => $type, 'title' => $title, 'x' => $x, 'y' => $y, 'settings' => $settings, 'fixed' => $fixed];
    }
}

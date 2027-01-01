<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{FunnelSetup, FunnelExtraInput};
use Vizyon\Feature\Mail\Service\NewsletterReportBook;

/**
 * The steps for what happens outside Vizyon: the automation of the newsletter service behind the thank-you page,
 * its e-mails in the order the service sends them, and the tracked links, which follow the automation or else the thank-you page.
 */
final class FunnelExtraSteps
{
    /** Receives the public address of the website and the fetched numbers. */
    public function __construct(private string $origin, private string $basePath, private NewsletterReportBook $reports) {}

    /** The address a tracked link has in an e-mail, built from the settings only; "" without WEBSITE_ORIGIN. */
    public function url(string $funnelId, string $linkId): string
    {
        return $this->origin === '' ? '' : "{$this->origin}{$this->basePath}/go/{$funnelId}/{$linkId}";
    }

    /** @return array{list<array>, list<array{from: string, to: string}>} Steps with standard places and their connections. */
    public function of(string $funnelId, ?FunnelSetup $setup): array
    {
        [$nodes, $edges] = $this->automation($setup?->reach());
        $from = $nodes === [] ? 'thanks' : 'reach';
        foreach ($setup?->links() ?? [] as $index => $link) {
            $id = "l{$link['id']}";
            $nodes[] = $this->node($id, 'link', $link['title'], 1840 + 360 * $index, 920, ['target' => $link['target'], 'url' => $this->url($funnelId, $link['id'])]);
            $edges[] = ['from' => $from, 'to' => $id];
        }
        return [$nodes, $edges];
    }

    private function automation(?array $reach): array
    {
        if ($reach === null) return [[], []];
        $chosen = (string) ($reach['automation'] ?? '');
        $found = array_column($this->reports->automations(), null, 'id')[$chosen] ?? [];
        $nodes = [$this->node('reach', 'reach', $found['name'] ?? 'Automation wählen', 1480, 720, ['automation' => $chosen])];
        $edges = [['from' => 'thanks', 'to' => 'reach']];
        $subjects = array_column($this->reports->mails(), 'subject', 'id');
        foreach (array_slice($found['emails'] ?? [], 0, FunnelExtraInput::MAILS) as $index => $mail) {
            $nodes[] = $this->node("r{$index}", 'reachmail', $subjects[$mail['id']] ?? 'E-Mail nicht im letzten Abruf', 1840 + 360 * $index, 720, ['mail' => $mail['id'], 'wait' => $mail['wait']], true);
            $edges[] = ['from' => $index === 0 ? 'reach' : 'r' . ($index - 1), 'to' => "r{$index}"];
        }
        return [$nodes, $edges];
    }

    private function node(string $id, string $type, string $title, int $x, int $y, array $settings, bool $fixed = false): array
    {
        return ['id' => $id, 'type' => $type, 'title' => $title, 'x' => $x, 'y' => $y, 'settings' => $settings, 'fixed' => $fixed];
    }
}

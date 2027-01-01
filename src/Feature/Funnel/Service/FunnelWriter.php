<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Application\Model\ApplicationSettings;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelExtraInput, FunnelGraphInput, FunnelRules, FunnelSettings};
use Vizyon\Feature\Sale\Model\SaleSettings;
use Vizyon\Feature\Sale\Service\Catalog;
use Vizyon\Shared\Http\ApiException;

/**
 * Applies a diagram to its download offer: the texts of the steps, the next step when the thank-you page leads to
 * the goal, and the e-mail series in the order of the connected e-mails, and who sends the follow-ups. Positions, sources and unconnected steps
 * go to the stored funnel, like tracked links and the automation. Nothing is changed unless the whole diagram is sound.
 */
final class FunnelWriter
{
    /** Receives the rules for who sends the follow-ups, the e-mails and the content pages. */
    public function __construct(private FunnelHandover $handover, private EntityManagerInterface $manager, private FunnelPages $pages, private FunnelBridges $bridges, private FunnelPlans $plans, private Catalog $catalog) {}

    /** Validates the diagram and writes it into the offer and the funnel; problems come back per step. Uploads go through `$contents`. */
    public function apply(DownloadOffer $offer, Funnel $funnel, mixed $input, FunnelContents $contents): void
    {
        $errors = []; [$graph, $extra] = FunnelExtraInput::split(FunnelGraphInput::read($input, $errors));
        if ($errors === [] && ($broken = FunnelRules::broken($graph['nodes'], $graph['edges'], !$offer->newsletterOnly())) !== null) $errors['graph'] = $broken;
        if ($errors !== []) throw $this->invalid($errors);
        [$nodes, $edges] = [$graph['nodes'], $graph['edges']];
        $chain = FunnelRules::chain($nodes, $edges); $mails = array_filter($nodes, static fn (array $node) => $node['type'] === 'mail');
        $values = $this->offer($offer, $nodes, $chain, FunnelRules::offers($nodes, $edges), $errors);
        $values['followUp'] = $this->handover->read($offer, $input, $errors);
        $sources = $this->sources($nodes, $errors);
        $this->emails(array_intersect_key($mails, array_flip($chain)), $errors);
        $application = $offer->isApplication() && is_array($input['application'] ?? null) ? $input['application'] : null;
        if ($application !== null) $values['application'] = ApplicationSettings::read($application, $errors);
        if ($offer->isSale() && is_array($input['sale'] ?? null)) $values['sale'] = SaleSettings::read($input['sale'], $this->catalog->ids(), $errors);
        $values['pages'] = $this->pages->read($offer, [...$this->chosenPages($nodes), ...array_intersect_key((array) ($application['pages'] ?? []), ['apply' => 1, 'prepare' => 1])], $errors);
        $this->bridges->check($offer, $values['hooks'] ?? [], $values['pages'], $errors);
        $contents->read($offer, $nodes['optin']['settings']['hooks'] ?? [], $values, $errors);
        $tracked = FunnelExtraInput::read($extra, $funnel->links(), $errors);
        $view = $offer->view();
        $plan = $this->plans->read($offer, $funnel, $input, ['goal.url' => [$values['nextStep']['url'], $view['nextStep']['url']],
            'welcome.url' => [$values['welcome']['url'] ?? '', $view['welcome']['url']]], $errors);
        if ($errors !== []) throw $this->invalid($errors);
        $drafts = array_values(array_filter(array_map(static fn (array $node) => FunnelSettings::draft($node['settings']), array_values(array_diff_key($mails, array_flip($chain)))),
            fn (array $draft) => $this->exists($draft['email'])));
        $offer->funnel($contents->prepare($values)); // Optimizes the uploads only after everything else is sound.
        $funnel->arrange($plan);
        $funnel->track($tracked['links'], $tracked['reach']);
        $funnel->store($this->layout($nodes, $chain) + $tracked['layout'], $sources, ['mails' => $drafts, 'goal' => isset($nodes['goal']), 'goalTitle' => $nodes['goal']['title'] ?? '']);
    }

    /** Hooks, next step and series as the offer stores them. */
    private function offer(DownloadOffer $offer, array $nodes, array $chain, bool $linked, array &$errors): array
    {
        $view = $offer->view(); $sent = [];
        foreach ($chain as $id) $sent[$id] = $nodes[$id]['settings'];
        if ($sent !== [] && $offer->consent()['newsletterText'] === '') {
            $errors['graph'] = 'Follow-up-E-Mails gehen nur an Kontakte, die weiteren E-Mails zugestimmt haben. Bitte in den Einstellungen unter „Angebot“ die Newsletter-Einwilligung eintragen.';
        }
        // A client that does not draw the step keeps what is stored.
        return ['welcome' => isset($nodes['welcome']) ? FunnelSettings::welcome($nodes['welcome']['settings'], $errors) : null,
            ...FunnelSettings::hooks($nodes['optin']['settings'], $errors),
            'nextStep' => FunnelSettings::nextStep($nodes['thanks']['settings'], $nodes['goal']['settings'] ?? null, $linked, $errors),
            'series' => FunnelSettings::series($sent, ($view['series']['stopOnBooking'] ?? true) !== false, $errors)];
    }

    /** Every e-mail of the series must exist. */
    private function emails(array $mails, array &$errors): void
    {
        foreach ($mails as $id => $node) {
            $email = $node['settings']['email'] ?? '';
            if (($email !== '' || !isset($errors["$id.email"])) && !$this->exists($email)) $errors["$id.email"] = 'Bitte eine vorhandene E-Mail wählen.';
        }
    }

    private function exists(mixed $email): bool
    {
        return is_string($email) && $email !== '' && $this->manager->find(Email::class, $email) !== null;
    }

    /** The pages the client sends; a step without the setting keeps its page. */
    private function chosenPages(array $nodes): array
    {
        $chosen = [];
        foreach (array_keys(FunnelPages::STEPS) as $step) if (isset($nodes[$step]['settings']['page'])) $chosen[$step] = $nodes[$step]['settings']['page'];
        return $chosen;
    }

    /** @return list<array> the sources beside "other", each target only once. */
    private function sources(array $nodes, array &$errors): array
    {
        $sources = []; $taken = [];
        foreach ($nodes as $node) {
            if ($node['type'] !== 'source' || $node['id'] === 'other') continue;
            $source = FunnelSettings::source($node, $errors); $key = "{$source['kind']}:{$source['target']}";
            if ($source['target'] !== '' && isset($taken[$key])) $errors["{$node['id']}.target"] = 'Diese Quelle gibt es in diesem Funnel schon.';
            $taken[$key] = true; $sources[] = $source;
        }
        return $sources;
    }

    /** Positions by the ids the steps have after saving: sent e-mails are m0, m1 … in their order, drafts follow. */
    private function layout(array $nodes, array $chain): array
    {
        $layout = []; $number = count($chain);
        foreach ($nodes as $id => $node) {
            $key = $node['type'] !== 'mail' ? $id : 'm' . (($place = array_search($id, $chain, true)) === false ? $number++ : $place);
            $layout[$key] = ['x' => $node['x'], 'y' => $node['y']];
        }
        return $layout;
    }

    private function invalid(array $errors): ApiException
    {
        return new ApiException(422, 'invalid_funnel', $errors['graph'] ?? 'Bitte die markierten Schritte prüfen.', $errors);
    }
}

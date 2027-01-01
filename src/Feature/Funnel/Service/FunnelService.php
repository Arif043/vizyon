<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Funnel\Model\{Funnel, EconomicsInput, FunnelSetup, FunnelPlan};
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Mail\Service\NewsletterReportBook;
use Vizyon\Shared\Http\ApiException;

/** Lists the funnels with their numbers and saves a changed diagram. Only records that ask for an e-mail address are funnels here. */
final class FunnelService
{
    private const PERIODS = [7, 30, 90, 365];

    /** Receives persistence, the access rules, the diagram, its writer, the numbers and the sender rules. */
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private FunnelGraph $graph,
        private FunnelWriter $writer, private FunnelStats $stats, private NewsletterReportBook $reports, private FunnelHandover $handover, private FunnelPages $pages, private FunnelBridges $bridges, private FunnelEconomics $economics,
        private FunnelPlans $plans, private FunnelTransitions $transitions, private FunnelKinds $kinds,
        private FunnelContents $contents) {}

    /** Returns every funnel with steps, connections and the numbers of the last `days` UTC days (7, 30, 90 or 365; 30 without a value). */
    public function overview(User $actor, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $loaded = $this->stats->load($days);
        $funnels = $this->manager->getRepository(Funnel::class)->findBy(['requiresEmail' => true], ['updatedAt' => 'DESC']);
        $ways = $this->transitions->of($funnels, $loaded);
        return ['days' => $days, 'periods' => self::PERIODS, 'targets' => $this->plans->choices($funnels), 'newsletter' => [...$this->reports->view(), 'service' => $this->handover->service()],
            'emails' => array_map(static fn (Email $email) => $email->view(), $this->manager->getRepository(Email::class)->findBy([], ['name' => 'ASC'])),
            'funnels' => array_map(fn (Funnel $funnel) => $this->describe($funnel, $loaded, $ways[$funnel->id()]), $funnels)];
    }

    /**
     * Saves the diagram of one funnel for its current version and returns the funnel as it is stored now. `$files` are
     * the uploads of hook contents; a refused or failed save keeps the old data and media.
     */
    public function save(User $actor, string $id, mixed $input, array $query, array $files = []): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $funnel = $this->byId($id);
        if ($funnel->version() !== (is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : -1)) throw $this->conflict();
        $setup = $this->manager->find(FunnelSetup::class, $funnel->id()) ?? new FunnelSetup($funnel->id());
        $this->store($funnel, $setup, $input, $this->contents->batch($files, $funnel));
        $loaded = $this->stats->load($days);
        $ways = $this->transitions->of($this->manager->getRepository(Funnel::class)->findBy(['requiresEmail' => true]), $loaded);
        return ['days' => $days, 'funnel' => $this->describe($funnel, $loaded, $ways[$funnel->id()])];
    }

    private function store(Funnel $funnel, FunnelSetup $setup, mixed $input, FunnelContents $contents): void
    {
        try {
            $this->writer->apply($funnel, $setup, $input, $contents); // Throws before anything changes, so a refused diagram leaves everything alone.
            $freed = $this->manager->wrapInTransaction(function () use ($funnel, $setup, $contents): array {
                $this->manager->persist($setup); $freed = $contents->store($funnel); $this->handover->settle($funnel);
                return $freed;
            });
        } catch (Throwable $error) {
            $contents->discard();
            throw $error instanceof OptimisticLockException ? $this->conflict() : $error;
        }
        $contents->purge($freed);
    }

    private function conflict(): ApiException
    {
        return new ApiException(409, 'funnel_conflict', 'Der Funnel wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
    }

    /** Stores value and costs of one funnel for their current revision and returns the numbers of the period. */
    public function spend(User $actor, string $id, mixed $input, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $funnel = $this->byId($id);
        $setup = $this->manager->find(FunnelSetup::class, $id) ?? new FunnelSetup($id);
        if ($setup->economics()['revision'] !== (is_array($input) ? ($input['revision'] ?? -1) : -1)) {
            throw new ApiException(409, 'funnel_conflict', 'Die Kosten wurden inzwischen geändert. Bitte neu laden und erneut speichern.');
        }
        $errors = [];
        $values = EconomicsInput::read($input, array_column($setup->sources(), 'id'), array_column($funnel->hooks(), 'id'), $errors);
        if ($errors !== []) throw new ApiException(422, 'invalid_economics', 'Bitte die markierten Felder prüfen.', $errors);
        $setup->spend($values);
        $this->manager->persist($setup); $this->manager->flush();
        return ['days' => $days, 'economics' => $this->economics->of($funnel, $setup, $this->stats->load($days))];
    }

    private function byId(string $id): Funnel
    {
        $funnel = $this->manager->find(Funnel::class, $id);
        if ($funnel === null || !$funnel->requiresEmail()) throw new ApiException(404, 'funnel_not_found', 'Diesen Funnel gibt es nicht mehr. Bitte die Liste neu laden.');
        return $funnel;
    }

    /** One funnel: its state, the diagram and numbers per source and hook. */
    private function describe(Funnel $funnel, array $loaded, array $ways): array
    {
        $stored = $this->manager->find(FunnelSetup::class, $funnel->id()); $graph = $this->graph->view($funnel, $stored);
        $mails = count(array_filter($graph['edges'], static fn (array $edge) => str_starts_with($edge['to'], 'm')));
        $plan = $stored?->plan() ?? FunnelPlan::EMPTY;
        $sources = [...array_column($stored?->sources() ?? [], 'id'), ...array_column($ways['in'], 'id')];
        return ['id' => $funnel->id(), 'name' => $funnel->title(), 'version' => $funnel->version(), 'published' => $funnel->published(), 'locale' => $funnel->locale(), 'newsletterOnly' => $funnel->newsletterOnly(), ...$this->kinds->view($funnel, $loaded, $sources), 'followUp' => $this->handover->settings($funnel), 'media' => $this->contents->media($funnel), ...$graph,
            'ladder' => ['stage' => $plan['stage'], 'price' => $plan['price']], 'after' => ['kind' => $plan['kind'], 'funnel' => $plan['funnel'], 'tag' => $plan['tag']], 'transitions' => $ways,
            'pageChoices' => $this->pages->choices($funnel->locale()), 'bridgeChoices' => $this->bridges->choices($funnel->locale()), 'mailClicks' => $this->stats->mailClicks($loaded, $funnel->id(), $funnel->seriesEmails()),
            ...$this->stats->of($loaded, $funnel->id(), $sources, $mails),
            'clicks' => $this->stats->clicks($loaded, $funnel->id(), array_column($stored?->links() ?? [], 'id')),
            'economics' => $this->economics->of($funnel, $stored, $loaded),
            'hookStats' => $this->stats->hooks($loaded, $funnel->id(), $sources, array_column($funnel->hooks(), 'id'))];
    }

    private function days(array $query): int
    {
        $days = filter_var($query['days'] ?? 30, FILTER_VALIDATE_INT);
        if (!in_array($days, self::PERIODS, true)) throw new ApiException(422, 'invalid_period', 'Bitte 7, 30, 90 oder 365 Tage wählen.');
        return $days;
    }
}

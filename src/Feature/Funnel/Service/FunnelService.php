<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Application\Service\ApplicationStats;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Funnel\Model\{EconomicsInput, Funnel, FunnelPlan};
use Vizyon\Feature\Mail\Service\NewsletterReportBook;
use Vizyon\Feature\Sale\Service\SaleNumbers;
use Vizyon\Shared\Http\ApiException;

/** Lists the funnels with their numbers and saves a changed diagram. A funnel exists for every offer that asks for an e-mail address. */
final class FunnelService
{
    private const PERIODS = [7, 30, 90, 365];

    /** Receives persistence, the access rules of downloads, the diagram, its writer, the numbers and the sender rules. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private FunnelGraph $graph,
        private FunnelWriter $writer, private FunnelStats $stats, private NewsletterReportBook $reports, private FunnelHandover $handover, private FunnelPages $pages, private FunnelBridges $bridges, private FunnelEconomics $economics,
        private FunnelPlans $plans, private FunnelTransitions $transitions, private ApplicationStats $applications, private SaleNumbers $sales) {}

    /** Returns every funnel with steps, connections and the numbers of the last `days` UTC days (7, 30, 90 or 365; 30 without a value). */
    public function overview(User $actor, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $loaded = $this->stats->load($days);
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy(['requiresEmail' => true], ['updatedAt' => 'DESC']);
        $ways = $this->transitions->of($offers, $loaded);
        return ['days' => $days, 'periods' => self::PERIODS, 'targets' => $this->plans->choices($offers), 'newsletter' => [...$this->reports->view(), 'service' => $this->handover->service()],
            'emails' => array_map(static fn (Email $email) => $email->view(), $this->manager->getRepository(Email::class)->findBy([], ['name' => 'ASC'])),
            'funnels' => array_map(fn (DownloadOffer $offer) => $this->funnel($offer, $loaded, $ways[$offer->id()]), $offers)];
    }

    /** Saves the diagram of one funnel for its current version and returns the funnel as it is stored now. */
    public function save(User $actor, string $id, mixed $input, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $offer = $this->offer($id);
        if ($offer->version() !== (is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : -1)) {
            throw new ApiException(409, 'funnel_conflict', 'Der Funnel wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        }
        $funnel = $this->manager->find(Funnel::class, $offer->id()) ?? new Funnel($offer->id());
        $this->writer->apply($offer, $funnel, $input); // Throws before anything changes, so a refused diagram leaves offer and funnel alone.
        $this->manager->wrapInTransaction(function () use ($offer, $funnel): void {
            $this->manager->persist($funnel); $this->manager->flush(); $this->handover->settle($offer);
        });
        $loaded = $this->stats->load($days);
        $ways = $this->transitions->of($this->manager->getRepository(DownloadOffer::class)->findBy(['requiresEmail' => true]), $loaded);
        return ['days' => $days, 'funnel' => $this->funnel($offer, $loaded, $ways[$offer->id()])];
    }

    /** Stores value and costs of one funnel for their current revision and returns the numbers of the period. */
    public function spend(User $actor, string $id, mixed $input, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $offer = $this->offer($id);
        $funnel = $this->manager->find(Funnel::class, $id) ?? new Funnel($id);
        if ($funnel->economics()['revision'] !== (is_array($input) ? ($input['revision'] ?? -1) : -1)) {
            throw new ApiException(409, 'funnel_conflict', 'Die Kosten wurden inzwischen geändert. Bitte neu laden und erneut speichern.');
        }
        $errors = [];
        $values = EconomicsInput::read($input, array_column($funnel->sources(), 'id'), array_column($offer->hooks(), 'id'), $errors);
        if ($errors !== []) throw new ApiException(422, 'invalid_economics', 'Bitte die markierten Felder prüfen.', $errors);
        $funnel->spend($values);
        $this->manager->persist($funnel); $this->manager->flush();
        return ['days' => $days, 'economics' => $this->economics->of($offer, $funnel, $this->stats->load($days))];
    }

    private function offer(string $id): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null || !$offer->requiresEmail()) throw new ApiException(404, 'funnel_not_found', 'Diesen Funnel gibt es nicht mehr. Bitte die Liste neu laden.');
        return $offer;
    }

    /** One funnel: the offer's state, the diagram and numbers per source and hook. */
    private function funnel(DownloadOffer $offer, array $loaded, array $ways): array
    {
        $stored = $this->manager->find(Funnel::class, $offer->id()); $graph = $this->graph->view($offer, $stored);
        $mails = count(array_filter($graph['edges'], static fn (array $edge) => str_starts_with($edge['to'], 'm')));
        $plan = $stored?->plan() ?? FunnelPlan::EMPTY;
        $sources = [...array_column($stored?->sources() ?? [], 'id'), ...array_column($ways['in'], 'id')];
        return ['id' => $offer->id(), 'name' => $offer->title(), 'version' => $offer->version(), 'published' => $offer->published(), 'locale' => $offer->locale(), 'newsletterOnly' => $offer->newsletterOnly(), 'application' => $this->applications->view($offer, $loaded, $sources), 'sale' => $this->sales->view($offer), 'followUp' => $this->handover->settings($offer), ...$graph,
            'ladder' => ['stage' => $plan['stage'], 'price' => $plan['price']], 'after' => ['kind' => $plan['kind'], 'funnel' => $plan['funnel'], 'tag' => $plan['tag']], 'transitions' => $ways,
            'pageChoices' => $this->pages->choices($offer->locale()), 'bridgeChoices' => $this->bridges->choices($offer->locale()), 'mailClicks' => $this->stats->mailClicks($loaded, $offer->id(), $offer->seriesEmails()),
            ...$this->stats->of($loaded, $offer->id(), $sources, $mails),
            'clicks' => $this->stats->clicks($loaded, $offer->id(), array_column($stored?->links() ?? [], 'id')),
            'economics' => $this->economics->of($offer, $stored, $loaded),
            'hookStats' => $this->stats->hooks($loaded, $offer->id(), $sources, array_column($offer->hooks(), 'id'))];
    }

    private function days(array $query): int
    {
        $days = filter_var($query['days'] ?? 30, FILTER_VALIDATE_INT);
        if (!in_array($days, self::PERIODS, true)) throw new ApiException(422, 'invalid_period', 'Bitte 7, 30, 90 oder 365 Tage wählen.');
        return $days;
    }
}

<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Mail\Service\NewsletterReportBook;
use Vizyon\Shared\Http\ApiException;

/** Lists the funnels with their numbers and saves a changed diagram. A funnel exists for every offer that asks for an e-mail address. */
final class FunnelService
{
    private const PERIODS = [7, 30, 90, 365];

    /** Receives persistence, the access rules of downloads, the diagram, its writer, the numbers and the sender rules. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private FunnelGraph $graph,
        private FunnelWriter $writer, private FunnelStats $stats, private NewsletterReportBook $reports, private FunnelHandover $handover) {}

    /** Returns every funnel with steps, connections and the numbers of the last `days` UTC days (7, 30, 90 or 365; 30 without a value). */
    public function overview(User $actor, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $loaded = $this->stats->load($days);
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy(['requiresEmail' => true], ['updatedAt' => 'DESC']);
        return ['days' => $days, 'periods' => self::PERIODS, 'newsletter' => [...$this->reports->view(), 'service' => $this->handover->service()],
            'funnels' => array_map(fn (DownloadOffer $offer) => $this->funnel($offer, $loaded), $offers)];
    }

    /** Saves the diagram of one funnel for its current version and returns the funnel as it is stored now. */
    public function save(User $actor, string $id, mixed $input, array $query): array
    {
        $this->access->require($actor);
        $days = $this->days($query); $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null || !$offer->requiresEmail()) throw new ApiException(404, 'funnel_not_found', 'Diesen Funnel gibt es nicht mehr. Bitte die Liste neu laden.');
        if ($offer->version() !== (is_array($input) && is_int($input['version'] ?? null) ? $input['version'] : -1)) {
            throw new ApiException(409, 'funnel_conflict', 'Der Funnel wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        }
        $funnel = $this->manager->find(Funnel::class, $offer->id()) ?? new Funnel($offer->id());
        $this->writer->apply($offer, $funnel, $input); // Throws before anything changes, so a refused diagram leaves offer and funnel alone.
        $this->manager->wrapInTransaction(function () use ($offer, $funnel): void {
            $this->manager->persist($funnel); $this->manager->flush(); $this->handover->settle($offer);
        });
        return ['days' => $days, 'funnel' => $this->funnel($offer, $this->stats->load($days))];
    }

    /** One funnel: the offer's state, the diagram and numbers per source and hook. */
    private function funnel(DownloadOffer $offer, array $loaded): array
    {
        $stored = $this->manager->find(Funnel::class, $offer->id()); $graph = $this->graph->view($offer, $stored);
        $mails = count(array_filter($graph['edges'], static fn (array $edge) => str_starts_with($edge['to'], 'm')));
        return ['id' => $offer->id(), 'name' => $offer->title(), 'version' => $offer->version(), 'published' => $offer->published(), 'locale' => $offer->locale(), 'newsletterOnly' => $offer->newsletterOnly(), 'followUp' => $this->handover->settings($offer), ...$graph,
            ...$this->stats->of($loaded, $offer->id(), array_column($stored?->sources() ?? [], 'id'), $mails),
            'clicks' => $this->stats->clicks($loaded, $offer->id(), array_column($stored?->links() ?? [], 'id')),
            'hookStats' => $this->stats->hooks($loaded, $offer->id(), array_column($stored?->sources() ?? [], 'id'), array_column($offer->hooks(), 'id'))];
    }

    private function days(array $query): int
    {
        $days = filter_var($query['days'] ?? 30, FILTER_VALIDATE_INT);
        if (!in_array($days, self::PERIODS, true)) throw new ApiException(422, 'invalid_period', 'Bitte 7, 30, 90 oder 365 Tage wählen.');
        return $days;
    }
}

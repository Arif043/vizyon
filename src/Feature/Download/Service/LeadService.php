<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\ORM\{EntityManagerInterface, QueryBuilder};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Service\NewsletterGateway;
use Vizyon\Shared\Http\ApiException;

/** Lists, deletes and exports the collected contacts. */
final class LeadService
{
    /** Contacts per page. */
    public const PAGE = 50;
    private const STATUSES = ['all', 'confirmed', 'pending', 'newsletter'];

    /** Receives persistence and access rules. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private NewsletterGateway $reach) {}

    /** Returns one page of contacts, newest request first, with the total for the filter and whether Reach is connected. */
    public function listing(User $actor, array $query): array
    {
        $this->access->require($actor);
        $offset = filter_var($query['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        if ($offset === false) throw new ApiException(422, 'invalid_offset', 'Ungültige Seite.');
        $status = $this->status($query); $offer = $this->offer($query);
        $total = (int) $this->filtered($status, $offer)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
        $leads = $this->filtered($status, $offer)->select('l')->orderBy('l.requestedAt', 'DESC')->addOrderBy('l.id', 'DESC')
            ->setFirstResult($offset)->setMaxResults(self::PAGE)->getQuery()->getResult();
        return ['contacts' => array_map(static fn (DownloadLead $lead) => $lead->view(), $leads), 'total' => $total,
            'offset' => $offset, 'limit' => self::PAGE, 'status' => $status, 'reach' => $this->reach->configured()];
    }

    /** Deletes one contact for good, for example on a request under Art. 17 GDPR. */
    public function delete(User $actor, int $id): void
    {
        $this->access->require($actor);
        $lead = $this->manager->find(DownloadLead::class, $id);
        if ($lead === null) throw new ApiException(404, 'contact_not_found', 'Dieser Kontakt existiert nicht mehr. Bitte die Liste neu laden.');
        $this->manager->remove($lead); $this->manager->flush();
    }

    /** Returns all contacts of the filter as CSV (semicolon, UTF-8 with BOM, for spreadsheet programs). */
    public function export(User $actor, array $query): string
    {
        $this->access->require($actor);
        $leads = $this->filtered($this->status($query), $this->offer($query))->select('l')->orderBy('l.requestedAt', 'DESC')->getQuery()->toIterable();
        $rows = [['E-Mail', 'Download', 'Sprache', 'Bestätigt', 'Bestätigt am', 'Newsletter-Einwilligung', 'Angefordert am', 'Downloads', 'Datenschutzhinweis', 'Newsletter-Text',
            'Herkunft', 'Kampagne', 'Einstiegsseite', 'Aufhänger', 'Nächster Schritt am', 'Termin gebucht am', 'Follow-up-E-Mails', 'Abgemeldet am']];
        foreach ($leads as $lead) {
            $view = $lead->view();
            $rows[] = [$view['email'], $view['offerTitle'], $view['locale'], $view['confirmed'] ? 'ja' : 'nein', $view['confirmedAt'] ?? '',
                $view['newsletter'] ? 'ja' : 'nein', $view['requestedAt'], (string) $view['downloads'], $view['consentText'], $view['newsletter'] ? $view['newsletterText'] : '',
                $view['source'], $view['campaign'], $view['entryPath'], $lead->offer()?->hook($view['hook'])['name'] ?? '', $view['nextStepAt'] ?? '', $view['bookedAt'] ?? '', (string) $view['series']['sent'], $view['unsubscribedAt'] ?? ''];
        }
        return "\u{FEFF}" . implode('', array_map(self::row(...), $rows));
    }

    private function status(array $query): string
    {
        $status = $query['status'] ?? 'all';
        if (!in_array($status, self::STATUSES, true)) throw new ApiException(422, 'invalid_status', 'Ungültiger Filter.');
        return $status;
    }

    /** The optional offer the contacts are limited to (`offer`, 32 hex digits), or null for all. */
    private function offer(array $query): ?string
    {
        $offer = $query['offer'] ?? '';
        if ($offer === '') return null;
        if (!is_string($offer) || preg_match('/\A[a-f0-9]{32}\z/', $offer) !== 1) throw new ApiException(422, 'invalid_offer', 'Ungültiger Filter.');
        return $offer;
    }

    private function filtered(string $status, ?string $offer): QueryBuilder
    {
        $builder = $this->manager->createQueryBuilder()->from(DownloadLead::class, 'l');
        if ($offer !== null) $builder->andWhere('IDENTITY(l.offer) = :offer')->setParameter('offer', $offer);
        if ($status === 'confirmed' || $status === 'newsletter') $builder->andWhere('l.confirmedAt IS NOT NULL');
        if ($status === 'pending') $builder->andWhere('l.confirmedAt IS NULL');
        if ($status === 'newsletter') $builder->andWhere('l.newsletter = true')->andWhere('l.unsubscribedAt IS NULL');
        return $builder;
    }

    /** Quotes every cell and defuses spreadsheet formulas. */
    private static function row(array $cells): string
    {
        $quote = static function (string $cell): string {
            if ($cell !== '' && str_contains("=+-@\t\r", $cell[0])) $cell = "'" . $cell;
            return '"' . str_replace('"', '""', $cell) . '"';
        };
        return implode(';', array_map($quote, $cells)) . "\r\n";
    }
}

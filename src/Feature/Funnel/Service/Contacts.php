<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\{EntityManagerInterface, QueryBuilder};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Mail\Service\NewsletterGateway;
use Vizyon\Shared\Http\ApiException;

/** Lists, deletes and exports the collected contacts. */
final class Contacts
{
    /** Contacts per page. */
    public const PAGE = 50;
    private const STATUSES = ['all', 'confirmed', 'pending', 'newsletter'];

    /** Receives persistence and access rules. */
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private NewsletterGateway $reach) {}

    /** Returns one page of contacts, newest request first, with the total for the filter and whether Reach is connected. */
    public function listing(User $actor, array $query): array
    {
        $this->access->require($actor);
        $offset = filter_var($query['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        if ($offset === false) throw new ApiException(422, 'invalid_offset', 'Ungültige Seite.');
        $status = $this->status($query); $funnel = $this->funnelFilter($query);
        $total = (int) $this->filtered($status, $funnel)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
        $contacts = $this->filtered($status, $funnel)->select('l')->orderBy('l.requestedAt', 'DESC')->addOrderBy('l.id', 'DESC')
            ->setFirstResult($offset)->setMaxResults(self::PAGE)->getQuery()->getResult();
        return ['contacts' => array_map(static fn (Contact $contact) => $contact->view(), $contacts), 'total' => $total,
            'offset' => $offset, 'limit' => self::PAGE, 'status' => $status, 'reach' => $this->reach->configured()];
    }

    /** Deletes one contact for good, for example on a request under Art. 17 GDPR. */
    public function delete(User $actor, int $id): void
    {
        $this->access->require($actor);
        $contact = $this->manager->find(Contact::class, $id);
        if ($contact === null) throw new ApiException(404, 'contact_not_found', 'Dieser Kontakt existiert nicht mehr. Bitte die Liste neu laden.');
        $this->manager->remove($contact); $this->manager->flush();
    }

    /** Returns all contacts of the filter as CSV (semicolon, UTF-8 with BOM, for spreadsheet programs). */
    public function export(User $actor, array $query): string
    {
        $this->access->require($actor);
        $contacts = $this->filtered($this->status($query), $this->funnelFilter($query))->select('l')->orderBy('l.requestedAt', 'DESC')->getQuery()->toIterable();
        $rows = [['E-Mail', 'Funnel', 'Sprache', 'Bestätigt', 'Bestätigt am', 'Newsletter-Einwilligung', 'Angefordert am', 'Downloads', 'Datenschutzhinweis', 'Newsletter-Text',
            'Herkunft', 'Kampagne', 'Einstiegsseite', 'Aufhänger', 'Nächster Schritt am', 'Termin gebucht am', 'Follow-up-E-Mails', 'Abgemeldet am']];
        foreach ($contacts as $contact) {
            $view = $contact->view();
            $rows[] = [$view['email'], $view['funnelTitle'], $view['locale'], $view['confirmed'] ? 'ja' : 'nein', $view['confirmedAt'] ?? '',
                $view['newsletter'] ? 'ja' : 'nein', $view['requestedAt'], (string) $view['downloads'], $view['consentText'], $view['newsletter'] ? $view['newsletterText'] : '',
                $view['source'], $view['campaign'], $view['entryPath'], $contact->funnel()?->hook($view['hook'])['name'] ?? '', $view['nextStepAt'] ?? '', $view['bookedAt'] ?? '', (string) $view['series']['sent'], $view['unsubscribedAt'] ?? ''];
        }
        return "\u{FEFF}" . implode('', array_map(self::row(...), $rows));
    }

    private function status(array $query): string
    {
        $status = $query['status'] ?? 'all';
        if (!in_array($status, self::STATUSES, true)) throw new ApiException(422, 'invalid_status', 'Ungültiger Filter.');
        return $status;
    }

    /** The optional funnel the contacts are limited to (`funnel`, 32 hex digits), or null for all. */
    private function funnelFilter(array $query): ?string
    {
        $funnel = $query['funnel'] ?? '';
        if ($funnel === '') return null;
        if (!is_string($funnel) || preg_match('/\A[a-f0-9]{32}\z/', $funnel) !== 1) throw new ApiException(422, 'invalid_funnel', 'Ungültiger Filter.');
        return $funnel;
    }

    private function filtered(string $status, ?string $funnel): QueryBuilder
    {
        $builder = $this->manager->createQueryBuilder()->from(Contact::class, 'l');
        if ($funnel !== null) $builder->andWhere('IDENTITY(l.funnel) = :funnel')->setParameter('funnel', $funnel);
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

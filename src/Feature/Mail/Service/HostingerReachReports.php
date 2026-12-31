<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\NewsletterReport;

/**
 * Hostinger Reach reports: `GET …/profiles/{profile}/automations`, `…/campaigns?type=automation` and
 * `…/campaigns/{campaign}/statistics`. Reach does not say which automation an e-mail belongs to.
 */
final class HostingerReachReports implements NewsletterReports
{
    /** Most automations and most e-mails per fetch. */
    private const LIMIT = 200;
    private const PAGE = 100;

    /** The base is replaceable for tests. */
    public function __construct(private string $token, private string $profile, private string $base = ReachHttp::BASE) {}

    /** True when REACH_API_TOKEN and REACH_PROFILE_UUID are set; reports exist per profile. */
    public function configured(): bool { return $this->token !== '' && $this->profile !== ''; }

    /** Reads all automations with their contact counts. */
    public function automations(): array
    {
        return array_map(self::automation(...), $this->pages('/automations', []));
    }

    /** Reads the e-mails of automations; each needs one further request for its statistics. */
    public function mails(): array
    {
        return array_map(function (array $mail): NewsletterReport {
            $statistics = $this->get('/campaigns/' . rawurlencode($mail['uuid']) . '/statistics', []);
            return self::mail($mail, $statistics);
        }, $this->pages('/campaigns', ['type' => 'automation']));
    }

    /** An entry of the list of automations. */
    public static function automation(array $entry): NewsletterReport
    {
        $events = is_array($entry['events'] ?? null) ? $entry['events'] : [];
        return new NewsletterReport($entry['uuid'], (string) ($entry['name'] ?? ''), ['status' => (string) ($entry['status'] ?? ''),
            'started' => (int) ($events['started'] ?? 0), 'inProgress' => (int) ($events['in_progress'] ?? 0),
            'completed' => (int) ($events['completed'] ?? 0), 'failed' => (int) ($events['failed'] ?? 0)]);
    }

    /** An e-mail with its statistics, which Reach may or may not wrap in `data`; unique contacts. */
    public static function mail(array $entry, array $answer): NewsletterReport
    {
        $statistics = is_array($answer['data'] ?? null) ? $answer['data'] : $answer;
        $numbers = [];
        foreach (['sent' => 'total_sent', 'delivered' => 'delivered_count', 'bounced' => 'bounced_count', 'opened' => 'opened_count',
            'clicked' => 'clicked_count', 'unsubscribed' => 'unsubscribed_count'] as $name => $field) $numbers[$name] = (int) ($statistics[$field] ?? 0);
        return new NewsletterReport($entry['uuid'], (string) (($entry['subject'] ?? '') ?: ($entry['title'] ?? '')), $numbers, (string) ($entry['sent_at'] ?? ''));
    }

    /** @return list<array> Entries with a usable id from all pages, up to the limit. */
    private function pages(string $path, array $query): array
    {
        $entries = []; $page = 1;
        do {
            $answer = $this->get($path, [...$query, 'page' => $page, 'per_page' => self::PAGE]);
            $data = $answer['data'] ?? null;
            if (!is_array($data)) throw new NewsletterFailed('Hostinger Reach antwortet in einem unbekannten Format.');
            foreach ($data as $entry) {
                if (is_array($entry) && is_string($entry['uuid'] ?? null) && preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $entry['uuid'])) $entries[$entry['uuid']] = $entry;
            }
            $more = $data !== [] && $page * (int) ($answer['meta']['per_page'] ?? self::PAGE) < (int) ($answer['meta']['total'] ?? 0);
        } while ($more && ++$page <= self::LIMIT && count($entries) < self::LIMIT);
        return array_slice(array_values($entries), 0, self::LIMIT);
    }

    private function get(string $path, array $query): array
    {
        $url = $this->base . '/profiles/' . rawurlencode($this->profile) . $path . ($query === [] ? '' : '?' . http_build_query($query));
        [$status, $answer] = (new ReachHttp($this->token))->send($url);
        if ($status < 200 || $status >= 300 || $answer === null) throw ReachHttp::failure($status, $answer);
        return $answer;
    }
}

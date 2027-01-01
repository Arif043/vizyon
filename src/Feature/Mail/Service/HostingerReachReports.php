<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\{AutomationFlow, NewsletterReport};

/**
 * Hostinger Reach reports: `GET …/profiles/{profile}/automations`, `…/automations/{uuid}/steps`, `…/campaigns?type=automation`,
 * `…/campaigns/{campaign}/statistics` and `GET …/profiles/{profile}/tags`. The steps of an automation name its e-mails.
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

    /** Reads trigger and e-mails of one automation. */
    public function flow(string $automationId): AutomationFlow
    {
        return HostingerReachFlow::read($this->get('/automations/' . rawurlencode($automationId) . '/steps', []));
    }

    /** Reads the e-mails of automations; each needs one further request for its statistics. */
    public function mails(): array
    {
        return array_map(function (array $mail): NewsletterReport {
            $statistics = $this->get('/campaigns/' . rawurlencode($mail['uuid']) . '/statistics', []);
            return self::mail($mail, $statistics);
        }, $this->pages('/campaigns', ['type' => 'automation']));
    }

    /** Reads the tags of the profile; Reach answers with one list and names a tag `value`, `name` is accepted too. */
    public function tags(): array
    {
        $answer = $this->get('/tags', []); $list = $answer['data'] ?? $answer;
        if (!is_array($list) || !array_is_list($list)) throw new NewsletterFailed('Hostinger Reach antwortet in einem unbekannten Format.');
        $tags = [];
        foreach ($list as $tag) {
            $id = is_array($tag) ? ($tag['uuid'] ?? null) : null; $name = is_array($tag) ? (string) ($tag['value'] ?? $tag['name'] ?? '') : '';
            if (is_string($id) && preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $id) && $name !== '') $tags[] = new NewsletterReport($id, $name, []);
        }
        return array_slice($tags, 0, self::LIMIT);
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

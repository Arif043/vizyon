<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Hostinger Reach public API: `POST /api/reach/v1/[profiles/{profile}/]contacts` with a bearer token. */
final class HostingerReach implements ReachGateway
{
    private const BASE = 'https://developers.hostinger.com/api/reach/v1';

    /** @param list<string> $tags UUIDs of existing Reach tags attached to every contact. */
    public function __construct(private string $token, private string $profile = '', private array $tags = []) {}

    /** True when REACH_API_TOKEN is set. */
    public function configured(): bool { return $this->token !== ''; }

    /** Sends the contact; Reach updates an existing address instead of duplicating it. */
    public function subscribe(string $email, string $note): void
    {
        $body = ['email' => $email, 'note' => mb_substr($note, 0, 75)] + ($this->tags !== [] ? ['tag_uuids' => $this->tags] : []);
        $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'content' => json_encode($body),
            'header' => "Authorization: Bearer {$this->token}\r\nContent-Type: application/json\r\nAccept: application/json\r\n"]]);
        $answer = @file_get_contents($this->url(), false, $context);
        $status = self::status(http_get_last_response_headers() ?? []);
        if ($answer === false || $status === 0) throw new ReachFailed('Hostinger Reach ist nicht erreichbar.');
        if ($status >= 200 && $status < 300) return;
        $message = mb_substr((string) (json_decode($answer, true)['message'] ?? "HTTP $status"), 0, 160);
        if ($status === 422) throw new ReachFailed("Reach lehnt die Adresse ab: $message", true);
        throw new ReachFailed("Hostinger Reach antwortet mit $status: $message");
    }

    private function url(): string
    {
        return self::BASE . ($this->profile !== '' ? '/profiles/' . rawurlencode($this->profile) : '') . '/contacts';
    }

    /** Reads the status of the last response; redirects leave several status lines. */
    private static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $line) if (preg_match('~\AHTTP/\S+\s+(\d{3})~', $line, $match)) $status = (int) $match[1];
        return $status;
    }
}

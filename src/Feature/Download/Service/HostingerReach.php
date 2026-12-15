<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Hostinger Reach public API: `POST /api/reach/v1/[profiles/{profile}/]contacts` and `POST …/profiles/{profile}/tags` with a bearer token. */
final class HostingerReach implements ReachGateway
{
    private const BASE = 'https://developers.hostinger.com/api/reach/v1';

    /** @var array<string, string> Tag UUIDs by lower-case name, resolved once per run. */
    private array $known = [];

    /** @param list<string> $tags UUIDs of existing Reach tags attached to every contact; $base is replaceable for tests. */
    public function __construct(private string $token, private string $profile = '', private array $tags = [], private string $base = self::BASE) {}

    /** True when REACH_API_TOKEN is set. */
    public function configured(): bool { return $this->token !== ''; }

    /** True when REACH_PROFILE_UUID is set as well; tags are created per profile. */
    public function tagsAvailable(): bool { return $this->configured() && $this->profile !== ''; }

    /** Sends the contact; Reach updates an existing address instead of duplicating it. */
    public function subscribe(string $email, string $note, array $tags = []): void
    {
        $uuids = array_values(array_unique([...$this->tags, ...$this->resolve($tags)]));
        $body = ['email' => $email, 'note' => mb_substr($note, 0, 75)] + ($uuids !== [] ? ['tag_uuids' => $uuids] : []);
        [$status, $answer] = $this->post($this->path('/contacts'), $body);
        if ($status >= 200 && $status < 300) return;
        if ($status === 422) throw new ReachFailed('Reach lehnt die Adresse ab: ' . self::message($answer, $status), true);
        throw self::failure($status, $answer);
    }

    /** Returns the UUIDs of the named tags; Reach creates missing ones and returns existing ones unchanged. @return list<string> */
    private function resolve(array $names): array
    {
        if ($names === []) return [];
        if ($this->profile === '') throw new ReachFailed('Für Tags pro Download REACH_PROFILE_UUID setzen.');
        $missing = array_values(array_filter($names, fn (string $name) => !isset($this->known[mb_strtolower($name)])));
        if ($missing !== []) {
            [$status, $answer] = $this->post($this->path('/tags'), ['names' => $missing]);
            if ($status < 200 || $status >= 300) throw self::failure($status, $answer);
            foreach (self::items($answer) as $tag) $this->known[mb_strtolower((string) ($tag['value'] ?? $tag['name']))] = (string) $tag['uuid'];
        }
        return array_map(fn (string $name) => $this->known[mb_strtolower($name)]
            ?? throw new ReachFailed("Reach hat den Tag „{$name}“ nicht angelegt."), $names);
    }

    /** Tags from a plain list (Reach's answer), `{data: [...]}` or `{data: {tags: [...]}}`; Reach names a tag `value`, `name` is accepted too. */
    private static function items(?array $answer): array
    {
        $list = $answer['data']['tags'] ?? $answer['data'] ?? $answer['tags'] ?? $answer ?? [];
        return array_values(array_filter(is_array($list) ? $list : [], static fn ($tag) => is_array($tag) && isset($tag['uuid']) && (isset($tag['value']) || isset($tag['name']))));
    }

    /** @return array{int, ?array} Status (0 when unreachable) and decoded answer. */
    private function post(string $url, array $body): array
    {
        $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'content' => json_encode($body),
            'header' => "Authorization: Bearer {$this->token}\r\nContent-Type: application/json\r\nAccept: application/json\r\n"]]);
        $answer = @file_get_contents($url, false, $context);
        if ($answer === false) return [0, null];
        $decoded = json_decode($answer, true);
        return [self::status(http_get_last_response_headers() ?? []), is_array($decoded) ? $decoded : null];
    }

    private function path(string $resource): string
    {
        return $this->base . ($this->profile !== '' ? '/profiles/' . rawurlencode($this->profile) : '') . $resource;
    }

    private static function failure(int $status, ?array $answer): ReachFailed
    {
        return new ReachFailed($status === 0 ? 'Hostinger Reach ist nicht erreichbar.' : "Hostinger Reach antwortet mit $status: " . self::message($answer, $status));
    }

    private static function message(?array $answer, int $status): string
    {
        return mb_substr((string) ($answer['message'] ?? "HTTP $status"), 0, 160);
    }

    /** Reads the status of the last response; redirects leave several status lines. */
    private static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $line) if (preg_match('~\AHTTP/\S+\s+(\d{3})~', $line, $match)) $status = (int) $match[1];
        return $status;
    }
}

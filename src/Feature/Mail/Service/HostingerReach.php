<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

/** Hostinger Reach public API: `POST /api/reach/v1/[profiles/{profile}/]contacts` and `POST …/profiles/{profile}/tags` with a bearer token. */
final class HostingerReach implements NewsletterGateway
{
    /** @var array<string, string> Tag UUIDs by lower-case name, resolved once per run. */
    private array $known = [];

    /** @param list<string> $tags UUIDs of existing Reach tags attached to every contact; $base is replaceable for tests. */
    public function __construct(private string $token, private string $profile = '', private array $tags = [], private string $base = ReachHttp::BASE) {}

    /** Returns "Hostinger Reach". */
    public function name(): string { return 'Hostinger Reach'; }

    /** True when REACH_API_TOKEN is set. */
    public function configured(): bool { return $this->token !== ''; }

    /** True when REACH_PROFILE_UUID is set as well; tags are created per profile. */
    public function tagsAvailable(): bool { return $this->configured() && $this->profile !== ''; }

    /** Sends the contact; Reach updates an existing address instead of duplicating it. */
    public function subscribe(string $email, string $note, array $tags = []): void
    {
        $uuids = array_values(array_unique([...$this->tags, ...$this->resolve($tags)]));
        $body = ['email' => $email, 'note' => mb_substr($note, 0, 75)] + ($uuids !== [] ? ['tag_uuids' => $uuids] : []);
        [$status, $answer] = (new ReachHttp($this->token))->send($this->path('/contacts'), $body);
        if ($status >= 200 && $status < 300) return;
        if ($status === 422) throw new NewsletterFailed('Reach lehnt die Adresse ab: ' . ReachHttp::message($answer, $status), true);
        throw ReachHttp::failure($status, $answer);
    }

    /** Returns the UUIDs of the named tags; Reach creates missing ones and returns existing ones unchanged. @return list<string> */
    private function resolve(array $names): array
    {
        if ($names === []) return [];
        if ($this->profile === '') throw new NewsletterFailed('Für Tags pro Download REACH_PROFILE_UUID setzen.');
        $missing = array_values(array_filter($names, fn (string $name) => !isset($this->known[mb_strtolower($name)])));
        if ($missing !== []) {
            [$status, $answer] = (new ReachHttp($this->token))->send($this->path('/tags'), ['names' => $missing]);
            if ($status < 200 || $status >= 300) throw ReachHttp::failure($status, $answer);
            foreach (self::items($answer) as $tag) $this->known[mb_strtolower((string) ($tag['value'] ?? $tag['name']))] = (string) $tag['uuid'];
        }
        return array_map(fn (string $name) => $this->known[mb_strtolower($name)]
            ?? throw new NewsletterFailed("Reach hat den Tag „{$name}“ nicht angelegt."), $names);
    }

    /** Tags from a plain list (Reach's answer), `{data: [...]}` or `{data: {tags: [...]}}`; Reach names a tag `value`, `name` is accepted too. */
    private static function items(?array $answer): array
    {
        $list = $answer['data']['tags'] ?? $answer['data'] ?? $answer['tags'] ?? $answer ?? [];
        return array_values(array_filter(is_array($list) ? $list : [], static fn ($tag) => is_array($tag) && isset($tag['uuid']) && (isset($tag['value']) || isset($tag['name']))));
    }

    private function path(string $resource): string
    {
        return $this->base . ($this->profile !== '' ? '/profiles/' . rawurlencode($this->profile) : '') . $resource;
    }
}

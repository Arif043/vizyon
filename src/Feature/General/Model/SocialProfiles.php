<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated ordered social links with per-profile website visibility, independent of SEO metadata. */
final readonly class SocialProfiles
{
    private function __construct(public array $values, public array $providedIds) {}

    /** Validates a complete list and assigns opaque IDs to new rows. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || array_keys($input) !== ['profiles'] || !is_array($input['profiles'])
            || !array_is_list($input['profiles']) || count($input['profiles']) > 20) self::invalid('profiles', 'Bitte höchstens 20 Profile als Liste angeben.');
        $values = $ids = [];
        foreach ($input['profiles'] as $index => $row) {
            $value = self::row($row, $index);
            if (isset($row['id'])) $ids[] = $value['id'];
            $values[] = $value;
        }
        if (count(array_unique($ids)) !== count($ids)) self::invalid('profiles', 'Profil-IDs dürfen nicht mehrfach vorkommen.');
        return new self($values, $ids);
    }

    private static function row(mixed $row, int $index): array
    {
        if (!is_array($row) || array_diff(array_keys($row), ['id', 'label', 'url', 'visible'])) self::invalid('profiles', 'Bitte gültige Profilfelder angeben.');
        $id = $row['id'] ?? null;
        if ($id !== null && (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id))) self::invalid('profiles', 'Die Profil-ID ist ungültig.');
        $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
        if (!preg_match('/\A[^\p{C}<>]{1,100}\z/u', $label)) self::invalid("profiles.$index.label", 'Bitte einen Namen mit 1–100 Zeichen eingeben.');
        $url = is_string($row['url'] ?? null) ? trim($row['url']) : '';
        self::url($url, $index);
        $visible = $row['visible'] ?? true; // omitted keeps older clients showing every profile
        if (!is_bool($visible)) self::invalid("profiles.$index.visible", 'Bitte die Sichtbarkeit als Ja/Nein angeben.');
        return ['id' => $id ?? bin2hex(random_bytes(16)), 'label' => $label, 'url' => $url, 'visible' => $visible];
    }

    private static function url(string $url, int $index): void
    {
        $parts = parse_url($url);
        if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f<>]|%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $url)) {
            self::invalid("profiles.$index.url", 'Bitte eine vollständige HTTPS-URL ohne Zugangsdaten eingeben (maximal 2048 Zeichen).');
        }
    }

    private static function invalid(string $field, string $message): never
    {
        throw new ApiException(422, 'invalid_social_profiles', 'Bitte die Social-Media-Profile prüfen.', [$field => $message]);
    }
}

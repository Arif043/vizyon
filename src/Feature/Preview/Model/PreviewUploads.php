<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Model;

use Vizyon\Shared\Http\ApiException;

/**
 * Maps the upload tokens of an editor payload (f0, f1, …) to blob: URLs the editor's own tab created.
 * Files never leave the browser; a blob URL only resolves in documents of the same origin.
 */
final readonly class PreviewUploads
{
    private const URL = '~\Ablob:https?://[A-Za-z0-9.\-\[\]:]{1,255}/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z~';

    /** @param array<string, string> $urls */
    private function __construct(private array $urls) {}

    /** Rejects anything but a bounded map of upload tokens to well-formed blob URLs. */
    public static function fromInput(mixed $input): self
    {
        $input ??= [];
        if (!is_array($input) || count($input) > 20) self::fail();
        foreach ($input as $token => $url) {
            if (!is_string($token) || !preg_match('/\Af[0-9]{1,2}\z/', $token) || !is_string($url) || !preg_match(self::URL, $url)) self::fail();
        }
        return new self($input);
    }

    /** Returns the browser-local address of one pending file, or null when the token is unknown. */
    public function url(string $token): ?string { return $this->urls[$token] ?? null; }

    private static function fail(): never
    {
        throw new ApiException(422, 'invalid_preview', 'Die ausgewählten Dateien konnten nicht für die Vorschau vorbereitet werden. Bitte erneut versuchen.');
    }
}

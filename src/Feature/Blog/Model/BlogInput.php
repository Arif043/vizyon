<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Shared\Http\ApiException;

/** Only editor content is fixed; additional input belongs to the configured elements map. */
final readonly class BlogInput
{
    private function __construct(public int $version, public string $body, public ?array $bodyDelta, public array $elements) {}
    /** Rejects unknown fields; deletion still requires version and config tokens. */
    public static function fromInput(mixed $body, string $hash, bool $delete = false): self
    {
        if (!is_array($body) || array_diff(array_keys($body), $delete ? ['version', 'schemaHash'] : ['version', 'schemaHash', 'elements', 'body', 'bodyDelta'])
            || !is_int($body['version'] ?? null) || $body['version'] < 0 || !is_string($body['schemaHash'] ?? null)
            || !is_array($body['elements'] ?? [])) throw new ApiException(422, 'invalid_blog', 'Ungültige Beitragsdaten.');
        if ($body['schemaHash'] !== $hash) throw new ApiException(409, 'blog_config_changed', 'Die Config wurde geändert. Bitte den Blog neu laden.');
        if (strlen(json_encode($body['elements'] ?? [], JSON_THROW_ON_ERROR)) > 8388608) throw new ApiException(422, 'invalid_blog', 'Zusätzliche Elemente dürfen maximal 8 MiB umfassen.');
        $delta = !$delete && isset($body['bodyDelta']) ? RichText::validate($body['bodyDelta']) : null;
        $text = $delete ? '' : ($delta !== null ? RichText::text($delta) : ($body['body'] ?? ''));
        if (!is_string($text) || strlen($text) > 400000 || !preg_match('//u', $text)
            || ($delta === null && preg_match('/[<>\x00-\x08\x0B-\x1F\x7F]/u', $text)) || preg_match_all('/./us', $text) > 100000) {
            throw new ApiException(422, 'invalid_blog', 'Bitte den Beitragstext prüfen.', ['body' => 'Bitte gültigen Text mit maximal 100.000 Zeichen eingeben.']);
        }
        return new self($body['version'], $text, $delta, $body['elements'] ?? []);
    }
    /** The same input with its body images resolved to stored media. */
    public function withDelta(?array $delta): self { return new self($this->version, $this->body, $delta, $this->elements); }
}

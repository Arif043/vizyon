<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates bounded plain text and concurrency/configuration tokens before writes. */
final readonly class BlogInput
{
    private function __construct(public int $version, public string $title, public string $excerpt, public string $body) {}
    /** Rejects unknown fields; deletion still requires version and config tokens. */
    public static function fromInput(mixed $body, string $hash, bool $delete = false): self
    {
        if (!is_array($body) || array_diff(array_keys($body), $delete ? ['version', 'schemaHash'] : ['version', 'schemaHash', 'title', 'excerpt', 'body'])
            || !is_int($body['version'] ?? null) || $body['version'] < 0) throw new ApiException(422, 'invalid_blog', 'Ungültige Beitragsdaten.');
        if (($body['schemaHash'] ?? null) !== $hash) throw new ApiException(409, 'blog_config_changed', 'Die Config wurde geändert. Bitte den Blog neu laden.');
        $values = []; $errors = [];
        foreach (['title' => 200, 'excerpt' => 500, 'body' => 100000] as $field => $limit) {
            $text = $delete ? '' : ($body[$field] ?? '');
            if (!is_string($text) || strlen($text) > $limit * 4 || !preg_match('//u', $text)
                || preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $text)
                || preg_match_all('/./us', $text) > $limit) $errors[$field] = "Bitte Klartext ohne HTML mit maximal {$limit} Zeichen eingeben.";
            $values[$field] = is_string($text) ? trim($text) : '';
        }
        if (!$delete && $values['title'] === '') $errors['title'] = 'Bitte einen Beitragstitel eingeben.';
        if ($errors) throw new ApiException(422, 'invalid_blog', 'Bitte die markierten Beitragsfelder prüfen.', $errors);
        return new self($body['version'], $values['title'], $values['excerpt'], $values['body']);
    }
}

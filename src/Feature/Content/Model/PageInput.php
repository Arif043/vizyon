<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates the first metadata editor against its current page definition. */
final readonly class PageInput
{
    private function __construct(public string $title, public array $seo, public int $version) {}

    /** Rejects stale config and arbitrary fields; required values may remain empty in drafts. */
    public static function fromInput(mixed $body, array $definition, string $hash): self
    {
        if (!is_array($body) || array_diff(array_keys($body), ['title', 'seo', 'version', 'schemaHash'])
            || !is_int($body['version'] ?? null) || $body['version'] < 0 || !is_array($body['seo'] ?? null)
            || strlen(json_encode($body, JSON_THROW_ON_ERROR)) > 8388608) {
            throw new ApiException(422, 'invalid_page', 'Bitte gültige Seitendaten und die geladene Version mitsenden.');
        }
        if (($body['schemaHash'] ?? null) !== $hash) throw new ApiException(409, 'content_config_changed', 'Die Inhaltskonfiguration wurde geändert. Bitte die Seite neu laden; deine Eingaben bleiben bis dahin erhalten.');
        $errors = [];
        $title = isset($definition['title']) ? ContentText::value($body['title'] ?? '', $definition['title'], 'title', $errors) : '';
        if (!isset($definition['title']) && ($body['title'] ?? '') !== '') $errors['title'] = 'Der Seitentitel ist in der Config nicht editierbar.';
        $seo = self::seo($body['seo'], $definition['seo']['elements'] ?? [], $errors);
        if (isset($definition['title'])) foreach (ElementCompleteness::errors(['title' => $definition['title']], ['title' => $title]) as $message) $errors['title'] = $message;
        foreach (ElementCompleteness::errors(array_filter($definition['seo']['elements'] ?? [], static fn (array $field) => $field['type'] === 'text'), $seo) as $path => $message) $errors['seo.' . substr($path, 9)] = $message;
        if ($errors) throw new ApiException(422, 'invalid_page', 'Bitte die markierten Felder korrigieren. Es wurde nichts gespeichert.', $errors);
        return new self($title, $seo, $body['version']);
    }

    private static function seo(array $input, array $definitions, array &$errors): array
    {
        $result = [];
        foreach ($input as $key => $value) {
            if (!isset($definitions[$key]) || ($definitions[$key]['type'] ?? null) !== 'text') $errors['seo.' . $key] = 'Dieses SEO-Feld ist nicht als bearbeitbares Textfeld konfiguriert.';
        }
        foreach ($definitions as $key => $definition) {
            if ($definition['type'] === 'text') $result[$key] = ContentText::value($input[$key] ?? '', $definition, 'seo.' . $key, $errors);
        }
        return $result;
    }
}

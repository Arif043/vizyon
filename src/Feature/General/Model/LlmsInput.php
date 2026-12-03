<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates the editable Markdown document before it can become public. */
final readonly class LlmsInput
{
    private function __construct(public ?string $content) {}

    /** Blank input withdraws the file. Nonempty input starts with a Markdown H1. */
    public static function fromInput(mixed $input): self
    {
        $content = is_array($input) ? ($input['content'] ?? null) : null;
        if (!is_string($content) || strlen($content) > 65535 || preg_match('//u', $content) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $content)) {
            self::invalid('Bitte gültigen UTF-8-Text mit maximal 65.535 Bytes eingeben.');
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if (trim($content) === '') return new self(null);
        if (!preg_match('/\A(?:\x{FEFF})? {0,3}#[ \t]+\S/u', $content)) {
            self::invalid('Beginne mit einer Markdown-Überschrift der ersten Ebene, zum Beispiel „# Meine Website“.');
        }
        $content = rtrim($content, "\n") . "\n";
        if (strlen($content) > 65535) self::invalid('Der Inhalt darf einschließlich Zeilenende maximal 65.535 Bytes enthalten.');
        return new self($content);
    }

    private static function invalid(string $message): never
    {
        throw new ApiException(422, 'invalid_llms', $message, ['content' => $message]);
    }
}

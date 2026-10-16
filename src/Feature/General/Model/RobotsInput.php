<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates UTF-8 crawler text without restricting crawler-specific extensions. */
final readonly class RobotsInput
{
    /** Null restores generated defaults; empty text deliberately permits crawling. */
    private function __construct(public ?string $content) {}

    /** Rejects oversized/binary input and normalizes line endings before persistence. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || !array_key_exists('content', $input)) self::invalid('Bitte den Inhalt der robots.txt mitsenden.');
        $content = $input['content'];
        if ($content === null) return new self(null);
        if (!is_string($content) || strlen($content) > 65535 || preg_match('//u', $content) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $content)) {
            self::invalid('Bitte gültigen UTF-8-Text ohne Steuerzeichen mit maximal 65.535 Bytes eingeben.');
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $content = $content === '' ? '' : rtrim($content, "\n") . "\n";
        if (strlen($content) > 65535) self::invalid('Der Inhalt darf einschließlich Zeilenende maximal 65.535 Bytes enthalten.');
        return new self($content);
    }

    /** Associates validation failures with the editable textarea. */
    private static function invalid(string $message): never
    {
        throw new ApiException(422, 'invalid_robots', $message, ['content' => $message]);
    }
}

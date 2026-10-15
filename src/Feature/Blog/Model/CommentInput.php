<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Feature\Content\Model\ContentText;
use Vizyon\Shared\Http\ApiException;

/** Bounded visitor input with a retry identity, never markup or account credentials. */
final readonly class CommentInput
{
    private function __construct(public string $authorName, public string $body, public string $requestId) {}
    /** Reports exact field errors while preserving the submitted draft. */
    public static function fromInput(mixed $body): self
    {
        if (!is_array($body) || array_diff(array_keys($body), ['authorName', 'body', 'requestId'])) throw new ApiException(422, 'invalid_comment', 'Ungültige Kommentardaten.');
        if (is_string($body['body'] ?? null) && strlen($body['body']) > 20000) throw new ApiException(422, 'invalid_comment', 'Bitte den Kommentar kürzen.', ['body' => 'Maximal 5.000 Zeichen erlaubt.']);
        if (is_string($body['authorName'] ?? null) && strlen($body['authorName']) > 400) throw new ApiException(422, 'invalid_comment', 'Bitte den Namen kürzen.', ['authorName' => 'Maximal 100 Zeichen erlaubt.']);
        $errors = [];
        $name = ContentText::value($body['authorName'] ?? '', ['validation' => ['minLength' => 2, 'maxLength' => 100]], 'authorName', $errors);
        $text = ContentText::value($body['body'] ?? '', ['multiline' => true, 'validation' => ['maxLength' => 5000]], 'body', $errors);
        if ($name === '') $errors['authorName'] = 'Bitte deinen Namen eingeben.';
        if ($text === '') $errors['body'] = 'Bitte einen Kommentar eingeben.';
        if (!is_string($body['requestId'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/', $body['requestId'])) $errors['requestId'] = 'Die Anfragekennung fehlt. Bitte die Seite neu laden.';
        if ($errors) throw new ApiException(422, 'invalid_comment', 'Bitte die markierten Felder korrigieren.', $errors);
        return new self($name, $text, $body['requestId']);
    }
}

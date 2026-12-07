<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Shared\Http\ApiException;

/** Validates a visitor's download request: address, required privacy consent, optional newsletter consent. */
final class RequestInput
{
    /** Returns email, newsletter, requestId and bot (true when the hidden field was filled). */
    public static function read(mixed $input, bool $newsletterOffered): array
    {
        if (!is_array($input)) throw new ApiException(422, 'invalid_download_request', 'Die Angaben konnten nicht gelesen werden.');
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $errors = [];
        if (!MailMessage::isAddress($email)) $errors['email'] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        if (($input['consent'] ?? null) !== true) $errors['consent'] = 'Bitte den Hinweis zur Datenverarbeitung bestätigen.';
        $newsletter = ($input['newsletter'] ?? false) === true && $newsletterOffered;
        $requestId = $input['requestId'] ?? null;
        if ($requestId !== null && (!is_string($requestId) || !preg_match('/\A[a-f0-9]{32}\z/', $requestId))) $errors['requestId'] = 'Ungültige Anfragekennung.';
        if ($errors) throw new ApiException(422, 'invalid_download_request', 'Bitte die markierten Felder prüfen.', $errors);
        return ['email' => $email, 'newsletter' => $newsletter, 'requestId' => $requestId, 'bot' => ($input['website'] ?? '') !== ''];
    }
}

<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Shared\Http\ApiException;

/** Validates a visitor's download request: address, privacy consent and the newsletter consent (optional, or required for a newsletter exchange). */
final class RequestInput
{
    /** Returns email, newsletter, requestId, origin (LeadOrigin) and bot (true when the hidden field was filled). */
    public static function read(mixed $input, bool $newsletterOffered, bool $exchange = false, bool $signUp = false): array
    {
        if (!is_array($input)) throw new ApiException(422, 'invalid_download_request', 'Die Angaben konnten nicht gelesen werden.');
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $errors = [];
        if (!MailMessage::isAddress($email)) $errors['email'] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        $newsletter = ($input['newsletter'] ?? false) === true && $newsletterOffered;
        if ($exchange && !$newsletter) $errors['newsletter'] = 'Bitte die Newsletter-Anmeldung bestätigen.' . ($signUp ? '' : ' Der Download ist das Dankeschön dafür.');
        if (!$exchange && ($input['consent'] ?? null) !== true) $errors['consent'] = 'Bitte den Hinweis zur Datenverarbeitung bestätigen.';
        $requestId = $input['requestId'] ?? null;
        if ($requestId !== null && (!is_string($requestId) || !preg_match('/\A[a-f0-9]{32}\z/', $requestId))) $errors['requestId'] = 'Ungültige Anfragekennung.';
        if ($errors) throw new ApiException(422, 'invalid_download_request', 'Bitte die markierten Felder prüfen.', $errors);
        return ['email' => $email, 'newsletter' => $newsletter, 'requestId' => $requestId, 'bot' => ($input['website'] ?? '') !== '', 'origin' => LeadOrigin::read($input['origin'] ?? null)];
    }
}

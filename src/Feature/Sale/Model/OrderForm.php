<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use Vizyon\Feature\Funnel\Model\FunnelGraphInput;
use Vizyon\Feature\Mail\Model\MailMessage;

/** The order form of a buyer: contact, the checkboxes and where they came from. */
final class OrderForm
{
    /** @return array{values: array, errors: array<string, string>} */
    public static function read(array $input, bool $waiver): array
    {
        $text = static fn (string $key, int $most): string => FunnelGraphInput::line($input[$key] ?? '', $most);
        $values = ['name' => $text('name', 100), 'email' => mb_strtolower($text('email', 254)), 'bump' => isset($input['bump']),
            'newsletter' => isset($input['newsletter']), 'waiver' => isset($input['waiver']), 'bot' => $text('website', 100) !== '',
            'origin' => ['source' => $text('utm_source', 60), 'campaign' => $text('utm_campaign', 80), 'entryPath' => $text('entry', 200), 'hook' => $text('h', 8)]];
        $errors = [];
        if ($values['name'] === '') $errors['name'] = 'Bitte deinen Namen eintragen.';
        if (!MailMessage::isAddress($values['email'])) $errors['email'] = 'Bitte eine gültige E-Mail-Adresse eintragen.';
        if ($waiver && !$values['waiver']) $errors['waiver'] = 'Bitte bestätige diesen Punkt, um zu bestellen.';
        return ['values' => $values, 'errors' => $errors];
    }
}

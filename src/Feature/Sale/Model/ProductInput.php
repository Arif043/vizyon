<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use Vizyon\Feature\Funnel\Model\FunnelGraphInput;
use Vizyon\Shared\Http\ApiException;

/** Validates a product of the dashboard; the price arrives in euros. */
final class ProductInput
{
    public static function read(mixed $input): array
    {
        $input = is_array($input) ? $input : []; $errors = [];
        $values = ['name' => FunnelGraphInput::line($input['name'] ?? '', 120), 'taxNote' => FunnelGraphInput::line($input['taxNote'] ?? '', 160),
            'description' => mb_substr(trim(str_replace("\r\n", "\n", is_string($input['description'] ?? null) ? $input['description'] : '')), 0, 1000),
            'fileFunnel' => is_string($input['fileFunnel'] ?? null) && preg_match('/\A[a-f0-9]{32}\z/', $input['fileFunnel']) ? $input['fileFunnel'] : ''];
        if ($values['name'] === '') $errors['name'] = 'Bitte einen Namen eintragen.';
        if ($values['taxNote'] === '') $errors['taxNote'] = 'Bitte den Steuerhinweis eintragen, z. B. „inkl. 19 % MwSt.“.';
        $price = is_string($input['price'] ?? null) ? str_replace(',', '.', trim($input['price'])) : ($input['price'] ?? null);
        if (!is_numeric($price) || $price < 0.5 || $price > 100000) $errors['price'] = 'Bitte einen Preis von 0,50 bis 100.000 Euro eingeben.';
        if ($errors !== []) throw new ApiException(422, 'invalid_product', 'Bitte die markierten Felder prüfen.', $errors);
        return [...$values, 'cents' => (int) round((float) $price * 100)];
    }
}

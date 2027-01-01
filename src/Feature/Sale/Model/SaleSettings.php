<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use Vizyon\Feature\Funnel\Model\FunnelGraphInput;

/**
 * The steps of a sales funnel: products of order, order bump, upsell and downsell, the texts of their pages and the
 * mandatory fields of the order form. Errors are noted under "sale.*".
 */
final class SaleSettings
{
    private const PRODUCTS = ['product', 'bumpProduct', 'upsellProduct', 'downsellProduct'];
    /** key => [longest length, multiline] */
    private const TEXTS = ['salesHeading' => [160, false], 'salesText' => [5000, true], 'bumpText' => [300, true], 'upsellHeading' => [160, false],
        'upsellText' => [3000, true], 'downsellHeading' => [160, false], 'downsellText' => [3000, true], 'thanksText' => [1000, true],
        'orderButton' => [80, false], 'waiverText' => [600, true]];
    private const LINKS = ['termsUrl', 'revocationUrl', 'privacyUrl'];

    /** Settings of a new sales funnel. */
    public static function defaults(): array
    {
        return [...array_fill_keys(self::PRODUCTS, 0), ...array_fill_keys(array_keys(self::TEXTS), ''), ...array_fill_keys(self::LINKS, ''),
            'salesHeading' => 'Dein nächster Schritt', 'upsellHeading' => 'Noch ein Angebot für dich', 'downsellHeading' => 'Vielleicht passt das besser',
            'thanksText' => 'Vielen Dank für deinen Kauf.', 'orderButton' => 'Zahlungspflichtig bestellen'];
    }

    /** Validates what the dashboard sends and returns the stored form. @param list<int> $products existing product ids */
    public static function read(mixed $input, array $products, array &$errors): array
    {
        $input = is_array($input) ? $input : []; $settings = [];
        foreach (self::PRODUCTS as $key) {
            $settings[$key] = is_numeric($input[$key] ?? 0) ? (int) ($input[$key] ?? 0) : 0;
            if ($settings[$key] !== 0 && !in_array($settings[$key], $products, true)) $errors["sale.$key"] = 'Dieses Produkt gibt es nicht mehr.';
        }
        foreach (self::TEXTS as $key => [$most, $multiline]) {
            $text = trim(str_replace("\r\n", "\n", is_string($input[$key] ?? null) ? $input[$key] : ''));
            if (!$multiline) $text = FunnelGraphInput::line($text, $most + 1);
            if (mb_strlen($text) > $most) $errors["sale.$key"] = "Höchstens {$most} Zeichen.";
            $settings[$key] = $text;
        }
        if ($settings['orderButton'] === '') $settings['orderButton'] = 'Zahlungspflichtig bestellen';
        foreach (self::LINKS as $key) $settings[$key] = self::link($input[$key] ?? '', "sale.$key", $errors);
        return $settings;
    }

    private static function link(mixed $value, string $key, array &$errors): string
    {
        $url = is_string($value) ? trim($value) : '';
        if ($url !== '' && (strlen($url) > 300 || !preg_match('~\A(https?://|/(?!/))[^\s"<>]*\z~', $url))) {
            $errors[$key] = 'Bitte eine Adresse eingeben, die mit https:// oder / beginnt.';
            return '';
        }
        return $url;
    }
}

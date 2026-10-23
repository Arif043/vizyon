<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Model;

use Vizyon\Feature\Content\Model\ElementValue;
use Vizyon\Shared\Http\ApiException;

/** Separates operational campaign settings from config-defined content. */
final class CampaignInput
{
    /** Checks untrusted identifiers, scope, UTC dates and bounded operational values. */
    public static function read(mixed $input, array $pages): array
    {
        if (!is_array($input) || array_diff(array_keys($input), ['version', 'schemaHash', 'template', 'name', 'pageKeys', 'startsAt', 'endsAt', 'priority', 'delay', 'elements'])
            || !is_array($input['elements'] ?? null) || !is_string($input['template'] ?? null)) self::fail('template', 'Bitte eine Popup-Vorlage und gültige Inhalte auswählen.');
        $name = ElementValue::text($input['name'] ?? '', ['validation' => ['maxLength' => 200]], 'name');
        if (trim($name) === '') self::fail('name', 'Bitte einen internen Kampagnennamen eingeben.');
        $keys = $input['pageKeys'] ?? null;
        if (!is_array($keys) || !array_is_list($keys) || count($keys) > 1000) self::fail('pageKeys', 'Bitte gültige Zielseiten auswählen.');
        foreach ($keys as $key) if (!is_string($key) || !isset($pages[$key])) self::fail('pageKeys', 'Mindestens eine Zielseite ist nicht mehr konfiguriert.');
        if (count(array_unique($keys)) !== count($keys)) self::fail('pageKeys', 'Bitte jede Zielseite nur einmal auswählen.');
        foreach (['priority' => 100, 'delay' => 60] as $field => $maximum) if (!is_int($input[$field] ?? null) || $input[$field] < 0 || $input[$field] > $maximum) self::fail($field, "Bitte eine ganze Zahl zwischen 0 und {$maximum} eingeben.");
        $start = CampaignWindow::instant($input['startsAt'] ?? null, 'startsAt'); $end = CampaignWindow::instant($input['endsAt'] ?? null, 'endsAt');
        CampaignWindow::check($start, $end);
        return ['name' => trim($name), 'pageKeys' => $keys, 'startsAt' => $start?->format(DATE_ATOM), 'endsAt' => $end?->format(DATE_ATOM), 'priority' => $input['priority'], 'delay' => $input['delay']];
    }
    /** Protects writes and publication against both content and configuration races. */
    public static function token(mixed $input, ?string $hash, int $version): void
    {
        if (!is_array($input) || !is_int($input['version'] ?? null) || $input['version'] < 0 || !is_string($input['schemaHash'] ?? null)
            || strlen(json_encode($input, JSON_THROW_ON_ERROR)) > 8388608) self::fail('version', 'Bitte die Kampagne neu laden; maximal 8 MiB Daten erlaubt.');
        if ($input['version'] !== $version || $input['schemaHash'] !== $hash) throw self::conflict();
    }
    /** Exposes a shared actionable concurrency failure. */
    public static function conflict(): ApiException { return new ApiException(409, 'campaign_conflict', 'Kampagne oder Config wurden geändert. Bitte neu laden und Änderungen abgleichen.'); }
    private static function fail(string $field, string $message): never { throw new ApiException(422, 'invalid_campaign', 'Bitte die markierten Kampagnenfelder prüfen.', [$field => $message]); }
}

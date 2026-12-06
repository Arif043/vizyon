<?php
declare(strict_types=1);
$typeNumbers = [
    'duration' => ['Dauer (Minuten)', 5, 480, '5 bis 480 Minuten.'],
    'slotInterval' => ['Raster der Startzeiten (Minuten)', 5, 240, 'Zum Beispiel 15: Termine beginnen um 9:00, 9:15, 9:30 …'],
    'bufferBefore' => ['Puffer davor (Minuten)', 0, 120, 'Freie Zeit vor dem Termin, z. B. zur Vorbereitung.'],
    'bufferAfter' => ['Puffer danach (Minuten)', 0, 120, 'Freie Zeit nach dem Termin, z. B. für Notizen.'],
    'leadMinutes' => ['Vorlaufzeit (Minuten)', 0, 43200, 'Mindestabstand zwischen Buchung und Beginn, z. B. 240 = 4 Stunden.'],
    'windowDays' => ['Buchbar im Voraus (Tage)', 1, 730, 'Wie weit in der Zukunft gebucht werden kann.'],
    'position' => ['Reihenfolge', 0, 999, 'Kleinere Zahlen stehen auf der Website weiter oben.'],
];
?>
<section id="appointment-types" class="appointment-panel" aria-labelledby="appointment-tab-types" hidden>
    <div id="appointment-type-split" class="split" data-view="overview">
        <div class="pane-list">
            <div class="pane-toolbar"><p id="appointment-type-count"></p><a id="appointment-type-new" class="button button-primary" href="#appointments/types/new" data-appointment-link>Terminart anlegen</a></div>
            <p id="appointment-type-empty" class="cms-notice" hidden>Noch keine Terminarten. Lege die erste an, z. B. „Erstgespräch, 30 Minuten“.</p>
            <ul id="appointment-type-list" class="campaign-list" aria-label="Terminarten"></ul>
        </div>
        <div class="pane-detail">
            <p class="pane-placeholder">Wähle links eine Terminart oder lege eine neue an.</p>
            <form id="appointment-type-form" class="campaign-form" novalidate hidden>
                <a class="pane-back" href="#appointments/types" data-appointment-link><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>Alle Terminarten</a>
                <header class="campaign-header"><h2 id="appointment-type-title" tabindex="-1">Neue Terminart</h2></header>
                <fieldset id="appointment-type-texts" class="campaign-section"><legend>Name und Beschreibung</legend><div id="appointment-type-languages" class="appointment-languages"></div></fieldset>
                <fieldset id="appointment-type-settings" class="campaign-section">
                    <legend>Ablauf</legend>
                    <div class="campaign-grid">
                        <?php foreach ($typeNumbers as $field => [$label, $minimum, $maximum, $help]): ?>
                        <div class="campaign-field"><label for="appointment-type-<?= $escape($field) ?>"><?= $escape($label) ?></label><input id="appointment-type-<?= $escape($field) ?>" type="number" inputmode="numeric" min="<?= $minimum ?>" max="<?= $maximum ?>" <?= $field === 'slotInterval' ? 'step="5"' : '' ?> required aria-describedby="appointment-type-<?= $escape($field) ?>-help appointment-type-<?= $escape($field) ?>-error"><p id="appointment-type-<?= $escape($field) ?>-help" class="general-hint"><?= $escape($help) ?></p><p id="appointment-type-<?= $escape($field) ?>-error" class="field-error" hidden></p></div>
                        <?php endforeach; ?>
                        <div class="campaign-field"><label for="appointment-type-location">Ort (optional)</label><input id="appointment-type-location" type="text" maxlength="120" aria-describedby="appointment-type-location-help appointment-type-location-error"><p id="appointment-type-location-help" class="general-hint">Zum Beispiel „Praxis“, „Telefon“ oder „Video“.</p><p id="appointment-type-location-error" class="field-error" hidden></p></div>
                    </div>
                    <label class="campaign-choice"><input id="appointment-type-active" type="checkbox"><span>Aktiv <span class="general-hint">Nur aktive Terminarten können gebucht werden.</span></span></label>
                    <p id="appointment-type-staff" class="general-hint"></p>
                </fieldset>
                <div class="campaign-actions">
                    <button id="appointment-type-save" class="button button-primary" type="submit">Speichern</button>
                    <button id="appointment-type-delete" class="button button-secondary appointment-delete" type="button" hidden>Terminart löschen</button>
                    <p id="appointment-type-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
                </div>
            </form>
        </div>
    </div>
</section>

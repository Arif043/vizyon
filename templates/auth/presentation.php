<?php declare(strict_types=1); ?>
<section id="setup-presentation" class="setup-slide" aria-label="Website einrichten" hidden>
    <p id="setup-loading" class="notice" role="status" hidden>Einstellungen werden geladen …</p>
    <div id="setup-error" class="notice notice-error" role="alert" tabindex="-1" hidden>
        <p id="setup-error-message"></p>
        <button id="setup-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div id="setup-empty" class="notice" hidden>
        <p>Die verfügbaren Sprachen und Formate konnten nicht geladen werden.</p>
        <button id="setup-reload" class="button button-secondary" type="button">Auswahl neu laden</button>
    </div>
    <p id="setup-success" class="notice notice-success" role="status" hidden>Deine Website ist eingerichtet. Das Dashboard wird geöffnet …</p>
    <form id="setup-form" action="<?= $escape($basePath) ?>/api/v1/admin/general/initialize" method="post" hidden>
        <fieldset id="setup-fields">
            <legend class="sr-only">Sprache und Zeitangaben</legend>
            <div class="field">
                <label for="setup-language">Standardsprache der Website</label>
                <select id="setup-language" name="language" aria-describedby="setup-language-hint setup-language-error" required></select>
                <p id="setup-language-hint" class="field-hint">Weitere Sprachen kannst du später unter „Allgemein“ hinzufügen.</p>
                <p id="setup-language-error" class="field-error" hidden></p>
            </div>
            <div class="field">
                <label for="setup-timezone">Zeitzone</label>
                <select id="setup-timezone" name="timezone" aria-describedby="setup-timezone-hint setup-timezone-error" required></select>
                <p id="setup-timezone-hint" class="field-hint">Bestimmt die Zeitdarstellung deiner Website, nicht die Systemuhr.</p>
                <p id="setup-timezone-error" class="field-error" hidden></p>
            </div>
            <div class="setup-format-fields">
                <div class="field">
                    <label for="setup-dateFormat">Datumsformat</label>
                    <select id="setup-dateFormat" name="dateFormat" aria-describedby="setup-dateFormat-error" required></select>
                    <p id="setup-dateFormat-error" class="field-error" hidden></p>
                </div>
                <div class="field">
                    <label for="setup-timeFormat">Uhrzeitformat</label>
                    <select id="setup-timeFormat" name="timeFormat" aria-describedby="setup-timeFormat-error" required></select>
                    <p id="setup-timeFormat-error" class="field-error" hidden></p>
                </div>
            </div>
            <button class="button button-primary" type="submit">Einrichtung abschließen<span aria-hidden="true">→</span></button>
        </fieldset>
        <p class="form-caption">Diese Einstellungen kannst du später unter „Allgemein“ ändern.</p>
    </form>
</section>

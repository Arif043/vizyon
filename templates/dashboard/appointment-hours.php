<?php declare(strict_types=1); ?>
<section id="appointment-hours" class="appointment-panel" aria-labelledby="appointment-tab-hours" hidden>
    <form id="appointment-hours-form" class="campaign-form" novalidate>
        <fieldset id="appointment-week-fields" class="campaign-section">
            <legend>Wochenzeiten</legend>
            <p id="appointment-timezone" class="general-hint"></p>
            <div id="appointment-week" class="appointment-week"></div>
        </fieldset>
        <div class="campaign-actions">
            <button id="appointment-hours-save" class="button button-primary" type="submit">Öffnungszeiten speichern</button>
            <p id="appointment-hours-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
        </div>
    </form>
    <form id="appointment-exception-form" class="campaign-form" novalidate>
        <fieldset id="appointment-exception-fields" class="campaign-section">
            <legend>Ausnahmen</legend>
            <p class="general-hint">Feiertage, Betriebsurlaub oder zusätzliche Zeiten an einzelnen Tagen. Sie gelten für alle Mitarbeiter.</p>
            <p id="appointment-exceptions-empty" class="cms-notice" hidden>Noch keine Ausnahmen.</p>
            <ul id="appointment-exceptions" class="appointment-entries" aria-label="Ausnahmen"></ul>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="appointment-exception-date">Datum</label><input id="appointment-exception-date" type="date" required aria-describedby="appointment-exception-date-error"><p id="appointment-exception-date-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="appointment-exception-kind">Art</label><select id="appointment-exception-kind" aria-describedby="appointment-exception-kind-error"><option value="day">Ganztägig geschlossen</option><option value="closed">Zeitraum geschlossen</option><option value="open">Zusätzlich geöffnet</option></select><p id="appointment-exception-kind-error" class="field-error" hidden></p></div>
                <div class="campaign-field" id="appointment-exception-times-start"><label for="appointment-exception-start">Von</label><input id="appointment-exception-start" type="time" step="300" aria-describedby="appointment-exception-start-error"><p id="appointment-exception-start-error" class="field-error" hidden></p></div>
                <div class="campaign-field" id="appointment-exception-times-end"><label for="appointment-exception-end">Bis</label><input id="appointment-exception-end" type="time" step="300" aria-describedby="appointment-exception-end-help appointment-exception-end-error"><p id="appointment-exception-end-help" class="general-hint">00:00 bedeutet Mitternacht.</p><p id="appointment-exception-end-error" class="field-error" hidden></p></div>
                <div class="campaign-field campaign-span"><label for="appointment-exception-note">Notiz (optional)</label><input id="appointment-exception-note" type="text" maxlength="120" aria-describedby="appointment-exception-note-error"><p id="appointment-exception-note-error" class="field-error" hidden></p></div>
            </div>
            <div><button id="appointment-exception-add" class="button button-secondary" type="submit">Ausnahme hinzufügen</button></div>
        </fieldset>
    </form>
</section>

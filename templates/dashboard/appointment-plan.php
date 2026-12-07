<?php declare(strict_types=1); ?>
<section id="appointment-plan" class="appointment-panel" aria-labelledby="appointment-tab-plan" hidden>
    <section class="campaign-section appointment-plan-week" aria-labelledby="appointment-plan-title">
        <h3 id="appointment-plan-title">Slots pro Woche</h3>
        <p id="appointment-timezone" class="general-hint"></p>
        <div id="appointment-week" class="appointment-week"></div>
    </section>
    <form id="appointment-slot-form" class="campaign-form" novalidate>
        <fieldset id="appointment-slot-fields" class="campaign-section">
            <legend>Slot hinzufügen</legend>
            <p id="appointment-slot-types" class="cms-notice" hidden>Lege zuerst unter <a href="#appointments/types/new" data-appointment-link>Terminarten</a> eine Terminart an.</p>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="appointment-slot-weekday">Wochentag</label><select id="appointment-slot-weekday" aria-describedby="appointment-slot-weekday-error"></select><p id="appointment-slot-weekday-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="appointment-slot-start">Beginn</label><input id="appointment-slot-start" type="time" step="300" required aria-describedby="appointment-slot-start-error"><p id="appointment-slot-start-error" class="field-error" hidden></p></div>
                <div class="campaign-field campaign-span"><label for="appointment-slot-typeId">Terminart</label><select id="appointment-slot-typeId" aria-describedby="appointment-slot-typeId-help appointment-slot-typeId-error"></select><p id="appointment-slot-typeId-help" class="general-hint">Die Dauer der Terminart bestimmt das Ende. Slots desselben Tages dürfen sich nicht überschneiden.</p><p id="appointment-slot-typeId-error" class="field-error" hidden></p></div>
            </div>
            <div><button id="appointment-slot-add" class="button button-primary" type="submit">Slot hinzufügen</button></div>
        </fieldset>
    </form>
    <form id="appointment-closure-form" class="campaign-form" novalidate>
        <fieldset id="appointment-closure-fields" class="campaign-section">
            <legend>Gesperrte Tage</legend>
            <p class="general-hint">Feiertage oder Urlaub: Sperre einen ganzen Tag oder einen einzelnen Slot. Bereits gebuchte Termine bleiben bestehen; sage sie bei Bedarf unter „Buchungen“ ab.</p>
            <p id="appointment-closures-empty" class="cms-notice" hidden>Keine gesperrten Tage.</p>
            <ul id="appointment-closures" class="appointment-entries" aria-label="Gesperrte Tage"></ul>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="appointment-closure-date">Datum</label><input id="appointment-closure-date" type="date" required aria-describedby="appointment-closure-date-error"><p id="appointment-closure-date-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="appointment-closure-slotId">Gesperrt</label><select id="appointment-closure-slotId" aria-describedby="appointment-closure-slotId-error"><option value="">Ganzer Tag</option></select><p id="appointment-closure-slotId-error" class="field-error" hidden></p></div>
                <div class="campaign-field campaign-span"><label for="appointment-closure-note">Notiz (optional)</label><input id="appointment-closure-note" type="text" maxlength="120" aria-describedby="appointment-closure-note-error"><p id="appointment-closure-note-error" class="field-error" hidden></p></div>
            </div>
            <div><button id="appointment-closure-add" class="button button-secondary" type="submit">Sperren</button></div>
        </fieldset>
    </form>
</section>

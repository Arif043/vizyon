<?php declare(strict_types=1); ?>
<section id="appointment-staff" class="appointment-panel" aria-labelledby="appointment-tab-staff" hidden>
    <div id="appointment-staff-split" class="split" data-view="overview">
        <div class="pane-list">
            <div class="pane-toolbar"><p id="appointment-staff-count"></p><a id="appointment-staff-new" class="button button-primary" href="#appointments/staff/new" data-appointment-link>Mitarbeiter anlegen</a></div>
            <p id="appointment-staff-empty" class="cms-notice" hidden>Noch keine Mitarbeiter. Jeder aktive Mitarbeiter stellt während der Öffnungszeiten einen Platz.</p>
            <ul id="appointment-staff-list" class="campaign-list" aria-label="Mitarbeiter"></ul>
        </div>
        <div class="pane-detail">
            <p class="pane-placeholder">Wähle links einen Mitarbeiter oder lege einen neuen an.</p>
            <form id="appointment-staff-form" class="campaign-form" novalidate hidden>
                <a class="pane-back" href="#appointments/staff" data-appointment-link><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>Alle Mitarbeiter</a>
                <header class="campaign-header"><h2 id="appointment-staff-title" tabindex="-1">Neuer Mitarbeiter</h2></header>
                <fieldset id="appointment-staff-contact" class="campaign-section">
                    <legend>Kontakt</legend>
                    <div class="campaign-grid">
                        <div class="campaign-field"><label for="appointment-staff-name">Name</label><input id="appointment-staff-name" type="text" minlength="2" maxlength="100" required autocomplete="off" aria-describedby="appointment-staff-name-help appointment-staff-name-error"><p id="appointment-staff-name-help" class="general-hint">Steht später in der Buchungsbestätigung.</p><p id="appointment-staff-name-error" class="field-error" hidden></p></div>
                        <div class="campaign-field"><label for="appointment-staff-email">E-Mail</label><input id="appointment-staff-email" type="email" maxlength="254" required autocomplete="off" aria-describedby="appointment-staff-email-help appointment-staff-email-error"><p id="appointment-staff-email-help" class="general-hint">Für Benachrichtigungen über neue Buchungen.</p><p id="appointment-staff-email-error" class="field-error" hidden></p></div>
                        <div class="campaign-field"><label for="appointment-staff-dailyLimit">Höchstens Buchungen pro Tag (optional)</label><input id="appointment-staff-dailyLimit" type="number" inputmode="numeric" min="1" max="100" aria-describedby="appointment-staff-dailyLimit-help appointment-staff-dailyLimit-error"><p id="appointment-staff-dailyLimit-help" class="general-hint">Leer lassen für kein Limit.</p><p id="appointment-staff-dailyLimit-error" class="field-error" hidden></p></div>
                        <div class="campaign-field"><label for="appointment-staff-userId">Benutzerkonto im CMS (optional)</label><select id="appointment-staff-userId" aria-describedby="appointment-staff-userId-help appointment-staff-userId-error"></select><p id="appointment-staff-userId-help" class="general-hint"></p><p id="appointment-staff-userId-error" class="field-error" hidden></p></div>
                    </div>
                    <label class="campaign-choice"><input id="appointment-staff-active" type="checkbox"><span>Aktiv <span class="general-hint">Inaktive Mitarbeiter stellen keinen Platz.</span></span></label>
                </fieldset>
                <fieldset id="appointment-staff-typeIds" class="campaign-section campaign-targets" tabindex="-1" aria-describedby="appointment-staff-typeIds-error">
                    <legend>Bietet an</legend>
                    <div id="appointment-staff-types" class="appointment-checks"></div>
                    <p id="appointment-staff-types-empty" class="general-hint" hidden>Lege zuerst unter „Terminarten“ eine Terminart an.</p>
                    <p id="appointment-staff-typeIds-error" class="field-error" hidden></p>
                </fieldset>
                <div class="campaign-actions">
                    <button id="appointment-staff-save" class="button button-primary" type="submit">Speichern</button>
                    <button id="appointment-staff-delete" class="button button-secondary appointment-delete" type="button" hidden>Mitarbeiter löschen</button>
                    <p id="appointment-staff-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
                </div>
            </form>
            <form id="appointment-absence-form" class="campaign-form" novalidate hidden>
                <fieldset id="appointment-absence-fields" class="campaign-section">
                    <legend>Abwesenheiten</legend>
                    <p class="general-hint">Urlaub, Krankheit oder Termine außer Haus. In dieser Zeit stellt der Mitarbeiter keinen Platz. Vergangene Abwesenheiten werden ausgeblendet.</p>
                    <p id="appointment-absences-empty" class="cms-notice" hidden>Keine anstehenden Abwesenheiten.</p>
                    <ul id="appointment-absences" class="appointment-entries" aria-label="Abwesenheiten"></ul>
                    <label class="campaign-choice"><input id="appointment-absence-allDay" type="checkbox" checked><span>Ganztägig</span></label>
                    <div class="campaign-grid">
                        <div class="campaign-field"><label for="appointment-absence-start">Von</label><input id="appointment-absence-start" type="date" required aria-describedby="appointment-absence-start-error"><p id="appointment-absence-start-error" class="field-error" hidden></p></div>
                        <div class="campaign-field"><label id="appointment-absence-end-label" for="appointment-absence-end">Bis einschließlich</label><input id="appointment-absence-end" type="date" required aria-describedby="appointment-absence-end-error"><p id="appointment-absence-end-error" class="field-error" hidden></p></div>
                        <div class="campaign-field campaign-span"><label for="appointment-absence-note">Notiz (optional)</label><input id="appointment-absence-note" type="text" maxlength="120" aria-describedby="appointment-absence-note-error"><p id="appointment-absence-note-error" class="field-error" hidden></p></div>
                    </div>
                    <div><button id="appointment-absence-add" class="button button-secondary" type="submit">Abwesenheit hinzufügen</button></div>
                </fieldset>
            </form>
            <section id="appointment-feed" class="campaign-form" aria-labelledby="appointment-feed-title" hidden>
                <div class="campaign-section">
                    <h3 id="appointment-feed-title">Kalender-Abo</h3>
                    <p class="general-hint">Die Buchungen dieses Mitarbeiters als Abo in Google Calendar, Outlook oder Apple Kalender. In Google Calendar: „Weitere Kalender“ → „Per URL“ → Adresse einfügen. Google lädt abonnierte Kalender nur alle paar Stunden neu; neue Buchungen kommen sofort per E-Mail.</p>
                    <p id="appointment-feed-origin" class="cms-notice" hidden>Für Kalender-Adressen fehlt <code>WEBSITE_ORIGIN</code> in der <code>.env</code>.</p>
                    <div id="appointment-feed-field" class="campaign-field" hidden>
                        <label for="appointment-feed-url">Geheime Adresse</label>
                        <input id="appointment-feed-url" type="text" readonly aria-describedby="appointment-feed-url-help">
                        <p id="appointment-feed-url-help" class="general-hint">Wer die Adresse kennt, sieht Termine mit Terminart und Namen, aber keine Kontaktdaten. Nicht weitergeben; bei Verdacht eine neue Adresse erstellen.</p>
                    </div>
                    <div class="campaign-actions">
                        <button id="appointment-feed-copy" class="button button-primary" type="button" hidden>Adresse kopieren</button>
                        <button id="appointment-feed-renew" class="button button-secondary" type="button">Adresse erstellen</button>
                        <button id="appointment-feed-delete" class="button button-secondary appointment-delete" type="button" hidden>Abo beenden</button>
                        <p id="appointment-feed-status" class="general-hint" role="status" hidden></p>
                    </div>
                </div>
            </section>
        </div>
    </div>
</section>

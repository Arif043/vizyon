<?php declare(strict_types=1); ?>
<section id="appointment-bookings" class="appointment-panel" aria-labelledby="appointment-tab-bookings" hidden>
    <p id="appointment-mail-warning" class="cms-notice cms-error" hidden></p>
    <div id="appointment-booking-split" class="split" data-view="overview">
        <div class="pane-list">
            <div class="appointment-calendar-bar">
                <div class="appointment-views" role="group" aria-label="Ansicht">
                    <button id="appointment-view-list" class="button button-secondary" type="button" aria-pressed="true" data-booking-view="list">Liste</button>
                    <button id="appointment-view-week" class="button button-secondary" type="button" aria-pressed="false" data-booking-view="week">Woche</button>
                    <button id="appointment-view-month" class="button button-secondary" type="button" aria-pressed="false" data-booking-view="month">Monat</button>
                </div>
                <div id="appointment-booking-nav" class="appointment-period-nav" hidden>
                    <button id="appointment-booking-previous" class="button button-quiet" type="button" aria-label="Zurück"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg></button>
                    <button id="appointment-booking-today" class="button button-quiet" type="button">Heute</button>
                    <button id="appointment-booking-next" class="button button-quiet" type="button" aria-label="Weiter"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg></button>
                    <h3 id="appointment-booking-range" aria-live="polite"></h3>
                </div>
            </div>
            <form id="appointment-booking-filters" class="appointment-filters" novalidate>
                <fieldset id="appointment-booking-filter-fields">
                    <legend class="sr-only">Buchungen filtern</legend>
                    <div class="campaign-field" id="appointment-booking-from-field"><label for="appointment-booking-from">Von</label><input id="appointment-booking-from" type="date" required></div>
                    <div class="campaign-field" id="appointment-booking-to-field"><label for="appointment-booking-to">Bis</label><input id="appointment-booking-to" type="date" required></div>
                    <div class="campaign-field"><label for="appointment-booking-staff">Mitarbeiter</label><select id="appointment-booking-staff"></select></div>
                    <div class="campaign-field"><label for="appointment-booking-type">Terminart</label><select id="appointment-booking-type"></select></div>
                    <div class="campaign-field"><label for="appointment-booking-status">Status</label><select id="appointment-booking-status">
                        <option value="">Alle</option><option value="confirmed">Bestätigt</option><option value="cancelled_by_customer">Vom Besucher abgesagt</option>
                        <option value="cancelled_by_staff">Von uns abgesagt</option><option value="no_show">Nicht erschienen</option>
                    </select></div>
                    <button id="appointment-booking-apply" class="button button-secondary" type="submit">Anzeigen</button>
                </fieldset>
            </form>
            <p id="appointment-booking-count" role="status"></p>
            <p id="appointment-bookings-empty" class="cms-notice" hidden>Keine Buchungen in diesem Zeitraum. Ändere die Filter oder den Zeitraum.</p>
            <div id="appointment-booking-days" class="appointment-days"></div>
            <div id="appointment-booking-calendar" class="appointment-calendar" hidden></div>
        </div>
        <div class="pane-detail">
            <p class="pane-placeholder">Wähle links eine Buchung.</p>
            <div id="appointment-booking-detail" class="campaign-form" hidden>
                <a class="pane-back" href="#appointments/bookings" data-appointment-link><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>Alle Buchungen</a>
                <header class="campaign-header"><h2 id="appointment-booking-title" tabindex="-1"></h2><span id="appointment-booking-state" class="campaign-state"></span></header>
                <dl id="appointment-booking-facts" class="appointment-facts"></dl>
                <section class="campaign-section" aria-labelledby="appointment-booking-actions-title">
                    <h3 id="appointment-booking-actions-title">Aktionen</h3>
                    <p id="appointment-booking-actions-hint" class="general-hint"></p>
                    <div class="campaign-actions">
                        <button id="appointment-booking-cancel" class="button button-secondary appointment-delete" type="button" aria-expanded="false" aria-controls="appointment-booking-cancel-form">Termin absagen</button>
                        <button id="appointment-booking-noShow" class="button button-secondary" type="button">Nicht erschienen</button>
                        <button id="appointment-booking-confirm" class="button button-secondary" type="button">Wieder als erschienen führen</button>
                    </div>
                    <form id="appointment-booking-cancel-form" class="appointment-cancel-form" novalidate hidden>
                        <div class="campaign-field"><label for="appointment-booking-reason">Begründung für den Besucher (optional)</label><textarea id="appointment-booking-reason" rows="3" maxlength="500" aria-describedby="appointment-booking-reason-help appointment-booking-reason-error"></textarea>
                            <p id="appointment-booking-reason-help" class="general-hint">Steht in der Absage-E-Mail. Keine sensiblen Angaben.</p><p id="appointment-booking-reason-error" class="field-error" hidden></p></div>
                        <div class="campaign-actions"><button id="appointment-booking-cancel-send" class="button button-primary" type="submit">Absage senden</button><button id="appointment-booking-cancel-close" class="button button-quiet" type="button">Doch nicht</button></div>
                    </form>
                </section>
                <form id="appointment-booking-assign-form" class="campaign-section" novalidate>
                    <h3>Anderem Mitarbeiter zuweisen</h3>
                    <p id="appointment-booking-assign-empty" class="general-hint" hidden>Zu dieser Zeit ist kein anderer Mitarbeiter frei.</p>
                    <div id="appointment-booking-assign-fields" class="appointment-inline">
                        <div class="campaign-field"><label for="appointment-booking-assignee">Mitarbeiter</label><select id="appointment-booking-assignee"></select></div>
                        <button id="appointment-booking-assign" class="button button-secondary" type="submit">Zuweisen</button>
                    </div>
                </form>
                <form id="appointment-booking-note-form" class="campaign-section" novalidate>
                    <div class="campaign-field"><label for="appointment-booking-note">Interne Notiz</label><textarea id="appointment-booking-note" rows="3" maxlength="2000" aria-describedby="appointment-booking-note-help appointment-booking-note-error"></textarea>
                        <p id="appointment-booking-note-help" class="general-hint">Nur im CMS sichtbar, nie für den Besucher.</p><p id="appointment-booking-note-error" class="field-error" hidden></p></div>
                    <div class="campaign-actions"><button id="appointment-booking-note-save" class="button button-primary" type="submit">Notiz speichern</button><p id="appointment-booking-dirty" class="general-hint" role="status" hidden>Ungespeicherte Notiz.</p></div>
                </form>
            </div>
        </div>
    </div>
</section>

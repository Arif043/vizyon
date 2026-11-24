<?php declare(strict_types=1); ?>
<div id="campaigns" data-split>
    <p id="campaign-loading" class="cms-notice" role="status" hidden>Kampagnen werden geladen …</p>
    <div id="campaign-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="campaign-error-message"></p><ul id="campaign-element-errors"></ul>
        <button id="campaign-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        <button id="campaign-reload" type="button" class="button button-secondary" hidden>Neu laden</button>
    </div>
    <p id="campaign-success" role="status" hidden></p>
    <div id="campaign-split" class="split" data-view="overview">
    <div id="campaign-overview" class="pane-list" hidden>
        <div class="pane-toolbar"><p id="campaign-count"></p><a id="campaign-new" class="button button-primary" href="#popups/new" data-campaign-link>Kampagne anlegen</a></div>
        <p id="campaign-empty" class="cms-notice" hidden>Noch keine Kampagnen. Lege die erste Kampagne an.</p>
        <p id="campaign-unconfigured" class="cms-notice" hidden>Noch keine Popup-Vorlagen konfiguriert. Ergänze „popups“ in config/cms.json; danach kannst du Kampagnen anlegen.</p>
        <ul id="campaign-list" class="campaign-list"></ul>
    </div>
    <div class="pane-detail">
    <p class="pane-placeholder">Wähle links eine Kampagne oder lege eine neue an.</p>
    <form id="campaign-form" class="campaign-form" hidden>
        <a class="pane-back" href="#popups" data-campaign-link><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>Alle Kampagnen</a>
        <header class="campaign-header">
            <div class="campaign-heading"><h2 id="campaign-title" tabindex="-1">Neue Kampagne</h2><span id="campaign-state" class="campaign-state" data-status="new">Neu</span></div>
            <p id="campaign-publication" class="general-hint" role="status"></p>
            <p id="campaign-context" class="general-hint"></p>
        </header>
        <p id="campaign-element-readonly" class="cms-notice" hidden>Nur Administratoren können Kampagnen bearbeiten.</p>
        <fieldset id="campaign-settings" class="campaign-section">
            <legend>Kampagne</legend>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="campaign-name">Interner Name</label><input id="campaign-name" name="name" type="text" maxlength="200" required aria-describedby="campaign-name-help campaign-name-error"><p id="campaign-name-help" class="general-hint">Nur in der Verwaltung sichtbar.</p><p id="campaign-name-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="campaign-template">Popup-Vorlage</label><select id="campaign-template" name="template" required aria-describedby="campaign-template-help campaign-template-error"></select><p id="campaign-template-help" class="general-hint">Bestimmt, welche Inhaltsfelder das Popup hat.</p><p id="campaign-template-error" class="field-error" hidden></p></div>
            </div>
        </fieldset>
        <section class="campaign-section" aria-labelledby="campaign-content-title">
            <h3 id="campaign-content-title">Inhalt</h3>
            <p id="campaign-element-status" class="general-hint" role="status"></p>
            <fieldset id="campaign-element-fields"></fieldset>
        </section>
        <fieldset id="campaign-delivery" class="campaign-section">
            <legend>Ausspielung</legend>
            <fieldset id="campaign-pageKeys" class="campaign-targets" tabindex="-1" aria-describedby="campaign-pageKeys-error">
                <legend>Zielseiten</legend>
                <label class="campaign-choice"><input id="campaign-scope-all" type="radio" name="campaign-scope" value="all" checked><span>Alle Seiten <span class="general-hint">inklusive Blog-Beiträge</span></span></label>
                <label class="campaign-choice"><input id="campaign-scope-some" type="radio" name="campaign-scope" value="some"><span>Nur ausgewählte Seiten <span class="general-hint">inklusive ihrer Blog-Beiträge</span></span></label>
                <div id="campaign-page-options" class="campaign-page-options" hidden></div>
                <p id="campaign-pageKeys-error" class="field-error" hidden></p>
            </fieldset>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="campaign-startsAt">Beginn (UTC)</label><input id="campaign-startsAt" name="startsAt" type="datetime-local" step="1" min="1970-01-01T00:00" max="9998-12-31T23:59:59" aria-describedby="campaign-time-help campaign-startsAt-error"><p id="campaign-startsAt-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="campaign-endsAt">Ende (UTC)</label><input id="campaign-endsAt" name="endsAt" type="datetime-local" step="1" min="1970-01-01T00:00" max="9998-12-31T23:59:59" aria-describedby="campaign-time-help campaign-endsAt-error"><p id="campaign-endsAt-error" class="field-error" hidden></p></div>
                <p id="campaign-time-help" class="general-hint campaign-span">Leer lassen: Beginn sofort, kein Ende. Speichern aktiviert die Kampagne für diesen Zeitraum.</p>
            </div>
            <div class="campaign-grid">
                <div class="campaign-field"><label for="campaign-delay">Verzögerung (Sekunden)</label><input id="campaign-delay" name="delay" type="number" min="0" max="60" value="0" required aria-describedby="campaign-delay-help campaign-delay-error"><p id="campaign-delay-help" class="general-hint">Wartezeit nach dem Seitenaufruf, 0–60.</p><p id="campaign-delay-error" class="field-error" hidden></p></div>
                <div class="campaign-field"><label for="campaign-priority">Priorität</label><input id="campaign-priority" name="priority" type="number" min="0" max="100" value="0" required aria-describedby="campaign-priority-help campaign-priority-error"><p id="campaign-priority-help" class="general-hint">Passen mehrere Kampagnen, gewinnt die höhere Zahl.</p><p id="campaign-priority-error" class="field-error" hidden></p></div>
            </div>
        </fieldset>
        <div class="campaign-actions">
            <button id="campaign-save" class="button button-primary" type="submit">Speichern</button>
            <button id="campaign-preview" type="button" class="button button-secondary" aria-describedby="campaign-preview-status" hidden>Vorschau</button>
            <button id="campaign-publish" class="button button-secondary" type="button" hidden>Aktivieren</button>
            <button id="campaign-unpublish" class="button button-secondary" type="button" hidden>Deaktivieren</button>
            <button id="campaign-delete" class="button button-secondary" type="button" hidden>Kampagne löschen</button>
            <p id="campaign-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
            <p id="campaign-preview-status" class="general-hint preview-status" role="status" hidden></p>
        </div>
    </form>
    </div>
    </div>
</div>

<?php declare(strict_types=1); ?>
<dialog id="visual-editor" class="visual-editor" aria-labelledby="visual-title" aria-describedby="visual-context">
    <div class="visual-small cms-notice">
        <p>Visuelles Bearbeiten braucht einen größeren Bildschirm. Öffne die Verwaltung am Computer oder bearbeite die Abschnitte über die Seitenliste.</p>
        <button id="visual-small-close" type="button" class="button button-secondary">Schließen</button>
    </div>
    <header class="visual-toolbar">
        <div class="visual-heading">
            <h2 id="visual-title">Visuell bearbeiten</h2>
            <p id="visual-context" class="general-hint"></p>
        </div>
        <fieldset class="visual-device">
            <legend class="sr-only">Ansicht</legend>
            <label><input type="radio" name="visual-device" value="desktop" checked><span>Desktop</span></label>
            <label><input type="radio" name="visual-device" value="mobile"><span>Mobil</span></label>
        </fieldset>
        <p id="visual-frame-status" class="general-hint visual-frame-status" role="status"></p>
        <button id="visual-close" type="button" class="button button-secondary">Schließen</button>
    </header>
    <div class="visual-body">
        <div id="visual-stage" class="visual-stage" data-device="desktop">
            <div id="visual-frames" class="visual-frames"></div>
            <p id="visual-loading" class="cms-notice visual-state" role="status"><span class="visual-loading-dot" aria-hidden="true"></span>Seite wird geladen …</p>
            <div id="visual-error" class="cms-notice cms-error visual-state" role="alert" hidden>
                <p id="visual-error-message"></p>
                <button id="visual-retry" type="button" class="button button-secondary">Erneut versuchen</button>
            </div>
        </div>
        <aside class="visual-panel" aria-label="Inhalte bearbeiten">
            <div id="visual-overview">
                <h3 id="visual-panel-title" tabindex="-1">Abschnitte</h3>
                <p class="general-hint">Fahre mit der Maus über die Seite: Bearbeitbare Inhalte werden umrandet. Ein Klick öffnet das Feld hier. Leere Felder findest du über den Abschnitt.</p>
                <p id="visual-unmarked" class="cms-notice" hidden>Auf dieser Seite sind keine Inhalte direkt anklickbar. Das Website-Template liest sie anders aus. Wähle einen Abschnitt aus der Liste.</p>
                <ul id="visual-sections" class="visual-section-list"></ul>
                <p id="visual-sections-empty" class="cms-notice" hidden>Für diese Seite sind keine Abschnitte konfiguriert.</p>
            </div>
            <form id="visual-section" class="visual-section" novalidate hidden>
                <button id="visual-back" type="button" class="button button-secondary visual-back">Alle Abschnitte</button>
                <p id="visual-section-context" class="general-hint visual-section-context"></p>
                <h3 id="visual-section-title" tabindex="-1"></h3>
                <p class="general-hint">Änderungen erscheinen sofort links, nur für dich. Speichern übernimmt den ganzen Abschnitt auf die Website.</p>
                <p id="visual-element-readonly" class="cms-notice" hidden>Deine Gruppe kann die Formulare ansehen, aber nicht bearbeiten.</p>
                <p id="visual-element-status" class="general-hint" role="status"></p>
                <ul id="visual-element-errors" class="field-errors"></ul>
                <fieldset id="visual-element-fields"><legend class="sr-only">Abschnitt bearbeiten</legend></fieldset>
                <footer class="visual-panel-actions">
                    <p id="visual-save-status" class="general-hint" role="status"></p>
                    <button id="visual-element-save" type="submit" class="button button-primary">Abschnitt speichern</button>
                </footer>
            </form>
        </aside>
    </div>
</dialog>

<?php declare(strict_types=1); ?>
<dialog id="api-tokens-dialog" class="seo-dialog preferences-dialog api-tokens-dialog" aria-labelledby="api-tokens-title" aria-describedby="api-tokens-description">
    <header class="seo-header">
        <h2 id="api-tokens-title">API-Zugänge</h2>
    </header>
    <p id="api-tokens-description" class="general-hint">Ein API-Zugang hat immer dieselben Rechte wie der zugehörige Benutzer. Gruppenänderungen gelten auch für vorhandene Tokens.</p>
    <p id="api-tokens-owner" class="api-token-owner"></p>
    <p id="api-tokens-loading" class="cms-notice" role="status" hidden>API-Zugänge werden geladen …</p>
    <div id="api-tokens-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="api-tokens-error-message"></p>
        <button id="api-tokens-retry" type="button" class="button button-secondary">Liste aktualisieren</button>
    </div>
    <section id="api-tokens-issued" class="api-token-issued" aria-labelledby="api-tokens-issued-title" hidden>
        <h3 id="api-tokens-issued-title">Dein API-Zugang ist bereit</h3>
        <p id="api-tokens-secret-hint" class="general-hint">Jetzt sicher aufbewahren. Dieser Token wird nur einmal angezeigt und beim Schließen entfernt.</p>
        <div class="general-field">
            <label for="api-tokens-secret">Einmaliger API-Token</label>
            <textarea id="api-tokens-secret" rows="3" readonly autocomplete="off" spellcheck="false" autocapitalize="off" aria-describedby="api-tokens-secret-hint"></textarea>
        </div>
        <div class="api-token-copy-actions">
            <button id="api-tokens-copy" type="button" class="button button-primary" disabled>Token kopieren</button>
            <p id="api-tokens-copy-status" class="general-hint" role="status" hidden></p>
        </div>
    </section>
    <p id="api-tokens-success" role="status" hidden>API-Zugang widerrufen.</p>
    <div id="api-tokens-content" hidden>
        <details id="api-tokens-create-section" class="api-token-section" open>
        <summary><h3 id="api-tokens-create-title">Neuen Zugang erstellen</h3></summary>
        <form id="api-tokens-form" method="post">
            <fieldset id="api-tokens-fields" class="api-token-fields">
                <legend class="sr-only">API-Zugang erstellen</legend>
                <div class="general-field">
                    <label for="api-tokens-name">Name des Fremdsystems</label>
                    <input id="api-tokens-name" name="name" maxlength="100" autocomplete="off" required aria-describedby="api-tokens-name-error">
                    <p id="api-tokens-name-error" class="field-error" hidden></p>
                </div>
                <div class="general-field">
                    <label for="api-tokens-expiresAt">Gültig bis (UTC)</label>
                    <input id="api-tokens-expiresAt" name="expiresAt" type="date" required aria-describedby="api-tokens-expiry-hint api-tokens-expiresAt-error">
                    <p id="api-tokens-expiry-hint" class="general-hint">Bis Tagesende in UTC. Maximal ein Jahr.</p>
                    <p id="api-tokens-expiresAt-error" class="field-error" hidden></p>
                </div>
                <button type="submit" class="button button-primary">API-Zugang erstellen</button>
            </fieldset>
        </form>
        </details>
        <section class="api-token-section" aria-labelledby="api-tokens-list-title">
        <h3 id="api-tokens-list-title">Vorhandene Zugänge</h3>
        <p id="api-tokens-empty" class="cms-notice" hidden>Noch keine API-Zugänge. Erstelle oben einen Zugang für dein Fremdsystem.</p>
        <ul id="api-tokens-list" class="api-token-list"></ul>
        </section>
    </div>
    <footer class="dialog-actions">
        <button id="api-tokens-close" type="button" class="button button-secondary">Schließen</button>
    </footer>
</dialog>

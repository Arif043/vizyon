<?php declare(strict_types=1); ?>
<dialog id="seo-dialog" class="seo-dialog" data-page aria-labelledby="seo-title" aria-describedby="seo-description">
    <header class="seo-header">
        <h2 id="seo-title" tabindex="-1">Allgemeines SEO</h2>
    </header>
    <p id="seo-description" class="general-hint">Diese Tags gelten websiteweit. SEO wird unabhängig von Standardtitel und Favicon gespeichert.</p>
    <p id="seo-readonly" class="general-hint" hidden>Nur Administratoren können SEO-Einstellungen ändern.</p>
    <p id="seo-loading" class="cms-notice" role="status" hidden>SEO-Einstellungen werden geladen …</p>
    <div id="seo-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="seo-error-message"></p>
        <ul id="seo-error-links"></ul>
        <button id="seo-retry" type="button" class="button button-secondary">Erneut versuchen</button>
    </div>
    <p id="seo-success" class="general-success" role="status" hidden>SEO-Einstellungen gespeichert.</p>
    <form id="seo-form" novalidate hidden>
        <p id="seo-empty" class="general-hint">Noch keine SEO-Tags festgelegt. Fülle die gewünschten Felder aus und speichere sie. Leere Felder erzeugen keinen Tag.</p>
        <fieldset id="seo-fields">
            <legend class="sr-only">Websiteweite Meta-Tags</legend>
            <?php require __DIR__ . '/seo-identity.php'; ?>
            <div class="general-field">
                <label for="seo-description-field">Meta-Beschreibung</label>
                <textarea id="seo-description-field" name="description" rows="3" maxlength="500" aria-describedby="seo-description-hint"></textarea>
                <p id="seo-description-field-error" class="field-error" aria-live="polite" hidden></p>
                <p id="seo-description-hint" class="general-hint">Kurze Beschreibung deiner Website, maximal 500 Zeichen. Wird als description-Tag ausgegeben.</p>
            </div>
            <div class="seo-grid">
                <div class="general-field">
                    <label for="seo-author">Autor</label>
                    <input id="seo-author" name="author" maxlength="200" pattern="[^&lt;&gt;]*" type="text" aria-describedby="seo-author-hint">
                    <p id="seo-author-error" class="field-error" aria-live="polite" hidden></p>
                    <p id="seo-author-hint" class="general-hint">Person oder Organisation, die die Inhalte verfasst. Wird als author-Tag ausgegeben.</p>
                </div>
                <div class="general-field">
                    <label for="seo-robots">Suchmaschinen</label>
                    <select id="seo-robots" name="robots" aria-describedby="seo-robots-hint">
                        <option value="">Keine zusätzliche Vorgabe</option>
                        <option value="index, follow">Indexieren, Links folgen</option>
                        <option value="index, nofollow">Indexieren, Links nicht folgen</option>
                        <option value="noindex, follow">Nicht indexieren, Links folgen</option>
                        <option value="noindex, nofollow">Nicht indexieren, Links nicht folgen</option>
                    </select>
                    <p id="seo-robots-error" class="field-error" aria-live="polite" hidden></p>
                    <p id="seo-robots-hint" class="general-hint">„Nicht indexieren“ gilt für die gesamte Website. Es wirkt nur auf Seiten, die robots.txt nicht sperrt, denn gesperrte Seiten lesen Suchmaschinen nicht. Es ersetzt keinen Zugriffsschutz.</p>
                </div>
            </div>
            <div class="general-field">
                <label for="seo-site-name">Website-Name für Social Media</label>
                <input id="seo-site-name" name="ogSiteName" maxlength="200" pattern="[^&lt;&gt;]*" type="text" aria-describedby="seo-site-hint">
                <p id="seo-site-name-error" class="field-error" aria-live="polite" hidden></p>
                <p id="seo-site-hint" class="general-hint">Wird als og:site_name ausgegeben. Ändert nicht den Standardtitel.</p>
            </div>
            <details class="seo-preview">
                <summary>Erweitert</summary>
                <div class="general-field">
                    <label for="seo-google-verification">Google Search Console – Verifizierungscode</label>
                    <input id="seo-google-verification" type="text" maxlength="256" pattern="[A-Za-z0-9_\-]*" aria-describedby="seo-verification-hint">
                    <p id="seo-google-verification-error" class="field-error" aria-live="polite" hidden></p>
                    <p id="seo-verification-hint" class="general-hint">Nur den content-Wert des google-site-verification-Tags einfügen, kein HTML.</p>
                </div>
            </details>
        </fieldset>
        <details class="seo-preview">
            <summary>Head-Tags ansehen</summary>
            <p id="seo-preview-notes" class="general-hint"></p>
            <pre><code id="seo-tags" aria-describedby="seo-preview-notes"></code></pre>
        </details>
    </form>
    <footer class="dialog-actions">
        <button id="seo-close" type="button" class="button button-secondary">Schließen</button>
        <button id="seo-save" type="submit" form="seo-form" class="button button-primary" disabled>Speichern</button>
    </footer>
</dialog>

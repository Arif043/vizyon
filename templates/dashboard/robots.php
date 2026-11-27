<?php declare(strict_types=1); ?>
<section id="robots-settings" class="general-preferences" aria-labelledby="robots-title">
    <a id="robots-open" class="settings-row-link" href="#general/robots" aria-controls="robots-dialog">
        <div class="general-field"><h2 id="robots-title">robots.txt</h2><span class="general-hint">Crawling-Regeln und Sitemap für die gesamte Website und alle Sprachen.</span></div>
        <?php require __DIR__ . '/row-chevron.php'; ?>
    </a>
    <dialog id="robots-dialog" class="seo-dialog preferences-dialog" data-page aria-labelledby="robots-dialog-title" aria-describedby="robots-description">
        <header class="seo-header">
            <h2 id="robots-dialog-title" tabindex="-1">robots.txt bearbeiten</h2>
        </header>
        <p id="robots-description" class="general-hint">Speichern aktualisiert sofort die öffentliche robots.txt. Diese Regeln steuern Crawling, nicht die Indexierung. Sie sind kein Zugriffsschutz und ersetzen kein noindex.</p>
        <a id="robots-public" class="button button-secondary" href="<?= $escape($basePath) ?>/robots.txt" target="_blank" rel="noopener">Öffentliche robots.txt öffnen (neuer Tab)</a>
        <section class="robots-sitemap" aria-labelledby="robots-sitemap-title">
            <h3 id="robots-sitemap-title">Sitemap</h3>
            <p id="robots-sitemap-status" class="general-hint" role="status">Status wird geladen …</p>
            <a id="robots-sitemap-link" class="seo-media-link" href="<?= $escape($basePath) ?>/sitemap.xml" target="_blank" rel="noopener" hidden>sitemap.xml öffnen (neuer Tab)</a>
        </section>
        <p id="robots-loading" class="cms-notice" role="status" hidden>Regeln werden geladen …</p>
        <div id="robots-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
            <p id="robots-error-message"></p>
            <ul id="robots-error-links"></ul>
            <button id="robots-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        </div>
        <p id="robots-success" class="general-success" role="status" hidden>robots.txt gespeichert.</p>
        <p id="robots-readonly" class="muted" hidden>Nur Administratoren können diese Einstellungen ändern.</p>
        <form id="robots-form" hidden>
            <fieldset id="robots-fields">
                <legend class="sr-only">Crawler-Regeln</legend>
                <p id="robots-empty" class="general-hint" role="status"></p>
                <div class="general-field">
                    <label for="robots-content">Inhalt der robots.txt</label>
                    <textarea id="robots-content" name="content" rows="12" maxlength="65535" spellcheck="false" autocomplete="off" autocapitalize="off" data-field="content" aria-describedby="robots-content-hint robots-noindex-hint robots-content-error"></textarea>
                    <p id="robots-content-hint" class="general-hint">UTF-8-Text, maximal 65.535 Bytes. Leerer Inhalt erlaubt Crawling. Beispiel: User-agent: * und in der nächsten Zeile Disallow: /intern/. Die Zeile „Sitemap:“ ergänzt das CMS automatisch; eigene Sitemap-URLs müssen vollständig sein.</p>
                    <p id="robots-noindex-hint" class="general-hint">Seiten, die hier gesperrt sind, rufen Suchmaschinen nicht ab. Ein noindex auf diesen Seiten bleibt deshalb unsichtbar, und die URL kann über Links trotzdem in der Suche erscheinen. Um eine Seite aus der Suche zu entfernen: hier nicht sperren, sondern noindex setzen.</p>
                    <p id="robots-content-error" class="field-error" hidden></p>
                </div>
                <div class="preferences-actions">
                    <button id="robots-default" type="button" class="button button-secondary">Standardvorlage einsetzen</button>
                </div>
            </fieldset>
        </form>
        <footer class="dialog-actions">
            <button id="robots-close" type="button" class="button button-secondary">Schließen</button>
            <button id="robots-save" type="submit" form="robots-form" class="button button-primary" disabled>Speichern</button>
        </footer>
    </dialog>
</section>

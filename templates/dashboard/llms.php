<?php declare(strict_types=1); ?>
<section id="llms-settings" class="general-preferences" aria-labelledby="llms-title">
    <a id="llms-open" class="settings-row-link" href="#general/llms" aria-controls="llms-dialog">
        <div class="general-field">
            <h2 id="llms-title">llms.txt</h2>
            <span class="general-hint">Kurze Übersicht und wichtige Links für KI-Assistenten.</span>
        </div>
        <?php require __DIR__ . '/row-chevron.php'; ?>
    </a>
    <dialog id="llms-dialog" class="seo-dialog preferences-dialog" data-page aria-labelledby="llms-dialog-title" aria-describedby="llms-description">
        <header class="seo-header">
            <h2 id="llms-dialog-title" tabindex="-1">llms.txt bearbeiten</h2>
        </header>
        <p id="llms-description" class="general-hint">Speichern veröffentlicht den Inhalt sofort. Leere das Feld und speichere, um die Datei auszublenden.</p>
        <p id="llms-loading" class="cms-notice" role="status" hidden>Datei wird geladen …</p>
        <div id="llms-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
            <p id="llms-error-message"></p>
            <ul id="llms-error-links"></ul>
            <button id="llms-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        </div>
        <p id="llms-success" class="general-success" role="status" hidden></p>
        <p id="llms-readonly" class="muted" hidden>Nur Administratoren können die Datei bearbeiten.</p>
        <form id="llms-form" hidden>
            <p id="llms-empty" class="general-hint" role="status">Die Datei fehlt. Gib eine Übersicht ein und speichere sie.</p>
            <div id="llms-public" class="preferences-actions" hidden>
                <a id="llms-public-link" class="button button-secondary" href="<?= $escape($basePath) ?>/llms.txt" target="_blank" rel="noopener">Öffentliche llms.txt öffnen (neuer Tab)</a>
            </div>
            <fieldset id="llms-fields">
                <legend class="sr-only">Markdown-Datei</legend>
                <div class="general-field">
                    <label for="llms-content">Inhalt der llms.txt</label>
                    <textarea id="llms-content" name="content" rows="12" maxlength="65535" autocomplete="off" autocapitalize="off" data-field="content" aria-describedby="llms-content-hint llms-content-error"></textarea>
                    <p id="llms-content-hint" class="general-hint">Beginne mit <code># Meine Website</code>. Ergänze eine kurze Beschreibung und Links zu wichtigen Seiten. Maximal 65.535 Bytes.</p>
                    <p id="llms-content-error" class="field-error" hidden></p>
                </div>
            </fieldset>
        </form>
        <footer class="dialog-actions">
            <button id="llms-close" type="button" class="button button-secondary">Schließen</button>
            <button id="llms-save" type="submit" form="llms-form" class="button button-primary" disabled>Speichern</button>
        </footer>
    </dialog>
</section>

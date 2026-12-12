<?php declare(strict_types=1); ?>
<div id="general-settings" class="general-settings" data-website-origin="<?= $escape($websiteOrigin ?? '') ?>">
<div class="settings-panel">
    <section class="general-seo general-basics" aria-labelledby="general-basics-title">
        <a id="general-open" class="settings-row-link" href="#general/general" aria-controls="general-dialog">
            <div class="general-field"><h2 id="general-basics-title">Titel und Favicon</h2><span class="general-hint">Grundlegende Angaben für deine Website.</span></div>
            <?php require __DIR__ . '/row-chevron.php'; ?>
        </a>
    </section>
    <dialog id="general-dialog" class="seo-dialog" data-page aria-labelledby="general-dialog-title">
        <header class="seo-header">
            <h2 id="general-dialog-title" tabindex="-1">Titel und Favicon</h2>
        </header>
    <p id="general-loading" class="cms-notice" role="status">Einstellungen werden geladen …</p>
    <div id="general-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="general-error-message"></p>
        <button id="general-retry" type="button" class="button button-secondary">Erneut versuchen</button>
    </div>
    <p id="general-success" class="general-success" role="status" hidden>Einstellungen gespeichert.</p>
    <p id="general-readonly" class="muted" hidden>Nur Administratoren können diese Einstellungen ändern.</p>
    <form id="general-form" enctype="multipart/form-data" hidden>
        <fieldset id="general-fields">
            <legend class="sr-only">Website-Einstellungen</legend>
            <div class="general-field">
                <label for="default-title">Standardtitel der Website</label>
                <input id="default-title" name="defaultTitle" type="text" maxlength="200" aria-describedby="default-title-hint" required>
                <p id="default-title-hint" class="general-hint">Gilt für Seiten ohne eigenen Titel. Ein Seitentitel hat Vorrang.</p>
            </div>
            <div class="general-field">
                <label for="website-favicon">Favicon</label>
                <div class="favicon-preview" id="favicon-preview" hidden>
                    <img id="favicon-image" width="32" height="32" alt="Aktuelles Favicon der Website">
                    <span>Aktuelles Favicon</span>
                    <span id="favicon-preview-loading" role="status" hidden>Vorschau wird geladen …</span>
                    <span id="favicon-preview-error" role="alert" hidden>Vorschau nicht verfügbar.</span>
                    <button id="favicon-preview-retry" type="button" class="button button-secondary" hidden>Vorschau erneut laden</button>
                </div>
                <p id="general-empty" class="general-hint">Noch kein Favicon festgelegt. Wähle ein Bild aus.</p>
                <div class="media-actions">
                <span class="media-file-picker">
                    <input id="website-favicon" class="media-file-input" name="favicon" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="favicon-hint favicon-selected favicon-error">
                    <span id="favicon-picker-label" class="button button-secondary" aria-hidden="true">Favicon auswählen</span>
                </span>
                <button id="favicon-edit" class="button button-secondary image-editor-trigger" type="button" hidden>Favicon bearbeiten</button>
                <button id="favicon-remove" type="button" class="button button-secondary media-remove" aria-describedby="favicon-selected" hidden>Favicon entfernen</button>
                </div>
                <p id="favicon-selected" class="general-hint" role="status"></p>
                <p id="favicon-hint" class="general-hint">Ein quadratisches Bild mit mindestens 512 × 512 Pixeln. PNG empfohlen; auch JPEG oder WebP, maximal 20 MB. Bei Bedarf über „Favicon bearbeiten“ quadratisch zuschneiden. Alle Icon-Varianten werden automatisch erstellt.</p>
                <p id="favicon-error" class="general-hint" role="alert" hidden></p>
                <input id="remove-favicon" name="removeFavicon" type="checkbox" hidden>
            </div>
        </fieldset>
    </form>
        <footer class="dialog-actions">
            <button id="general-close" type="button" class="button button-secondary">Schließen</button>
            <button id="general-save" class="button button-primary" type="submit" form="general-form" disabled>Speichern</button>
        </footer>
    </dialog>
    <section class="general-seo" aria-labelledby="general-seo-title">
        <a id="seo-open" class="settings-row-link" href="#general/seo" aria-controls="seo-dialog">
            <div class="general-field"><h2 id="general-seo-title">Allgemeines SEO</h2><span class="general-hint">Websiteweite Meta-Tags für den &lt;head&gt; deiner Website.</span></div>
            <?php require __DIR__ . '/row-chevron.php'; ?>
        </a>
    </section>
    <?php require __DIR__ . '/seo.php'; ?>
    <?php require __DIR__ . '/preferences.php'; ?>
    <?php require __DIR__ . '/robots.php'; ?>
    <?php require __DIR__ . '/llms.php'; ?>
    <?php require __DIR__ . '/mail-texts.php'; ?>
</div>
    <?php require __DIR__ . '/general-content.php'; ?>
</div>

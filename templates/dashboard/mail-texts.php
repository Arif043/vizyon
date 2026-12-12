<?php declare(strict_types=1); ?>
<section id="mail-texts-settings" class="general-preferences" aria-labelledby="mail-texts-title">
    <a id="mail-texts-open" class="settings-row-link" href="#general/mail-texts" aria-controls="mail-texts-dialog">
        <div class="general-field">
            <h2 id="mail-texts-title">E-Mail-Texte</h2>
            <span class="general-hint">Betreff und Text der Mails zu Terminen und Downloads, etwa „du“ oder „Sie“.</span>
        </div>
        <?php require __DIR__ . '/row-chevron.php'; ?>
    </a>
    <dialog id="mail-texts-dialog" class="seo-dialog preferences-dialog" data-page aria-labelledby="mail-texts-dialog-title" aria-describedby="mail-texts-description">
        <header class="seo-header">
            <h2 id="mail-texts-dialog-title" tabindex="-1">E-Mail-Texte bearbeiten</h2>
        </header>
        <p id="mail-texts-description" class="general-hint">Speichern wirkt sofort für alle neuen Mails. Termindaten, Links und Kalenderdatei fügt das CMS selbst hinzu. Platzhalter in geschweiften Klammern ersetzt es beim Versand. Ein leeres Feld nutzt den Standardtext.</p>
        <p id="mail-texts-loading" class="cms-notice" role="status" hidden>Texte werden geladen …</p>
        <div id="mail-texts-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
            <p id="mail-texts-error-message"></p>
            <ul id="mail-texts-error-links"></ul>
            <button id="mail-texts-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        </div>
        <p id="mail-texts-success" class="general-success" role="status" hidden>E-Mail-Texte gespeichert.</p>
        <p id="mail-texts-readonly" class="muted" hidden>Nur Administratoren können die Texte ändern.</p>
        <form id="mail-texts-form" hidden>
            <div id="mail-texts-language-field" class="general-field" hidden>
                <label for="mail-texts-language">Sprache der Texte</label>
                <select id="mail-texts-language" aria-describedby="mail-texts-language-hint"></select>
                <p id="mail-texts-language-hint" class="general-hint"></p>
            </div>
            <fieldset id="mail-texts-fields">
                <legend class="sr-only">E-Mail-Texte</legend>
                <div id="mail-texts-list" class="mail-texts-list"></div>
            </fieldset>
        </form>
        <footer class="dialog-actions">
            <button id="mail-texts-close" type="button" class="button button-secondary">Schließen</button>
            <button id="mail-texts-save" type="submit" form="mail-texts-form" class="button button-primary" disabled>Speichern</button>
        </footer>
    </dialog>
</section>

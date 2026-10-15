<?php declare(strict_types=1); ?>
<?php foreach (['social' => 'Social-Media-Profile', 'presentation' => 'Sprache und Darstellung'] as $key => $title): ?>
<section id="<?= $key ?>-settings" class="general-preferences" aria-labelledby="<?= $key ?>-title">
    <div class="general-field">
        <h2 id="<?= $key ?>-title"><?= $title ?></h2>
        <p class="general-hint"><?= $key === 'social' ? 'Profil-Links für deine Website, getrennt von SEO-Tags.' : 'Website-Sprachen, Zeitzone und Datums- und Uhrzeitformate.' ?></p>
    </div>
    <button id="<?= $key ?>-open" type="button" class="button button-secondary" aria-haspopup="dialog" aria-controls="<?= $key ?>-dialog"><?= $key === 'social' ? 'Profile verwalten' : 'Spracheinstellungen' ?></button>
    <dialog id="<?= $key ?>-dialog" class="seo-dialog preferences-dialog" aria-labelledby="<?= $key ?>-dialog-title" aria-describedby="<?= $key ?>-description">
    <header class="seo-header">
        <h2 id="<?= $key ?>-dialog-title"><?= $title ?></h2>
        <button id="<?= $key ?>-close" type="button" class="button button-secondary">Schließen</button>
    </header>
    <p id="<?= $key ?>-description" class="general-hint">Diese Einstellungen gelten websiteweit und werden unabhängig von Titel, Favicon und SEO gespeichert.</p>
    <p id="<?= $key ?>-loading" class="cms-notice" role="status" hidden>Einstellungen werden geladen …</p>
    <div id="<?= $key ?>-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="<?= $key ?>-error-message"></p>
        <ul id="<?= $key ?>-error-links"></ul>
        <button id="<?= $key ?>-retry" type="button" class="button button-secondary">Erneut versuchen</button>
    </div>
    <p id="<?= $key ?>-success" class="general-success" role="status" hidden>Einstellungen gespeichert.</p>
    <p id="<?= $key ?>-readonly" class="muted" hidden>Nur Administratoren können diese Einstellungen ändern.</p>
    <form id="<?= $key ?>-form" hidden>
        <fieldset id="<?= $key ?>-fields">
            <legend class="sr-only"><?= $title ?></legend>
            <?php if ($key === 'social'): ?>
                <p class="general-hint">Profil-Links, getrennt von SEO-Tags. Änderungen werden erst beim Speichern übernommen.</p>
                <p id="social-empty" class="general-hint">Noch keine Profile. Füge dein erstes Social-Media-Profil hinzu.</p>
                <div id="social-list" class="social-list"></div>
                <div class="preferences-actions">
                    <button id="social-add" type="button" class="button button-secondary">Profil hinzufügen</button>
                    <button id="social-save" type="submit" class="button button-primary">Profile speichern</button>
                </div>
            <?php else: ?>
                <p class="general-hint">Vorgaben für die angebundene Website, nicht für die Sprache der Verwaltung.</p>
                <p id="presentation-empty" class="general-hint">Noch keine Vorgaben. Wähle die passenden Werte für deine Website.</p>
                <div class="general-field">
                    <label for="presentation-languages">Unterstützte Website-Sprachen</label>
                    <select id="presentation-languages" name="languages" multiple size="6" data-field="languages" aria-describedby="presentation-languages-hint presentation-languages-error"></select>
                    <p id="presentation-languages-hint" class="general-hint">Mehrere auswählen: Strg/⌘ + Klick. Eine Sprache ohne URL-Präfix, mehrere mit Sprachpräfix. Neue Sprachen werden nicht automatisch übersetzt.</p>
                    <p id="presentation-languages-error" class="field-error" hidden></p>
                </div>
                <?php foreach (['language' => 'Standardsprache', 'timezone' => 'Zeitzone', 'dateFormat' => 'Datumsformat', 'timeFormat' => 'Uhrzeitformat'] as $field => $label): ?>
                    <div class="general-field">
                        <label for="presentation-<?= $field ?>"><?= $label ?></label>
                        <select id="presentation-<?= $field ?>" name="<?= $field ?>" data-field="<?= $field ?>" aria-describedby="presentation-<?= $field ?>-error"></select>
                        <p id="presentation-<?= $field ?>-error" class="field-error" hidden></p>
                    </div>
                <?php endforeach; ?>
                <button id="presentation-save" type="submit" class="button button-primary">Darstellung speichern</button>
            <?php endif; ?>
        </fieldset>
    </form>
    </dialog>
</section>
<?php endforeach; ?>
<template id="social-row-template">
    <article class="social-row">
        <div class="general-field">
            <label data-label="label">Profilname</label>
            <input data-input="label" type="text" maxlength="100" required autocomplete="off">
            <p data-error="label" class="field-error" hidden></p>
        </div>
        <div class="general-field">
            <label data-label="url">Profil-URL (HTTPS)</label>
            <input data-input="url" type="url" maxlength="2048" required pattern="[Hh][Tt][Tt][Pp][Ss]://.+" autocomplete="url">
            <p data-error="url" class="field-error" hidden></p>
        </div>
        <div class="preferences-actions">
            <button data-action="up" type="button" class="button button-secondary element-order-button" aria-label="Profil nach oben verschieben" title="Profil nach oben verschieben"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>
            <button data-action="down" type="button" class="button button-secondary element-order-button" aria-label="Profil nach unten verschieben" title="Profil nach unten verschieben"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 5v14m-6-6 6 6 6-6"/></svg></button>
            <button data-action="remove" type="button" class="button button-secondary button-delete">Entfernen</button>
        </div>
    </article>
</template>

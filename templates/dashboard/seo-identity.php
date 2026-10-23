<?php declare(strict_types=1); ?>
<div class="general-field">
    <label for="seo-locale">Textsprache</label>
    <select id="seo-locale" aria-describedby="seo-locale-hint"><option value="">Allgemeine Vorgabe</option></select>
    <p id="seo-locale-hint" class="general-hint">Leere sprachabhängige Felder übernehmen die allgemeine Vorgabe. Herausgeber, Bilder und Verifizierung gelten für alle Sprachen.</p>
</div>
<?php foreach (['title-template' => ['SEO-Titelvorlage', 300], 'website-name' => ['Website-Name', 200],
    'website-alternate-name' => ['Kurzname / alternativer Website-Name', 200], 'publisher-name' => ['Herausgeber / Organisation', 200]] as $id => [$label, $limit]): ?>
<div class="general-field">
    <label for="seo-<?= $id ?>"><?= $label ?></label>
    <input id="seo-<?= $id ?>" type="text" maxlength="<?= $limit ?>" <?= $id === 'title-template' ? 'aria-describedby="seo-template-hint"' : '' ?>>
    <p id="seo-<?= $id ?>-error" class="field-error" aria-live="polite" hidden></p>
    <?php if ($id === 'title-template'): ?><p id="seo-template-hint" class="general-hint">Freier Text, maximal 300 Zeichen. Optional: {Seitentitel} und {Website-Name}. Ohne Platzhalter wird dein Text unverändert verwendet. Ein vollständiger Seiten-SEO-Titel hat Vorrang.</p><?php endif; ?>
</div>
<?php endforeach; ?>
<div class="general-field">
    <label for="seo-preview-alt">Alternativtext des Vorschaubilds</label>
    <input id="seo-preview-alt" type="text" maxlength="300">
    <p id="seo-preview-alt-error" class="field-error" aria-live="polite" hidden></p>
</div>
<?php foreach (['preview' => 'Standard-Vorschaubild', 'logo' => 'Logo des Herausgebers'] as $slot => $label): ?>
<div class="general-field">
    <label for="seo-<?= $slot ?>"><?= $label ?></label>
    <p id="seo-<?= $slot ?>-empty" class="general-hint">Noch kein Bild festgelegt. Optional ein Bild auswählen.</p>
    <a id="seo-<?= $slot ?>-current" class="seo-media-link" target="_blank" rel="noopener" hidden>Gespeichertes Bild ansehen (neuer Tab)</a>
    <span class="media-file-picker">
        <input id="seo-<?= $slot ?>" class="media-file-input" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="seo-<?= $slot ?>-hint seo-<?= $slot ?>-selected">
        <span id="seo-<?= $slot ?>-picker-label" class="button button-secondary" aria-hidden="true">Datei auswählen</span>
    </span>
    <button id="seo-<?= $slot ?>-edit" type="button" class="button button-secondary image-editor-trigger" hidden>Bild bearbeiten</button>
    <p id="seo-<?= $slot ?>-selected" class="general-hint" role="status"></p>
    <div id="seo-<?= $slot ?>-thumbnail" hidden></div>
    <p id="seo-<?= $slot ?>-error" class="field-error" aria-live="polite" hidden></p>
    <p id="seo-<?= $slot ?>-hint" class="general-hint">PNG, JPEG oder WebP, maximal 20 MB. Ersetzen und Entfernen werden erst beim Speichern übernommen.</p>
    <label class="general-checkbox" for="seo-remove-<?= $slot ?>"><input id="seo-remove-<?= $slot ?>" type="checkbox"> Gespeichertes Bild entfernen</label>
</div>
<?php endforeach; ?>

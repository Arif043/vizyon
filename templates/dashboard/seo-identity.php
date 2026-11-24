<?php declare(strict_types=1); ?>
<div class="general-field">
    <label for="seo-locale">Textsprache</label>
    <select id="seo-locale" aria-describedby="seo-locale-hint"><option value="">Allgemeine Vorgabe</option></select>
    <p id="seo-locale-hint" class="general-hint">Leere sprachabhängige Felder übernehmen die allgemeine Vorgabe. Herausgeber, Bilder und Verifizierung gelten für alle Sprachen.</p>
</div>
<?php foreach ([
    'title-template' => ['SEO-Titelvorlage', 300, 'template', 'Freier Text, maximal 300 Zeichen. Optional: {Seitentitel} und {Website-Name}. Ohne Platzhalter wird dein Text unverändert verwendet. Ein vollständiger Seiten-SEO-Titel hat Vorrang.'],
    'website-name' => ['Website-Name', 200, 'website-name', 'Offizieller Name deiner Website. Suchmaschinen können ihn in den Suchergebnissen über der Adresse anzeigen. Wirkt auf der Startseite, sobald WEBSITE_ORIGIN gesetzt ist.'],
    'website-alternate-name' => ['Kurzname / alternativer Website-Name', 200, 'website-alternate-name', 'Optionale Kurzform des Website-Namens, die Suchmaschinen alternativ verwenden dürfen. Wirkt nur zusammen mit einem Website-Namen.'],
    'publisher-name' => ['Herausgeber / Organisation', 200, 'publisher-name', 'Unternehmen oder Person hinter der Website. Suchmaschinen verknüpfen den Namen mit Logo und Social-Media-Profilen.'],
] as $id => [$label, $limit, $hint, $text]): ?>
<div class="general-field">
    <label for="seo-<?= $id ?>"><?= $label ?></label>
    <input id="seo-<?= $id ?>" type="text" maxlength="<?= $limit ?>" aria-describedby="seo-<?= $hint ?>-hint">
    <p id="seo-<?= $id ?>-error" class="field-error" aria-live="polite" hidden></p>
    <p id="seo-<?= $hint ?>-hint" class="general-hint"><?= $text ?></p>
</div>
<?php endforeach; ?>
<div class="general-field">
    <label for="seo-preview-alt">Alternativtext des Vorschaubilds</label>
    <input id="seo-preview-alt" type="text" maxlength="300" aria-describedby="seo-preview-alt-hint">
    <p id="seo-preview-alt-error" class="field-error" aria-live="polite" hidden></p>
    <p id="seo-preview-alt-hint" class="general-hint">Beschreibt das Vorschaubild für Menschen, die es nicht sehen können. Wird nur zusammen mit einem Vorschaubild ausgegeben.</p>
</div>
<?php foreach (['preview' => ['Standard-Vorschaubild', 'Erscheint beim Teilen in sozialen Netzwerken und Messengern, wenn eine Seite kein eigenes Bild hat.'],
    'logo' => ['Logo des Herausgebers', 'Logo für Suchmaschinen. Wirkt nur zusammen mit einem Herausgebernamen.']] as $slot => [$label, $purpose]): ?>
<div class="general-field">
    <label for="seo-<?= $slot ?>"><?= $label ?></label>
    <p id="seo-<?= $slot ?>-empty" class="general-hint">Noch kein Bild festgelegt. Optional ein Bild auswählen.</p>
    <a id="seo-<?= $slot ?>-current" class="seo-media-link" target="_blank" rel="noopener" hidden>Gespeichertes Bild ansehen (neuer Tab)</a>
    <div class="media-actions">
    <span class="media-file-picker">
        <input id="seo-<?= $slot ?>" class="media-file-input" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="seo-<?= $slot ?>-hint seo-<?= $slot ?>-selected">
        <span id="seo-<?= $slot ?>-picker-label" class="button button-secondary" aria-hidden="true">Bild auswählen</span>
    </span>
    <button id="seo-<?= $slot ?>-edit" type="button" class="button button-secondary image-editor-trigger" hidden>Bild bearbeiten</button>
    <button id="seo-<?= $slot ?>-remove" type="button" class="button button-secondary media-remove" aria-describedby="seo-<?= $slot ?>-selected" hidden>Bild entfernen</button>
    </div>
    <input id="seo-remove-<?= $slot ?>" type="checkbox" hidden>
    <p id="seo-<?= $slot ?>-selected" class="general-hint" role="status"></p>
    <div id="seo-<?= $slot ?>-thumbnail" hidden></div>
    <p id="seo-<?= $slot ?>-error" class="field-error" aria-live="polite" hidden></p>
    <p id="seo-<?= $slot ?>-hint" class="general-hint"><?= $purpose ?> PNG, JPEG oder WebP, maximal 20 MB. Ersetzen und Entfernen werden erst beim Speichern übernommen.</p>
</div>
<?php endforeach; ?>

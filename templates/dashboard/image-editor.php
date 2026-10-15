<?php declare(strict_types=1); require __DIR__ . '/image-options.php'; ?>
<dialog id="image-editor" class="image-editor" aria-labelledby="image-editor-title" aria-describedby="image-editor-help">
    <header class="image-editor-header">
        <button id="image-editor-close" class="button button-secondary" type="button">Abbrechen</button>
        <div><h2 id="image-editor-title">Bild bearbeiten</h2><p id="image-editor-help" class="general-hint">Änderungen bleiben lokal</p></div>
        <button id="image-editor-apply" class="button button-primary" type="button" disabled>Fertig</button>
    </header>
    <p id="image-editor-loading" class="image-editor-progress" role="status" hidden>Vorschau wird aktualisiert …</p>
    <div id="image-editor-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="image-editor-error-message"></p><button id="image-editor-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div class="image-editor-workspace">
        <section class="image-editor-stage" aria-label="Bildvorschau">
            <p id="image-editor-empty" class="general-hint">Noch kein Bild geladen. Nach dem Laden erscheint hier deine Vorschau.</p>
            <div id="image-editor-preview" class="image-editor-preview" hidden>
                <canvas id="image-editor-canvas" role="img" aria-label="Vorschau des bearbeiteten Bildes" aria-describedby="image-editor-crop-help"></canvas>
            </div>
            <div class="image-editor-preview-meta">
                <button id="image-editor-reset" class="button button-secondary" type="button" aria-label="Alle Bildänderungen zurücksetzen" title="Zurücksetzen" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M4 10a8 8 0 1 1 2 8M4 4v6h6"/></svg></button>
                <p id="image-editor-status" class="general-hint image-editor-size" role="status"></p>
                <button id="image-editor-compare" class="button button-secondary" type="button" aria-label="Ohne Effekte vergleichen" title="Vergleichen" aria-pressed="false" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="4" y="5" width="16" height="14" rx="2"/><path d="M12 3v18M7 9h2M7 12h2M7 15h2"/></svg></button>
                <button id="image-editor-crop-confirm" class="button button-secondary" type="button" hidden>Ausschnitt anwenden</button>
                <button id="image-editor-crop-cancel" class="button button-secondary" type="button" hidden>Auswahl verwerfen</button>
            </div>
        </section>
        <fieldset id="image-editor-controls" class="image-editor-tools" disabled>
            <legend class="sr-only">Bildwerkzeuge</legend>
            <div class="image-editor-tabs" role="tablist" aria-label="Bildwerkzeuge">
                <?php foreach (['filters' => 'Filter', 'adjust' => 'Anpassen', 'format' => 'Format'] as $key => $label): ?>
                <button id="image-editor-tab-<?= $key ?>" type="button" role="tab" data-image-tab="<?= $key ?>" aria-controls="image-editor-panel-<?= $key ?>" aria-selected="<?= $key === 'filters' ? 'true' : 'false' ?>" tabindex="<?= $key === 'filters' ? '0' : '-1' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">
                        <?php if ($key === 'filters'): ?><circle cx="9" cy="9" r="6"/><circle cx="15" cy="15" r="6"/>
                        <?php elseif ($key === 'adjust'): ?><path d="M5 3v18M12 3v18M19 3v18M2 8h6M9 16h6M16 7h6"/>
                        <?php else: ?><path d="M7 3v14h14M3 7h14v14"/><?php endif; ?>
                    </svg><span><?= $label ?></span>
                </button>
                <?php endforeach; ?>
            </div>
            <section id="image-editor-panel-filters" class="image-editor-panel image-editor-choice-panel" role="tabpanel" aria-labelledby="image-editor-tab-filters">
                <div class="image-editor-panel-heading"><h3>Filter <span class="image-editor-count"><?= count($imageFilters) ?></span></h3><span id="image-editor-filter-name">Original</span></div>
                <div class="image-editor-presets" role="group" aria-label="Bildfilter" aria-describedby="image-editor-filter-help">
                    <?php foreach ($imageFilters as $key => $label): ?>
                    <button type="button" class="image-editor-preset" data-image-preset="<?= $key ?>" aria-pressed="<?= $key === 'none' ? 'true' : 'false' ?>"><canvas width="112" height="72" aria-hidden="true"></canvas><span><?= $label ?></span></button>
                    <?php endforeach; ?>
                </div>
                <label class="image-editor-range" for="image-editor-intensity"><span>Filterstärke <output id="image-editor-intensity-value" for="image-editor-intensity">100 %</output></span><input id="image-editor-intensity" type="range" min="0" max="100" value="100" data-image-range="intensity"></label>
                <p id="image-editor-filter-help" class="sr-only">Weitere Filter stehen unterhalb. Instagram-inspirierte Looks sind eigene Nachbildungen.</p>
            </section>
            <section id="image-editor-panel-adjust" class="image-editor-panel image-editor-choice-panel" role="tabpanel" aria-labelledby="image-editor-tab-adjust" hidden>
                <h3 class="sr-only">Bildkorrekturen</h3>
                <div class="image-editor-adjust-choice" aria-label="Bildkorrektur wählen">
                    <?php foreach ($imageAdjustments as $key => [$label]): ?><button type="button" data-image-adjust="<?= $key ?>" aria-pressed="<?= $key === 'brightness' ? 'true' : 'false' ?>"><?= $label ?></button><?php endforeach; ?>
                </div>
                <?php foreach ($imageAdjustments as $key => [$label, $min, $max]): ?>
                <label id="image-editor-adjust-<?= $key ?>" class="image-editor-range" for="image-editor-<?= $key ?>" <?= $key === 'brightness' ? '' : 'hidden' ?>><span><?= $label ?> <output id="image-editor-<?= $key ?>-value" for="image-editor-<?= $key ?>">0</output></span><input id="image-editor-<?= $key ?>" type="range" min="<?= $min ?>" max="<?= $max ?>" value="0" data-image-range="<?= $key ?>"></label>
                <?php endforeach; ?>
                <button id="image-editor-clear-look" type="button" class="button button-secondary">Effekte zurücksetzen</button>
            </section>
            <section id="image-editor-panel-format" class="image-editor-panel" role="tabpanel" aria-labelledby="image-editor-tab-format" hidden>
                <?php require __DIR__ . '/image-format.php'; ?>
            </section>
        </fieldset>
    </div>
</dialog>

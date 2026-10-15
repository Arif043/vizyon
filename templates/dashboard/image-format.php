<?php declare(strict_types=1); ?>
<fieldset id="image-editor-format-fields">
    <legend class="sr-only">Bildformat</legend>
    <h3 class="sr-only">Ausrichten &amp; zuschneiden</h3>
    <div class="image-editor-transform">
        <button type="button" data-image-action="rotate" aria-label="90° drehen"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M20 10a8 8 0 1 0-2 8M20 4v6h-6"/></svg><span>Drehen</span></button>
        <button type="button" data-image-action="horizontal" aria-label="Horizontal spiegeln"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M12 3v18M3 7h5v10H3zM16 7h5v10h-5z"/></svg><span>Horizontal</span></button>
        <button type="button" data-image-action="vertical" aria-label="Vertikal spiegeln"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M3 12h18M7 3h10v5H7zM7 16h10v5H7z"/></svg><span>Vertikal</span></button>
    </div>
    <label for="image-editor-crop-ratio">Ausschnitt-Format<select id="image-editor-crop-ratio"><option value="free">Frei</option><option value="1">Quadrat · 1:1</option><option value="1.3333333333333333">Foto · 4:3</option><option value="1.7777777777777777">Breitbild · 16:9</option></select></label>
    <div class="image-editor-actions"><button id="image-editor-crop-toggle" class="button button-secondary" type="button" aria-pressed="false">Ausschnitt wählen</button><button id="image-editor-crop-center" class="button button-secondary" type="button">Zentrieren</button></div>
    <p id="image-editor-crop-help" class="general-hint">Im Bild ziehen oder tippen. Pfeiltasten verschieben; Umschalt + Pfeiltasten ändern die Größe.</p>
    <p id="image-editor-crop-status" class="general-hint" role="status"></p>
    <button id="image-editor-crop-apply" class="button button-secondary" type="button" disabled>Ausschnitt anwenden</button>
    <details><summary>Exakte Ausschnitt-Werte</summary>
        <form id="image-editor-crop" class="image-editor-form" novalidate>
            <div class="image-editor-dimensions">
                <label for="image-editor-x">Von links<input id="image-editor-x" type="number" min="0" step="1" value="0" required></label>
                <label for="image-editor-y">Von oben<input id="image-editor-y" type="number" min="0" step="1" value="0" required></label>
                <label for="image-editor-crop-width">Breite<input id="image-editor-crop-width" type="number" min="1" step="1" required></label>
                <label for="image-editor-crop-height">Höhe<input id="image-editor-crop-height" type="number" min="1" step="1" required></label>
            </div><button class="button button-secondary" type="submit">Werte anwenden</button>
        </form>
    </details>
    <details><summary>Bildgröße ändern</summary><form id="image-editor-resize" class="image-editor-form" novalidate>
        <h3>Bildgröße</h3>
        <div class="image-editor-dimensions">
            <label for="image-editor-width">Breite (Pixel)<input id="image-editor-width" type="number" min="1" max="8192" step="1" required></label>
            <label for="image-editor-height">Höhe (Pixel)<input id="image-editor-height" type="number" min="1" max="8192" step="1" required></label>
        </div>
        <label class="image-editor-checkbox"><input id="image-editor-ratio" type="checkbox" checked> Seitenverhältnis beibehalten</label>
        <button class="button button-secondary" type="submit">Größe anwenden</button>
    </form></details>
</fieldset>

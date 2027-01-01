<?php declare(strict_types=1); ?>
<section id="funnel-detail" class="funnels" aria-labelledby="funnel-title-label" hidden>
    <a class="funnel-back" href="#funnels" data-funnel-link><?= $backIcon ?>Alle Funnels</a>
    <header class="funnel-header">
        <div class="funnel-title">
            <label id="funnel-title-label" for="funnel-title-input" class="sr-only">Name des Funnels</label>
            <input id="funnel-title-input" class="funnel-title-input" type="text" maxlength="120" autocomplete="off">
        </div>
        <div class="funnel-header-actions">
            <label class="funnel-switch" for="funnel-publish"><input id="funnel-publish" type="checkbox" role="switch"><span>Veröffentlicht</span></label>
            <label for="funnel-period" class="sr-only">Zeitraum</label>
            <select id="funnel-period">
                <option value="7">Letzte 7 Tage</option>
                <option value="30" selected>Letzte 30 Tage</option>
                <option value="90">Letzte 90 Tage</option>
                <option value="365">Letzte 12 Monate</option>
            </select>
            <a id="funnel-contacts" class="button button-secondary" href="#funnels/contacts" data-funnel-link>Kontakte</a>
            <details class="funnel-menu">
                <summary class="button button-secondary">Mehr</summary>
                <button id="funnel-remove" type="button" class="button button-secondary appointment-delete">Funnel löschen</button>
            </details>
        </div>
    </header>
    <p id="funnel-traced" class="funnel-traced" role="status" hidden><span id="funnel-traced-name"></span> <button type="button" id="funnel-untrace" class="button button-secondary">Alle Quellen anzeigen</button></p>
    <div class="funnel-board">
        <nav aria-label="Bausteine des Funnels"><ol id="funnel-path" class="funnel-path"></ol></nav>
        <section class="funnel-panel" aria-labelledby="funnel-block-title">
            <h3 id="funnel-block-title" tabindex="-1"></h3>
            <div id="funnel-panel"></div>
            <div id="funnel-form-slot"></div>
            <div class="campaign-actions">
                <button id="funnel-save-baustein" type="button" class="button button-primary">Speichern</button>
                <button id="funnel-drop" type="button" class="button button-secondary" hidden>Baustein entfernen</button>
                <p id="funnel-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
                <p id="funnel-result" class="general-hint" role="status"></p>
            </div>
        </section>
    </div>
</section>

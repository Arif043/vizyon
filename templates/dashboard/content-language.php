<?php declare(strict_types=1); ?>
<div id="content-language" class="content-language">
    <span id="content-language-loading" role="status" hidden>Sprachen werden geladen …</span>
    <div id="content-language-error" role="alert" hidden>
        <span id="content-language-error-message"></span>
        <button id="content-language-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div id="content-language-control" class="content-language-control" hidden>
        <label for="content-language-select">Inhaltssprache</label>
        <select id="content-language-select" aria-describedby="content-language-hint"></select>
        <span id="content-language-hint" class="sr-only">Sprache für die zukünftige Bearbeitung übersetzbarer Inhalte, nicht die Sprache der Verwaltung.</span>
    </div>
    <span id="content-language-empty" class="sr-only" role="status" hidden>Keine Website-Sprache eingerichtet.</span>
    <span id="content-language-status" class="sr-only" role="status"></span>
</div>

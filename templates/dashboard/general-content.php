<?php declare(strict_types=1); ?>
<section id="general-content" class="general-content" aria-labelledby="general-content-heading">
    <h2 id="general-content-heading">Weitere Website-Inhalte</h2>
    <p id="general-content-context" class="general-hint"></p>
    <p id="general-content-loading" class="cms-notice" role="status" hidden>Allgemeine Inhalte werden geladen …</p>
    <div id="general-content-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="general-content-error-message"></p><ul id="general-content-element-errors" class="element-errors"></ul>
        <button id="general-content-retry" class="button button-secondary" type="button">Erneut versuchen</button>
        <button id="general-content-reload" class="button button-secondary" type="button" hidden>Aktuellen Stand laden</button>
    </div>
    <p id="general-content-empty" class="general-hint" hidden>In der Config sind keine zusätzlichen allgemeinen Felder definiert.</p>
    <p id="general-content-success" class="general-success" role="status" hidden></p>
    <form id="general-content-form" novalidate hidden>
        <p id="general-content-element-readonly" class="general-hint" hidden>Nur Administratoren können diese Inhalte in einer aktiven Website-Sprache ändern.</p>
        <p id="general-content-element-status" class="general-hint" role="status"></p>
        <fieldset id="general-content-element-fields"><legend class="sr-only">Konfigurierte allgemeine Elemente</legend></fieldset>
        <div class="preferences-actions">
            <button id="general-content-element-save" class="button button-primary" type="submit">Inhalte speichern</button>
            <button id="general-content-preview" type="button" class="button button-secondary" aria-describedby="general-content-preview-status" hidden>Vorschau</button>
        </div>
        <p id="general-content-preview-status" class="general-hint preview-status" role="status" hidden></p>
    </form>
</section>

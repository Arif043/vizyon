<?php declare(strict_types=1); ?>
<dialog id="action-dialog" class="action-dialog" aria-labelledby="action-dialog-title" aria-describedby="action-dialog-message">
    <form id="action-dialog-form">
        <h2 id="action-dialog-title">Bitte bestätigen</h2>
        <p id="action-dialog-message"></p>
        <div id="action-dialog-field" class="general-field" hidden>
            <label for="action-dialog-input">Link-Adresse</label>
            <input id="action-dialog-input" type="text" maxlength="2048" autocomplete="off" aria-describedby="action-dialog-input-help">
            <p id="action-dialog-input-help" class="general-hint">https://…, mailto:…, tel:… oder ein interner /pfad.</p>
        </div>
        <div class="action-dialog-actions">
            <button id="action-dialog-cancel" class="button button-secondary" type="button">Abbrechen</button>
            <button id="action-dialog-accept" class="button button-primary" type="submit">Bestätigen</button>
        </div>
    </form>
</dialog>

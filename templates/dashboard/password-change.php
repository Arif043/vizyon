<?php declare(strict_types=1); ?>
<dialog id="password-dialog" class="seo-dialog preferences-dialog" aria-labelledby="password-title" aria-describedby="password-description">
    <header class="seo-header"><h2 id="password-title" tabindex="-1">Passwort ändern</h2></header>
    <p id="password-owner" class="general-hint"></p>
    <p id="password-description" class="general-hint">Andere Sitzungen und alle API-Zugänge dieses Kontos werden ungültig. Beim eigenen Wechsel bleibst du in diesem Browser angemeldet. Schließen verwirft die Passwortfelder.</p>
    <p id="password-loading" class="cms-notice" role="status" hidden>Passwort wird gespeichert …</p>
    <div id="password-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="password-error-message"></p>
        <p class="general-hint">Bei einem Verbindungsfehler kann die Änderung bereits erfolgt sein. Prüfe dann die Anmeldung mit dem neuen Passwort, bevor du erneut speicherst.</p>
        <button id="password-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p id="password-success" class="cms-notice" hidden>Passwort geändert.</p>
    <p id="password-empty" class="general-hint">Gib ein neues Passwort ein, um den Zugang zu aktualisieren.</p>
    <form id="password-form" method="post" action="<?= $escape($basePath) ?>/api/v1/admin/account/password" novalidate>
        <fieldset id="password-fields">
            <legend class="sr-only">Passwortänderung</legend>
            <?php foreach (['currentPassword' => ['Aktuelles Passwort', 'current-password'], 'password' => ['Neues Passwort', 'new-password']] as $key => [$label, $autocomplete]): ?>
            <div id="password-<?= $key ?>-field" class="general-field">
                <label for="password-<?= $key ?>"><?= $label ?></label>
                <div class="user-password-control">
                    <input id="password-<?= $key ?>" name="<?= $key ?>" type="password" autocomplete="<?= $autocomplete ?>" required aria-describedby="password-<?= $key ?>-hint password-<?= $key ?>-error">
                    <button id="password-<?= $key ?>-toggle" class="button button-secondary password-toggle" type="button" aria-controls="password-<?= $key ?>" aria-label="<?= $label ?> anzeigen" aria-pressed="false">Anzeigen</button>
                </div>
                <p id="password-<?= $key ?>-hint" class="general-hint"><?= $key === 'password' ? '12 bis 72 Bytes. Sonderzeichen und Leerzeichen sind erlaubt; Unicode-Zeichen können mehrere Bytes belegen.' : 'Bestätige die Änderung mit deinem bisherigen Passwort.' ?></p>
                <p id="password-<?= $key ?>-error" class="field-error" aria-live="polite" hidden></p>
            </div>
            <?php endforeach; ?>
        </fieldset>
    </form>
    <footer class="dialog-actions">
        <button id="password-close" class="button button-secondary" type="button">Schließen</button>
        <button id="password-save" class="button button-primary" type="submit" form="password-form">Speichern</button>
    </footer>
</dialog>

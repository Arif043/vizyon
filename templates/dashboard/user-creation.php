<?php declare(strict_types=1); ?>
<dialog id="create-user-dialog" class="seo-dialog preferences-dialog" aria-labelledby="create-user-title" aria-describedby="create-user-description">
    <header class="seo-header">
        <h2 id="create-user-title">Benutzer anlegen</h2>
    </header>
    <p id="create-user-description" class="general-hint">Lege einen neuen Zugang für dein Team an. Die Gruppe bestimmt den Zugriff.</p>
    <p id="create-user-loading" class="cms-notice" role="status" hidden>Benutzer wird angelegt …</p>
    <div id="create-user-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="create-user-error-message"></p>
        <button id="create-user-retry" type="button" class="button button-secondary">Erneut versuchen</button>
    </div>
    <form id="create-user-form" method="post" action="<?= $escape($basePath) ?>/api/v1/admin/users">
        <fieldset id="create-user-fields" class="seo-grid">
            <legend class="sr-only">Neuer Benutzer</legend>
            <?php foreach (['fullName' => ['Vollständiger Name', 'text', 'name', 200], 'username' => ['Benutzername', 'text', 'username', 64], 'password' => ['Passwort', 'password', 'new-password', null]] as $key => [$label, $type, $autocomplete, $max]): ?>
            <div class="general-field">
                <label for="create-user-<?= $key ?>"><?= $label ?></label>
                <?php if ($key === 'password'): ?><div class="user-password-control"><?php endif; ?>
                <input id="create-user-<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>" required <?= $max ? 'maxlength="' . $max . '"' : '' ?> <?= $key === 'username' ? 'minlength="3" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,63}" autocapitalize="none" spellcheck="false"' : '' ?> aria-describedby="<?= $key === 'password' ? 'create-user-password-hint ' : ($key === 'username' ? 'create-user-username-hint ' : '') ?>create-user-<?= $key ?>-error">
                <?php if ($key === 'username'): ?><p id="create-user-username-hint" class="general-hint">3–64 Zeichen: Buchstaben, Zahlen, Punkt, Unterstrich oder Bindestrich; keine E-Mail-Adresse.</p><?php endif; ?>
                <?php if ($key === 'password'): ?>
                    <button id="create-user-password-toggle" type="button" class="button button-secondary password-toggle" aria-controls="create-user-password" aria-label="Passwort anzeigen" aria-pressed="false">Anzeigen</button>
                </div>
                <?php endif; ?>
                <?php if ($key === 'password'): ?><p id="create-user-password-hint" class="general-hint">Mindestens 12 Zeichen</p><?php endif; ?>
                <p id="create-user-<?= $key ?>-error" class="field-error" hidden></p>
            </div>
            <?php endforeach; ?>
            <div class="general-field">
                <label for="create-user-group">Gruppe</label>
                <select id="create-user-group" name="group" required aria-describedby="create-user-group-hint create-user-group-error">
                    <?php foreach (\Vizyon\Feature\Auth\Model\UserGroup::options() as $group): ?>
                    <option value="<?= $escape($group['value']) ?>" data-description="<?= $escape($group['description']) ?>" <?= $group['value'] === 'editor' ? 'selected' : '' ?>><?= $escape($group['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p id="create-user-group-hint" class="general-hint group-hint" aria-live="polite"></p>
                <p id="create-user-group-error" class="field-error" hidden></p>
            </div>
        </fieldset>
    </form>
    <footer class="dialog-actions">
        <button id="create-user-close" type="button" class="button button-secondary">Schließen</button>
        <button id="create-user-save" type="submit" form="create-user-form" class="button button-primary">Benutzer anlegen</button>
    </footer>
</dialog>

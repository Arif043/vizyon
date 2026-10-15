<?php declare(strict_types=1); ?>
<form id="auth-form" method="post" action="<?= $escape($basePath) ?>/api/v1/auth/<?= $mode === 'login' ? 'login' : 'setup' ?>" hidden>
    <fieldset id="form-fields">
        <legend class="sr-only"><?= $escape($title) ?></legend>
        <div id="full-name-field" class="field" <?= $mode === 'login' ? 'hidden' : '' ?>>
            <label for="full-name">Vollständiger Name</label>
            <input id="full-name" name="fullName" type="text" autocomplete="name" maxlength="200" <?= $mode === 'login' ? 'disabled' : 'required' ?>>
        </div>
        <div class="field">
            <label for="username">Benutzername</label>
            <input id="username" name="username" type="text" autocomplete="username" minlength="3" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,63}" autocapitalize="none" spellcheck="false" aria-describedby="username-hint" required>
            <p id="username-hint" class="field-hint">3–64 Zeichen: Buchstaben, Zahlen, Punkt, Unterstrich oder Bindestrich. Keine E-Mail-Adresse.</p>
        </div>
        <div class="field">
            <label for="password">Passwort</label>
            <div class="password-field">
                <input id="password" name="password" type="password" autocomplete="<?= $mode === 'login' ? 'current-password' : 'new-password' ?>" aria-describedby="password-hint" required>
                <button class="password-toggle" type="button" aria-controls="password" aria-label="Passwort anzeigen" aria-pressed="false">Anzeigen</button>
            </div>
            <p id="password-hint" class="field-hint"><?= $mode === 'login' ? 'Verwende das Passwort deines CMS-Kontos.' : 'Mindestens 12 Zeichen, maximal 72 Bytes.' ?></p>
        </div>
        <div id="group-field" class="field" hidden>
            <label for="user-group">Gruppe</label>
            <select id="user-group" name="group" disabled>
                <?php foreach (\Vizyon\Feature\Auth\Model\UserGroup::options() as $group): ?>
                <option value="<?= $escape($group['value']) ?>" <?= $group['value'] === 'editor' ? 'selected' : '' ?>><?= $escape($group['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button id="submit-button" class="button button-primary" type="submit"><?= $mode === 'login' ? 'Anmelden' : 'Zugang erstellen' ?><span aria-hidden="true">→</span></button>
    </fieldset>
    <p class="form-caption" id="form-caption"><?= $mode === 'login' ? 'Dein Zugang zur Website-Verwaltung.' : 'Der erste Zugang erhält Administratorrechte.' ?></p>
</form>

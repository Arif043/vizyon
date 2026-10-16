<?php declare(strict_types=1); ?>
<section data-panel="general" aria-labelledby="area-title">
    <?php require __DIR__ . '/general.php'; ?>
</section>
<section data-panel="content" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/content.php'; ?>
</section>
<section data-panel="statistics" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/statistics.php'; ?>
</section>
<section data-panel="popups" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/campaigns.php'; ?>
</section>
<section data-panel="users" aria-labelledby="area-title" hidden>
    <div class="users-toolbar">
        <div class="users-summary">
            <p id="user-count" class="users-count" hidden></p>
            <p class="muted users-access">Dein Zugang: <span id="user-username"></span> · <span id="account-role"></span></p>
        </div>
        <button id="add-user" type="button" class="button button-primary" aria-haspopup="dialog" aria-controls="create-user-dialog" hidden>Benutzer anlegen</button>
    </div>
    <div id="user-management" hidden>
        <h2 class="sr-only">Benutzer bearbeiten</h2>
        <p id="users-loading" class="cms-notice" role="status" hidden>Benutzer werden geladen …</p>
        <div id="users-error" class="cms-notice cms-error" role="alert" hidden><p id="users-error-message"></p><button id="users-retry" class="button button-secondary" type="button">Erneut versuchen</button></div>
        <p id="users-empty" class="cms-notice" hidden>Keine Benutzer auf dieser Seite. Lege einen Benutzer an oder gehe zur vorherigen Seite.</p>
        <p id="users-success" role="status" hidden></p>
        <div id="users-list"></div>
        <nav id="users-pagination" class="user-pagination" aria-label="Benutzerseiten" hidden><button id="users-previous" class="button button-secondary" type="button">Zurück</button><span id="users-page"></span><button id="users-next" class="button button-secondary" type="button">Weiter</button></nav>
    </div>
    <?php require __DIR__ . '/user-creation.php'; ?>
</section>
<section data-panel="settings" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/robots.php'; ?>
    <p class="muted">Der Import der Inhaltskonfiguration ist noch nicht implementiert.</p>
</section>

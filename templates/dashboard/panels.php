<?php declare(strict_types=1); ?>
<section data-panel="general" aria-labelledby="area-title">
    <?php require __DIR__ . '/general.php'; ?>
</section>
<section data-panel="content" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/content.php'; ?>
</section>
<section data-panel="blogs" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/blogs.php'; ?>
</section>
<section data-panel="statistics" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/statistics.php'; ?>
</section>
<section data-panel="popups" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/campaigns.php'; ?>
</section>
<section data-panel="funnels" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/funnel-forms.php'; ?>
</section>
<section data-panel="emails" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/emails.php'; ?>
</section>
<section data-panel="appointments" aria-labelledby="area-title" hidden>
    <?php require __DIR__ . '/appointments.php'; ?>
</section>
<section data-panel="users" aria-labelledby="area-title" hidden>
    <p class="muted users-access">Dein Zugang: <span id="user-username"></span> · <span id="account-role"></span></p>
    <div id="user-management" hidden>
        <h2 class="sr-only">Benutzer bearbeiten</h2>
        <p id="users-loading" class="cms-notice" role="status" hidden>Benutzer werden geladen …</p>
        <div id="users-error" class="cms-notice cms-error" role="alert" hidden><p id="users-error-message"></p><button id="users-retry" class="button button-secondary" type="button">Erneut versuchen</button></div>
        <p id="users-success" role="status" hidden></p>
        <div id="users-split" class="split" data-view="overview">
            <div class="pane-list">
                <div class="pane-toolbar">
                    <p id="user-count" class="users-count" hidden></p>
                    <button id="add-user" type="button" class="button button-primary" aria-haspopup="dialog" aria-controls="create-user-dialog" hidden>Benutzer anlegen</button>
                </div>
                <?php require __DIR__ . '/group-help.php'; ?>
                <p id="users-empty" class="cms-notice" hidden>Keine Benutzer auf dieser Seite. Lege einen Benutzer an oder gehe zur vorherigen Seite.</p>
                <ul id="users-index" class="users-index" aria-label="Benutzer"></ul>
                <nav id="users-pagination" class="user-pagination" aria-label="Benutzerseiten" hidden><button id="users-previous" class="button button-secondary" type="button">Zurück</button><span id="users-page"></span><button id="users-next" class="button button-secondary" type="button">Weiter</button></nav>
            </div>
            <div class="pane-detail">
                <button id="users-back" class="pane-back button-quiet" type="button"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>Alle Benutzer</button>
                <p class="pane-placeholder">Wähle links einen Benutzer, um Name, Gruppe, Passwort oder API-Zugänge zu bearbeiten.</p>
                <div id="users-list"></div>
            </div>
        </div>
    </div>
    <?php require __DIR__ . '/user-creation.php'; ?>
</section>

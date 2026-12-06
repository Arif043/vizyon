<?php declare(strict_types=1); ?>
<div id="appointments">
    <nav class="appointment-tabs" aria-label="Termine verwalten">
        <a id="appointment-tab-bookings" href="#appointments" data-appointment-link>Buchungen</a>
        <a id="appointment-tab-hours" href="#appointments/hours" data-appointment-link>Öffnungszeiten</a>
        <a id="appointment-tab-types" href="#appointments/types" data-appointment-link>Terminarten</a>
        <a id="appointment-tab-staff" href="#appointments/staff" data-appointment-link>Mitarbeiter</a>
        <a id="appointment-tab-settings" href="#appointments/settings" data-appointment-link>Einstellungen</a>
    </nav>
    <p id="appointment-loading" class="cms-notice" role="status" hidden>Termine werden geladen …</p>
    <div id="appointment-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="appointment-error-message"></p><ul id="appointment-error-fields"></ul>
        <button id="appointment-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        <button id="appointment-reload" type="button" class="button button-secondary" hidden>Neu laden</button>
    </div>
    <p id="appointment-success" role="status" hidden></p>
    <?php require __DIR__ . '/appointment-bookings.php'; ?>
    <?php require __DIR__ . '/appointment-hours.php'; ?>
    <?php require __DIR__ . '/appointment-types.php'; ?>
    <?php require __DIR__ . '/appointment-staff.php'; ?>
    <?php require __DIR__ . '/appointment-settings.php'; ?>
</div>

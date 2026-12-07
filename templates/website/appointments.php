<?php declare(strict_types=1);
/** Booking widget; expects $basePath, $locale and $escape, optionally $privacyUrl and $appointmentService (a type id to preselect). */
$privacyUrl ??= null; $appointmentService ??= null;
?>
<section class="appointment-booking" data-public-appointments data-base-path="<?= $escape($basePath) ?>" data-locale="<?= $escape($locale) ?>"
    <?= $appointmentService === null ? '' : 'data-service="' . $escape((string) $appointmentService) . '"' ?> aria-labelledby="appointment-booking-heading">
    <h2 id="appointment-booking-heading">Termin buchen</h2>
    <p data-appointment="loading" role="status">Termine werden geladen …</p>
    <div data-appointment="error" class="appointment-booking-error" role="alert" tabindex="-1" hidden>
        <p data-appointment="error-message"></p><ul data-appointment="errors" class="appointment-booking-errors"></ul>
        <button data-appointment="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-appointment="unavailable" hidden>Derzeit können keine Termine online gebucht werden. Bitte nimm direkt Kontakt auf.</p>
    <form data-appointment="form" novalidate hidden>
        <fieldset data-appointment="services" class="appointment-booking-step">
            <legend>1. Terminart</legend>
            <div data-appointment="service-list" class="appointment-booking-choices"></div>
        </fieldset>
        <fieldset id="public-appointment-times" data-appointment="times" class="appointment-booking-step" tabindex="-1" aria-describedby="public-appointment-start-error">
            <legend>2. Tag und Uhrzeit</legend>
            <div class="appointment-booking-week">
                <button data-appointment="previous" class="button button-secondary" type="button">Frühere Tage</button>
                <p data-appointment="range" role="status"></p>
                <button data-appointment="next" class="button button-secondary" type="button">Spätere Tage</button>
            </div>
            <p data-appointment="zone" class="appointment-booking-hint" hidden></p>
            <p data-appointment="empty" hidden>In diesem Zeitraum ist nichts frei. Bitte spätere Tage ansehen.</p>
            <div data-appointment="days" class="appointment-booking-days"></div>
            <p id="public-appointment-start-error" data-appointment="start-error" class="appointment-booking-error" hidden></p>
        </fieldset>
        <fieldset data-appointment="contact" class="appointment-booking-step">
            <legend>3. Deine Angaben</legend>
            <p id="public-appointment-help" class="appointment-booking-hint">Bitte keine Gesundheitsdaten oder andere sensible Angaben eintragen. Die Bestätigung kommt per E-Mail.</p>
            <div><label for="public-appointment-name">Name</label>
                <input id="public-appointment-name" data-appointment="name" autocomplete="name" required minlength="2" maxlength="100" aria-describedby="public-appointment-name-error">
                <p id="public-appointment-name-error" data-appointment="name-error" class="appointment-booking-error" hidden></p></div>
            <div><label for="public-appointment-email">E-Mail</label>
                <input id="public-appointment-email" data-appointment="email" type="email" autocomplete="email" required maxlength="254" aria-describedby="public-appointment-email-error">
                <p id="public-appointment-email-error" data-appointment="email-error" class="appointment-booking-error" hidden></p></div>
            <div><label for="public-appointment-phone">Telefon (optional)</label>
                <input id="public-appointment-phone" data-appointment="phone" type="tel" autocomplete="tel" maxlength="40" aria-describedby="public-appointment-phone-error">
                <p id="public-appointment-phone-error" data-appointment="phone-error" class="appointment-booking-error" hidden></p></div>
            <div><label for="public-appointment-message">Nachricht (optional)</label>
                <textarea id="public-appointment-message" data-appointment="message" rows="4" maxlength="2000" aria-describedby="public-appointment-help public-appointment-message-error"></textarea>
                <p id="public-appointment-message-error" data-appointment="message-error" class="appointment-booking-error" hidden></p></div>
            <div class="appointment-booking-trap" aria-hidden="true"><label for="public-appointment-website">Website</label>
                <input id="public-appointment-website" data-appointment="website" tabindex="-1" autocomplete="off"></div>
            <label class="appointment-booking-consent"><input id="public-appointment-privacy" data-appointment="privacy" type="checkbox" required aria-describedby="public-appointment-privacy-error">
                <span>Ich bin einverstanden, dass meine Angaben zur Terminvereinbarung gespeichert werden.<?php if ($privacyUrl !== null): ?> <a href="<?= $escape($privacyUrl) ?>">Datenschutzhinweise</a><?php endif; ?></span></label>
            <p id="public-appointment-privacy-error" data-appointment="privacy-error" class="appointment-booking-error" hidden></p>
            <p data-appointment="summary" class="appointment-booking-summary" role="status"></p>
            <button data-appointment="submit" class="button button-primary" type="submit">Verbindlich buchen</button>
        </fieldset>
    </form>
    <div data-appointment="success" class="appointment-booking-success" role="status" tabindex="-1" hidden>
        <p data-appointment="success-text"></p>
        <button data-appointment="again" class="button button-secondary" type="button">Weiteren Termin buchen</button>
    </div>
    <noscript><p>Zum Buchen eines Termins bitte JavaScript aktivieren.</p></noscript>
</section>

<?php declare(strict_types=1);
/** Cancel page for visitors; the token is read from the URL fragment by JavaScript and sent only to the API. */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Termin absagen</title>
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/appointment-booking.css">
<script type="module" src="<?= $escape($assetsPath) ?>/js/appointments/cancel.js"></script>
</head>
<body class="appointment-cancel-page">
<main class="appointment-booking" data-appointment-cancel data-base-path="<?= $escape($basePath) ?>" aria-labelledby="appointment-cancel-heading">
    <h1 id="appointment-cancel-heading">Termin absagen</h1>
    <p data-appointment="loading" role="status">Termin wird geladen …</p>
    <div data-appointment="error" class="appointment-booking-error" role="alert" tabindex="-1" hidden>
        <p data-appointment="error-message"></p>
        <button data-appointment="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div data-appointment="details" class="appointment-booking-details" hidden>
        <dl data-appointment="facts" class="appointment-booking-facts"></dl>
        <p data-appointment="state" role="status"></p>
        <button data-appointment="cancel" class="button button-primary" type="button" hidden>Termin verbindlich absagen</button>
        <p data-appointment="contact" hidden></p>
    </div>
    <noscript><p>Zum Absagen bitte JavaScript aktivieren oder direkt Kontakt aufnehmen.</p></noscript>
</main>
</body>
</html>

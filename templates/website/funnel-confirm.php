<?php declare(strict_types=1); /** Content of the page behind the e-mail link, shared with the thank-you block of a content page, whose page has its own h1. */
$confirmHeading ??= 'h1';
?>
<<?= $confirmHeading ?> id="funnel-step-title" data-download="heading">Bestätigung</<?= $confirmHeading ?>>
<p data-download="loading" role="status">Wird geladen …</p>
<div data-download="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
    <p data-download="error-message"></p>
    <button data-download="retry" class="button button-secondary" type="button">Erneut versuchen</button>
</div>
<div data-download="details" class="download-offer" hidden>
    <h2 data-download="title"></h2>
    <p data-download="facts" class="download-offer-hint"></p>
    <p data-download="explain">Mit dem Klick bestätigst du deine E-Mail-Adresse.</p>
    <button data-download="download" class="button button-primary" type="button">Datei herunterladen</button>
    <p data-download="done" class="download-offer-success" tabindex="-1" hidden>Danke, deine E-Mail-Adresse ist bestätigt. Der Download hat begonnen.</p>
</div>
<div data-download="next" hidden></div>
<noscript><p>Zum Bestätigen bitte JavaScript aktivieren.</p></noscript>

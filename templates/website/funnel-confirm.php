<?php declare(strict_types=1); /** Content of the page behind the e-mail link, shared with the thank-you block of a content page, whose page has its own h1. */
$confirmHeading ??= 'h1';
?>
<<?= $confirmHeading ?> id="funnel-step-title" data-funnel-part="heading">Bestätigung</<?= $confirmHeading ?>>
<p data-funnel-part="loading" role="status">Wird geladen …</p>
<div data-funnel-part="error" class="funnels-error" role="alert" tabindex="-1" hidden>
    <p data-funnel-part="error-message"></p>
    <button data-funnel-part="retry" class="button button-secondary" type="button">Erneut versuchen</button>
</div>
<div data-funnel-part="details" class="funnel-card" hidden>
    <h2 data-funnel-part="title"></h2>
    <p data-funnel-part="facts" class="funnel-hint"></p>
    <p data-funnel-part="explain">Mit dem Klick bestätigst du deine E-Mail-Adresse.</p>
    <button data-funnel-part="confirm" class="button button-primary" type="button">Datei herunterladen</button>
    <p data-funnel-part="done" class="funnel-success" tabindex="-1" hidden>Danke, deine E-Mail-Adresse ist bestätigt. Der Download hat begonnen.</p>
</div>
<div data-funnel-part="next" hidden></div>
<noscript><p>Zum Bestätigen bitte JavaScript aktivieren.</p></noscript>

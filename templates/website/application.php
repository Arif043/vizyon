<?php declare(strict_types=1);
/**
 * The application form of an application funnel, on a content page or the built-in page.
 * Expects $applicationOffer (an offer id), $basePath, $locale and $escape. Optional: $privacyUrl. Needs css/downloads.css.
 */
$privacyUrl ??= null; $funnelAssets ??= $basePath . '/assets/vizyon';
?>
<section class="download-offers funnel-step" data-application data-offer="<?= $escape($applicationOffer) ?>" data-base-path="<?= $escape($basePath) ?>"
    <?= $privacyUrl === null ? '' : 'data-privacy-url="' . $escape((string) $privacyUrl) . '"' ?> aria-labelledby="application-heading">
    <h2 id="application-heading">Bewerbung</h2>
    <p data-application-part="loading" role="status">Die Bewerbung wird geladen …</p>
    <div data-application-part="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
        <p data-application-part="error-message"></p>
        <button data-application-part="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-application-part="empty" hidden>Derzeit sind keine Bewerbungen möglich.</p>
    <form data-application-part="form" class="application-form" novalidate hidden></form>
    <div data-application-part="result" class="download-offer-success" tabindex="-1" hidden></div>
    <noscript><p>Zum Bewerben bitte JavaScript aktivieren.</p></noscript>
</section>
<div data-application-booking hidden>
    <link rel="stylesheet" href="<?= $escape($funnelAssets) ?>/css/appointments.css">
    <?php require __DIR__ . '/appointments.php'; ?>
    <script type="module" src="<?= $escape($funnelAssets) ?>/js/appointments/public.js"></script>
</div>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/applications/public.js"></script>

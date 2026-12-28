<?php declare(strict_types=1);
/**
 * Download offers for the website; expects $basePath, $locale and $escape.
 * Optional: $downloadOffer (an offer id to show only that one), $downloadsHeading and $privacyUrl (linked under every form).
 * On an offer's own page the split-test variant of $downloadPage is passed on, so requests count for the heading shown.
 * Needs css/downloads.css and the module js/downloads/public.js.
 */
$downloadOffer ??= null; $downloadsHeading ??= 'Downloads'; $privacyUrl ??= null;
$downloadVariant ??= is_array($downloadPage ?? null) ? ($downloadPage['variant'] ?? null) : null;
?>
<section class="download-offers" data-public-downloads data-base-path="<?= $escape($basePath) ?>" data-locale="<?= $escape($locale) ?>"
    <?= $downloadOffer === null ? '' : 'data-offer="' . $escape((string) $downloadOffer) . '"' ?>
    <?= in_array($downloadVariant, ['a', 'b'], true) ? 'data-variant="' . $downloadVariant . '"' : '' ?>
    <?= $privacyUrl === null ? '' : 'data-privacy-url="' . $escape((string) $privacyUrl) . '"' ?> aria-labelledby="download-offers-heading">
    <h2 id="download-offers-heading"><?= $escape($downloadsHeading) ?></h2>
    <p data-download="loading" role="status">Downloads werden geladen …</p>
    <div data-download="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
        <p data-download="error-message"></p>
        <button data-download="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-download="empty" hidden>Derzeit gibt es hier keine Downloads.</p>
    <ul data-download="list" class="download-offers-list" role="list" hidden></ul>
    <noscript><p>Zum Herunterladen bitte JavaScript aktivieren.</p></noscript>
</section>

<?php declare(strict_types=1);
/**
 * Download offers for the website; expects $basePath, $locale and $escape.
 * Optional: $downloadOffer (an offer id to show only that one), $downloadsHeading and $privacyUrl (linked under every form).
 * $downloadsKind = 'newsletter' shows newsletter sign-ups without a file instead of downloads.
 * On an offer's own page the hook of $downloadPage is passed on, so views and requests count for the heading shown.
 * Forms anywhere else count for the hook named in $downloadOffer ("<offer>:<hook>", as the download field stores it)
 * or in $downloadHook, else for the standard hook.
 * Needs css/downloads.css and the module js/downloads/public.js.
 */
$downloadOffer ??= null; $privacyUrl ??= null;
$downloadsSignUp = ($downloadsKind ?? null) === 'newsletter' || (is_array($downloadPage ?? null) && ($downloadPage['newsletterOnly'] ?? false));
$downloadsHeading ??= $downloadsSignUp ? 'Newsletter' : 'Downloads';
$downloadHook ??= is_array($downloadPage ?? null) ? ($downloadPage['hook'] ?? null) : null;
// The download field of posts and sections stores "<offer>" or "<offer>:<hook>".
[$offerId, $hookId] = array_pad(explode(':', (string) $downloadOffer, 2), 2, null);
$hookId ??= $downloadHook;
?>
<section class="download-offers" data-public-downloads data-base-path="<?= $escape($basePath) ?>" data-locale="<?= $escape($locale) ?>"
    <?= $downloadsSignUp ? 'data-kind="newsletter"' : '' ?>
    <?= $downloadOffer === null ? '' : 'data-offer="' . $escape($offerId) . '"' ?>
    <?= $hookId === null ? '' : 'data-hook="' . $escape((string) $hookId) . '"' ?>
    <?= $privacyUrl === null ? '' : 'data-privacy-url="' . $escape((string) $privacyUrl) . '"' ?> aria-labelledby="download-offers-heading">
    <h2 id="download-offers-heading"><?= $escape($downloadsHeading) ?></h2>
    <p data-download="loading" role="status"><?= $downloadsSignUp ? 'Anmeldung wird geladen …' : 'Downloads werden geladen …' ?></p>
    <div data-download="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
        <p data-download="error-message"></p>
        <button data-download="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-download="empty" hidden><?= $downloadsSignUp ? 'Derzeit ist hier keine Anmeldung möglich.' : 'Derzeit gibt es hier keine Downloads.' ?></p>
    <ul data-download="list" class="download-offers-list" role="list" hidden></ul>
    <noscript><p><?= $downloadsSignUp ? 'Zum Anmelden' : 'Zum Herunterladen' ?> bitte JavaScript aktivieren.</p></noscript>
</section>

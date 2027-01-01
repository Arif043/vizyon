<?php declare(strict_types=1);
/**
 * Funnels for the website; expects $basePath, $locale and $escape.
 * Optional: $funnelId (a funnel id to show only that one), $funnelsHeading and $privacyUrl (linked under every form).
 * $funnelsKind = 'newsletter' shows newsletter sign-ups without a file instead of the funnels with a file.
 * On a funnel's own page the hook of $funnelPage is passed on, so views and requests count for the heading shown.
 * Forms anywhere else count for the hook named in $funnelId ("<funnel>:<hook>", as the download field stores it)
 * or in $funnelHookId, else for the standard hook.
 * Needs css/funnels.css and the module js/funnels/public.js.
 */
$funnelId ??= null; $privacyUrl ??= null;
$funnelsSignUp = ($funnelsKind ?? null) === 'newsletter' || (is_array($funnelPage ?? null) && ($funnelPage['newsletterOnly'] ?? false));
$funnelsHeading ??= $funnelsSignUp ? 'Newsletter' : 'Downloads';
$funnelHookId ??= is_array($funnelPage ?? null) ? ($funnelPage['hook'] ?? null) : null;
// The download field of posts and sections stores "<funnel>" or "<funnel>:<hook>".
[$chosenId, $hookId] = array_pad(explode(':', (string) $funnelId, 2), 2, null);
$hookId ??= $funnelHookId;
?>
<section class="funnels" data-public-funnels data-base-path="<?= $escape($basePath) ?>" data-locale="<?= $escape($locale) ?>"
    <?= $funnelsSignUp ? 'data-kind="newsletter"' : '' ?>
    <?= $funnelId === null ? '' : 'data-funnel="' . $escape($chosenId) . '"' ?>
    <?= $hookId === null ? '' : 'data-hook="' . $escape((string) $hookId) . '"' ?>
    <?= $privacyUrl === null ? '' : 'data-privacy-url="' . $escape((string) $privacyUrl) . '"' ?> aria-labelledby="funnels-heading">
    <h2 id="funnels-heading"><?= $escape($funnelsHeading) ?></h2>
    <p data-funnel-part="loading" role="status"><?= $funnelsSignUp ? 'Anmeldung wird geladen …' : 'Downloads werden geladen …' ?></p>
    <div data-funnel-part="error" class="funnels-error" role="alert" tabindex="-1" hidden>
        <p data-funnel-part="error-message"></p>
        <button data-funnel-part="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-funnel-part="empty" hidden><?= $funnelsSignUp ? 'Derzeit ist hier keine Anmeldung möglich.' : 'Derzeit gibt es hier keine Downloads.' ?></p>
    <ul data-funnel-part="list" class="funnels-list" role="list" hidden></ul>
    <noscript><p><?= $funnelsSignUp ? 'Zum Anmelden' : 'Zum Herunterladen' ?> bitte JavaScript aktivieren.</p></noscript>
</section>

<?php declare(strict_types=1);
/**
 * The block of a funnel step on a page of "Inhalt" or a blog post: the sign-up form, the page after signing up, the
 * thank-you page or, on the bridge page of a hook, the way on to the form.
 * Include it in the templates of pages that funnels may use; it prints nothing without $funnelStep.
 * Expects $basePath, $locale and $escape. Optional: $privacyUrl. Needs css/downloads.css.
 */
if (!is_array($funnelStep ?? null)) return;
$funnelAssets ??= $basePath . '/assets/vizyon';
$welcome = $funnelStep['welcome'];
// A funnel template prints the contents of the hook itself ($funnelHook); the block then adds only the form.
if (!empty($funnelStep['templated'])) [$funnelStep['heading'], $funnelStep['intro']] = ['', ''];
?>
<?php if ($funnelStep['step'] === 'optin' && $funnelStep['sale']): ?>
<section class="download-offers funnel-step" data-funnel-page="optin" data-offer="<?= $escape($funnelStep['offer']) ?>" data-hook="<?= $escape($funnelStep['hook']) ?>" data-base-path="<?= $escape($basePath) ?>" aria-label="Bestellen">
    <?php if ($funnelStep['heading'] !== ''): ?><p class="funnel-step-heading"><?= nl2br($escape($funnelStep['heading'])) ?></p><?php endif; ?>
    <?php if ($funnelStep['intro'] !== ''): ?><p><?= $escape($funnelStep['intro']) ?></p><?php endif; ?>
    <a class="button button-primary" data-funnel-next href="<?= $escape($basePath . '/order/' . $funnelStep['offer'] . '?h=' . $funnelStep['hook']) ?>">Jetzt bestellen</a>
</section>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/funnel-page.js"></script>
<?php elseif ($funnelStep['step'] === 'optin'): ?>
<?php if ($funnelStep['heading'] !== '' || $funnelStep['intro'] !== ''): ?>
<div class="download-offers funnel-step">
    <?php if ($funnelStep['heading'] !== ''): ?><p class="funnel-step-heading"><?= nl2br($escape($funnelStep['heading'])) ?></p><?php endif; ?>
    <?php if ($funnelStep['intro'] !== ''): ?><p><?= $escape($funnelStep['intro']) ?></p><?php endif; ?>
</div>
<?php endif; ?>
<?php
    $downloadOffer = $funnelStep['offer']; $downloadHook = $funnelStep['hook'];
    $downloadsHeading = $funnelStep['application'] ? 'Jetzt eintragen' : ($funnelStep['newsletterOnly'] ? 'Jetzt anmelden' : 'Jetzt kostenlos anfordern');
    require __DIR__ . '/downloads.php';
?>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/public.js"></script>
<?php elseif ($funnelStep['step'] === 'bridge'): ?>
<section class="download-offers funnel-step" data-funnel-page="bridge" data-offer="<?= $escape($funnelStep['offer']) ?>" data-hook="<?= $escape($funnelStep['hook']) ?>" data-base-path="<?= $escape($basePath) ?>" aria-label="Nächster Schritt">
    <a class="button button-primary" data-funnel-next href="<?= $escape($funnelStep['target']) ?>">Weiter zu „<?= $escape($funnelStep['title']) ?>“</a>
</section>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/funnel-page.js"></script>
<?php elseif ($funnelStep['step'] === 'apply'): ?>
<?php $applicationOffer = $funnelStep['offer']; require __DIR__ . '/application.php'; ?>
<?php elseif ($funnelStep['step'] === 'prepare'): ?>
<section class="download-offers funnel-step" data-funnel-page="prepare" data-offer="<?= $escape($funnelStep['offer']) ?>" data-base-path="<?= $escape($basePath) ?>" aria-labelledby="funnel-step-title">
    <h2 id="funnel-step-title"><?= $escape($funnelStep['prepare']['prepareHeading']) ?></h2>
    <p class="application-text"><?= $escape($funnelStep['prepare']['prepareText']) ?></p>
</section>
<?php if ($funnelStep['booking']): ?>
<link rel="stylesheet" href="<?= $escape($funnelAssets) ?>/css/appointments.css">
<?php
    $appointmentService = $funnelStep['prepare']['service'] ?: null;
    require __DIR__ . '/appointments.php';
?>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/appointments/public.js"></script>
<?php endif; ?>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/funnel-page.js"></script>
<?php elseif ($funnelStep['step'] === 'welcome'): ?>
<section class="download-offers funnel-step" data-funnel-page="welcome" data-offer="<?= $escape($funnelStep['offer']) ?>" data-base-path="<?= $escape($basePath) ?>" aria-labelledby="funnel-step-title">
    <h2 id="funnel-step-title">Fast geschafft: Bitte bestätige deine E-Mail-Adresse</h2>
    <p>Wir haben dir einen Link geschickt. Öffne die E-Mail und tippe auf den Link. Keine E-Mail da? Bitte auch im Spam-Ordner nachsehen.</p>
    <?php if ($welcome !== null): ?>
    <div class="download-offer-success">
        <h3><?= $escape($welcome['heading']) ?></h3>
        <?php if ($welcome['text'] !== ''): ?><p><?= $escape($welcome['text']) ?></p><?php endif; ?>
        <a class="button button-primary" data-funnel-offer href="<?= $escape(str_starts_with($welcome['url'], '/') ? $basePath . $welcome['url'] : $welcome['url']) ?>"><?= $escape($welcome['label']) ?></a>
    </div>
    <?php endif; ?>
</section>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/funnel-page.js"></script>
<?php else: ?>
<section class="download-offers funnel-step" data-download-confirm data-optional data-offer="<?= $escape($funnelStep['offer']) ?>" data-base-path="<?= $escape($basePath) ?>" aria-labelledby="funnel-step-title" hidden>
    <?php $confirmHeading = 'h2'; require __DIR__ . '/funnel-confirm.php'; ?>
</section>
<script type="module" src="<?= $escape($funnelAssets) ?>/js/downloads/confirm.js"></script>
<?php endif; ?>

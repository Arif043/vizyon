<?php declare(strict_types=1);
/**
 * The block of a funnel page's station: sign-up form, confirmation, order, offer, application or the way on from a
 * bridge page. Every funnel page template includes it with `require $funnelStation;`. Expects what Vizyon passes to
 * funnel pages: $page, $funnel, $station, $target, $basePath, $locale, $funnelAssets and $escape.
 * Optional: $privacyUrl. Needs css/funnels.css.
 */
$role = $page['role']; $funnelIdValue = $funnel['id']; $hookValue = $funnel['hook'];
$attributes = 'data-funnel="' . $escape($funnelIdValue) . '" data-hook="' . $escape($hookValue) . '" data-base-path="' . $escape($basePath) . '"';
$money = static fn (int $cents): string => number_format($cents / 100, 2, ',', '.') . ' €';
$link = static fn (string $url): string => str_starts_with($url, '/') ? $basePath . $url : $url;
?>
<div id="formular" class="funnel-station">
<?php if ($role === 'optin'): ?>
    <?php
        $funnelId = $funnelIdValue; $funnelHookId = $hookValue; $funnelsKind = $funnel['newsletterOnly'] && !$funnel['application'] ? 'newsletter' : null;
        $funnelsHeading = $funnel['application'] ? 'Jetzt eintragen' : ($funnel['newsletterOnly'] ? 'Jetzt anmelden' : 'Jetzt kostenlos anfordern');
        require dirname(__DIR__) . '/funnels.php';
    ?>
    <script type="module" src="<?= $escape($funnelAssets) ?>/js/funnels/public.js"></script>
<?php elseif ($role === 'bridge'): ?>
    <section class="funnels funnel-step" data-funnel-page="bridge" <?= $attributes ?> aria-label="Nächster Schritt">
        <?php if ($target !== ''): ?><a class="button button-primary" data-funnel-next href="<?= $escape($target) ?>"><?= $escape(trim((string) ($page['values']['button'] ?? '')) ?: 'Weiter') ?></a><?php endif; ?>
    </section>
<?php elseif ($role === 'thanks' && $funnel['sale']): ?>
    <?php $data = $station; require dirname(__DIR__) . '/sale/thanks.php'; ?>
<?php elseif ($role === 'thanks'): ?>
    <section class="funnels funnel-step" data-funnel-confirm data-optional <?= $attributes ?> aria-labelledby="funnel-step-title" hidden>
        <?php $confirmHeading = 'h2'; require dirname(__DIR__) . '/funnel-confirm.php'; ?>
    </section>
    <script type="module" src="<?= $escape($funnelAssets) ?>/js/funnels/confirm.js"></script>
<?php elseif ($role === 'sales'): ?>
    <section class="funnels funnel-step" data-funnel-page="optin" <?= $attributes ?> aria-label="Bestellen">
        <?php $data = $station; require dirname(__DIR__) . '/sale/order.php'; ?>
    </section>
<?php elseif ($role === 'upsell' || $role === 'downsell'): ?>
    <?php $data = $station; require dirname(__DIR__) . '/sale/offer.php'; ?>
<?php elseif ($role === 'apply'): ?>
    <?php $applicationFunnelId = $funnelIdValue; require dirname(__DIR__) . '/application.php'; ?>
<?php endif; ?>
<?php if (in_array($role, ['bridge', 'sales'], true)): ?><script type="module" src="<?= $escape($funnelAssets) ?>/js/funnels/funnel-page.js"></script><?php endif; ?>
</div>

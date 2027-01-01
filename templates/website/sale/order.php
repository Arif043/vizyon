<?php declare(strict_types=1);
/** Order form: product, optional order bump, contact, consents and the binding button. */
$sale = $data['sale']; $input = $data['input']; $errors = $data['errors'];
$error = static fn (string $key): string => isset($errors[$key]) ? '<p class="download-offers-error" id="order-' . $key . '-error">' . $escape($errors[$key]) . '</p>' : '';
$checked = static fn (string $key): string => isset($input[$key]) ? ' checked' : '';
?>
<h1>Bestellung</h1>
<?php if (!$data['available']): ?><p role="status">Bestellen ist gerade nicht möglich. Bitte später erneut versuchen.</p><?php return; endif; ?>
<section aria-labelledby="order-product">
    <h2 id="order-product"><?= $escape($data['product']['name']) ?></h2>
    <?php if ($data['product']['description'] !== ''): ?><p class="sale-text"><?= $escape($data['product']['description']) ?></p><?php endif; ?>
    <p class="sale-price"><strong><?= $money($data['product']['cents']) ?></strong> <span><?= $escape($data['product']['taxNote']) ?></span></p>
</section>
<?php if ($errors !== []): ?><p class="download-offers-error" role="alert">Bitte die markierten Felder prüfen.</p><?php endif; ?>
<form class="sale-form" method="post" action="<?= $escape($basePath . '/order/' . $data['offer']->id()) ?>">
    <?php foreach ($data['hidden'] as $key => $value): ?><input type="hidden" name="<?= $escape($key) ?>" value="<?= $escape($value) ?>"><?php endforeach; ?>
    <div class="download-offer-field"><label for="order-name">Name</label>
        <input id="order-name" name="name" autocomplete="name" maxlength="100" required value="<?= $escape($input['name'] ?? '') ?>"><?= $error('name') ?></div>
    <div class="download-offer-field"><label for="order-email">E-Mail-Adresse</label>
        <input id="order-email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= $escape($input['email'] ?? '') ?>"><?= $error('email') ?></div>
    <div class="download-offer-trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off" aria-label="Website"></div>
    <?php if ($data['bump'] !== null): ?>
    <div class="sale-bump">
        <label class="download-offer-consent" for="order-bump"><input type="checkbox" id="order-bump" name="bump" value="1"<?= $checked('bump') ?>>
            <span><strong>Ja, zusätzlich: <?= $escape($data['bump']['name']) ?> für <?= $money($data['bump']['cents']) ?></strong> <?= $escape($data['bump']['taxNote']) ?></span></label>
        <?php if (($sale['bumpText'] ?: $data['bump']['description']) !== ''): ?><p class="sale-text"><?= $escape($sale['bumpText'] ?: $data['bump']['description']) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($data['newsletterText'] !== ''): ?>
    <label class="download-offer-consent" for="order-newsletter"><input type="checkbox" id="order-newsletter" name="newsletter" value="1"<?= $checked('newsletter') ?>><span><?= $escape($data['newsletterText']) ?> (optional)</span></label>
    <?php endif; ?>
    <?php if ($sale['waiverText'] !== ''): ?>
    <label class="download-offer-consent" for="order-waiver"><input type="checkbox" id="order-waiver" name="waiver" value="1" required<?= $checked('waiver') ?>><span><?= $escape($sale['waiverText']) ?></span></label><?= $error('waiver') ?>
    <?php endif; ?>
    <?php if ($data['consentText'] !== ''): ?><p class="download-offer-hint"><?= $escape($data['consentText']) ?></p><?php endif; ?>
    <?php require __DIR__ . '/legal.php'; ?>
    <p class="download-offer-hint">Mit der Zusatzauswahl erhöht sich der Gesamtpreis entsprechend. Bezahlt wird auf der Seite des Zahlungsanbieters.</p>
    <button class="button button-primary" type="submit"><?= $escape($sale['orderButton']) ?></button>
</form>
<div data-funnel-page="order" data-offer="<?= $escape($data['offer']->id()) ?>" data-hook="<?= $escape($data['hidden']['h']) ?>" data-base-path="<?= $escape($basePath) ?>"></div>
<script type="module" src="<?= $escape($assetsPath) ?>/js/downloads/funnel-page.js"></script>

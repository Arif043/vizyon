<?php declare(strict_types=1);
/** Order form: product, optional order bump, contact, consents and the binding button. */
$sale = $data['sale'] ?? null; $input = $data['input'] ?? []; $errors = $data['errors'] ?? [];
$error = static fn (string $key): string => isset($errors[$key]) ? '<p class="funnels-error" id="order-' . $key . '-error">' . $escape($errors[$key]) . '</p>' : '';
$checked = static fn (string $key): string => isset($input[$key]) ? ' checked' : '';
?>
<?php if (empty($data['available'])): ?><p role="status">Bestellen ist gerade nicht möglich. Bitte später erneut versuchen.</p><?php return; endif; ?>
<?php if ($data['test']): ?><p class="sale-test" role="note"><strong>TESTZAHLUNG</strong> – es wird kein Geld bewegt.</p><?php endif; ?>
<section aria-labelledby="order-product">
    <h2 id="order-product"><?= $escape($data['product']['name']) ?></h2>
    <?php if ($data['product']['description'] !== ''): ?><p class="sale-text"><?= $escape($data['product']['description']) ?></p><?php endif; ?>
    <p class="sale-price"><strong><?= $money($data['product']['cents']) ?></strong> <span><?= $escape($data['product']['taxNote']) ?></span></p>
</section>
<?php if ($errors !== []): ?><p class="funnels-error" role="alert">Bitte die markierten Felder prüfen.</p><?php endif; ?>
<form class="sale-form" method="post" action="<?= $escape($basePath . '/api/v1/funnels/' . $funnel['id'] . '/order') ?>">
    <?php foreach ($data['hidden'] as $key => $value): ?><input type="hidden" name="<?= $escape($key) ?>" value="<?= $escape($value) ?>"><?php endforeach; ?>
    <div class="funnel-field"><label for="order-name">Name</label>
        <input id="order-name" name="name" autocomplete="name" maxlength="100" required value="<?= $escape($input['name'] ?? '') ?>"><?= $error('name') ?></div>
    <div class="funnel-field"><label for="order-email">E-Mail-Adresse</label>
        <input id="order-email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= $escape($input['email'] ?? '') ?>"><?= $error('email') ?></div>
    <div class="funnel-trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off" aria-label="Website"></div>
    <?php if ($data['bump'] !== null): ?>
    <div class="sale-bump">
        <label class="funnel-consent" for="order-bump"><input type="checkbox" id="order-bump" name="bump" value="1"<?= $checked('bump') ?>>
            <span><strong>Ja, zusätzlich: <?= $escape($data['bump']['name']) ?> für <?= $money($data['bump']['cents']) ?></strong> <?= $escape($data['bump']['taxNote']) ?></span></label>
        <?php if (($sale['bumpText'] ?: $data['bump']['description']) !== ''): ?><p class="sale-text"><?= $escape($sale['bumpText'] ?: $data['bump']['description']) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if ($data['newsletterText'] !== ''): ?>
    <label class="funnel-consent" for="order-newsletter"><input type="checkbox" id="order-newsletter" name="newsletter" value="1"<?= $checked('newsletter') ?>><span><?= $escape($data['newsletterText']) ?> (optional)</span></label>
    <?php endif; ?>
    <?php if ($sale['waiverText'] !== ''): ?>
    <label class="funnel-consent" for="order-waiver"><input type="checkbox" id="order-waiver" name="waiver" value="1" required<?= $checked('waiver') ?>><span><?= $escape($sale['waiverText']) ?></span></label><?= $error('waiver') ?>
    <?php endif; ?>
    <?php if ($data['consentText'] !== ''): ?><p class="funnel-hint"><?= $escape($data['consentText']) ?></p><?php endif; ?>
    <?php require __DIR__ . '/legal.php'; ?>
    <button class="button button-primary" type="submit"><?= $escape($sale['orderButton']) ?></button>
</form>

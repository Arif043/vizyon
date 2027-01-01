<?php declare(strict_types=1);
/** Body of the funnel template "Landingpage" (funnelTemplates.landing); the block of the station follows the hero. */
$values = $page['values'];
$benefits = array_filter([$values['benefit_one'] ?? null, $values['benefit_two'] ?? null, $values['benefit_three'] ?? null]);
$cover = (new \Vizyon\Feature\Content\Model\MediaValueResolver($page['media']))->image($values['cover'] ?? null);
?>
<section class="site-hero">
    <h1><?= nl2br($escape($values['heading'] ?? 'Landingpage')) ?></h1>
    <?php if (!empty($values['intro'])): ?><p class="site-lead"><?= $escape($values['intro']) ?></p><?php endif; ?>
    <?php if ($cover !== null): ?>
    <picture>
        <?php if ($cover['mobile'] !== null): ?><source media="(max-width: 767px)" srcset="<?= $escape($cover['mobile']['src']) ?>"><?php endif; ?>
        <img class="site-cover" src="<?= $escape($cover['src']) ?>" alt="<?= $escape($cover['alt']) ?>">
    </picture>
    <?php endif; ?>
    <?php if ($benefits !== []): ?>
    <ul class="site-list">
        <?php foreach ($benefits as $benefit): ?><li><?= $escape($benefit) ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if (!empty($values['button'])): ?><a class="button button-primary" href="#formular"><?= $escape($values['button']) ?></a><?php endif; ?>
</section>
<?php require $funnelStation; ?>

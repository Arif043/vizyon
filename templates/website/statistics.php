<?php declare(strict_types=1); ?>
<?php if (isset($analytics)): ?>
<section class="statistics-consent" data-website-statistics data-token="<?= $escape($analytics['token']) ?>"
    data-endpoint="<?= $escape($analytics['endpoint']) ?>" aria-label="Nutzungsstatistik">
    <label class="statistics-consent-label"><input type="checkbox" data-statistics="consent" aria-describedby="statistics-consent-help"> Nutzungsstatistik erlauben</label>
    <p id="statistics-consent-help">Erfasst Seitenaufrufe, Besuche, aktive Zeit und Scrolltiefe. Die Zustimmung gilt für diesen Browser-Tab und kann hier jederzeit widerrufen werden.</p>
    <p data-statistics="status" role="status">Ohne Zustimmung werden keine Statistikdaten gesendet.</p>
    <div data-statistics="error" hidden>
        <p role="alert">Die Messdaten konnten nicht gesendet werden.</p>
        <button class="button button-secondary" type="button" data-statistics="retry">Erneut versuchen</button>
    </div>
</section>
<link rel="stylesheet" href="<?= $escape($analytics['assetsPath']) ?>/css/statistics.css">
<script type="module" src="<?= $escape($analytics['assetsPath']) ?>/js/statistics/tracker.js"></script>
<?php endif; ?>

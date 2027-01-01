<?php declare(strict_types=1);
/** Shown until the gateway confirms the payment; the page reloads itself. */
?>
<h1>Zahlung wird bestätigt</h1>
<p role="status">Wir warten auf die Bestätigung des Zahlungsanbieters. Diese Seite lädt von selbst neu.</p>
<a class="button button-secondary" href="<?= $escape($basePath . "/api/v1/orders/{$data['token']}/next" . ($data['after'] === '' ? '' : "?after={$data['after']}")) ?>">Erneut prüfen</a>
<p class="funnel-hint">Bleibt es dabei, ist die Zahlung nicht abgeschlossen. Nach Zahlungseingang bekommst du die Bestätigung per E-Mail.</p>

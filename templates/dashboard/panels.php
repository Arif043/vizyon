<?php declare(strict_types=1); ?>
<section data-panel="general" aria-labelledby="area-title">
    <p class="muted">Die Inhaltskonfiguration ist noch nicht angebunden.</p>
</section>
<section data-panel="pages" aria-labelledby="area-title" hidden>
    <div class="cms-section"><p class="muted">Noch keine Seiten angebunden.</p><a href="#settings" data-area="settings" class="button button-secondary">Zu den Einstellungen</a></div>
</section>
<section data-panel="statistics" aria-labelledby="area-title" hidden>
    <p class="muted">Noch keine Statistikquelle eingerichtet.</p>
</section>
<section data-panel="users" aria-labelledby="area-title" hidden>
    <div class="cms-section"><h2>Dein Zugang</h2><p><span id="user-email"></span> · <span id="account-role"></span></p><p id="user-count" class="muted" hidden></p><a id="add-user" class="button button-primary" href="<?= $escape($basePath) ?>/register" data-app-link hidden>Benutzer anlegen</a></div>
    <p class="muted">Die Benutzerliste und Gruppenverwaltung sind noch nicht implementiert.</p>
</section>
<section data-panel="settings" aria-labelledby="area-title" hidden>
    <p class="muted">Der Import der Inhaltskonfiguration ist noch nicht implementiert.</p>
</section>

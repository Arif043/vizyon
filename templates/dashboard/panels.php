<?php declare(strict_types=1); ?>
<section data-panel="general" aria-labelledby="area-title">
    <div class="welcome-banner"><div><p class="eyebrow">BEREIT FÜR DEINE INHALTE</p><h2>Deine Website beginnt mit einer klaren Grundlage.</h2><p>Titel, Kontakt und Erscheinungsbild – hier laufen deine allgemeinen Website-Daten zusammen.</p></div><a href="#pages" data-area="pages" class="button button-primary">Zu den Seiten <span aria-hidden="true">→</span></a></div>
    <div class="section-heading"><h2>Website-Grundlagen</h2><span class="status-label">Konfiguration noch nicht angebunden</span></div>
    <div class="foundation-grid">
        <?php foreach (['Standardtitel' => 'Der Name deiner Website und der Standard für Seitentitel.', 'Allgemeine SEO' => 'Websiteweite Metadaten für Suchmaschinen.', 'Kontaktdaten' => 'E-Mail, Telefon und Adresse an einem Ort.', 'Öffnungszeiten' => 'Reguläre Zeiten und Hinweise für deine Besucher.', 'Farbschema' => 'Das Erscheinungsbild deines angebundenen Frontends.'] as $label => $description): ?>
        <article class="cms-card foundation-card"><span class="card-marker" aria-hidden="true"></span><h3><?= $escape($label) ?></h3><p><?= $escape($description) ?></p><span class="muted">Wird durch <code>general</code> definiert</span></article>
        <?php endforeach; ?>
    </div>
    <p class="context-note">Bearbeitbare Felder werden aus deiner Inhaltskonfiguration erzeugt. Der Konfigurationsimport und das Speichern dieser Inhalte werden im nächsten Schritt angebunden.</p>
</section>
<section data-panel="pages" aria-labelledby="area-title" hidden>
    <div class="cms-card empty-card"><span class="empty-symbol" aria-hidden="true">01</span><h2>Noch keine Seiten angebunden</h2><p>Seiten und ihre Sections werden in der Inhaltskonfiguration definiert. Sobald diese angebunden ist, findest du hier deine Seiten und ihre Beiträge.</p><a href="#settings" data-area="settings" class="button button-secondary">Zur Konfigurationsübersicht</a></div>
</section>
<section data-panel="statistics" aria-labelledby="area-title" hidden>
    <div class="cms-card empty-card"><span class="empty-symbol" aria-hidden="true">02</span><h2>Noch keine Statistik verfügbar</h2><p>Es ist noch keine Statistikquelle eingerichtet. Hier werden später Kennzahlen mit Zeitraum und Datenquelle angezeigt.</p><a href="#settings" data-area="settings" class="button button-secondary">Zu den Einstellungen</a></div>
</section>
<section data-panel="users" aria-labelledby="area-title" hidden>
    <div class="cms-card"><div class="section-heading"><h2>Dein Zugang</h2><span id="account-role" class="status-label"></span></div><p id="user-email"></p><p id="user-count" class="muted" hidden></p><a id="add-user" class="button button-primary" href="<?= $escape($basePath) ?>/register" data-app-link hidden>Benutzer anlegen <span aria-hidden="true">→</span></a></div>
    <div class="cms-card"><h2>Gruppen</h2><p>Gruppenverwaltung und die Benutzerliste sind noch nicht implementiert. Neue Zugänge können bereits von Administratoren angelegt werden.</p></div>
</section>
<section data-panel="settings" aria-labelledby="area-title" hidden>
    <div class="cms-card"><p class="eyebrow">DATENGETRIEBENES CMS</p><h2>Struktur im Code. Inhalte im CMS.</h2><p>Die Inhaltskonfiguration legt fest, welche Daten dein Team bearbeiten kann. Der Import ist noch nicht implementiert.</p><dl class="config-list"><div><dt><code>general</code></dt><dd>Websiteweite Werte und Metadaten</dd></div><div><dt><code>pages</code></dt><dd>Seiten, Titel, SEO und zugeordnete Sections</dd></div><div><dt><code>sections</code></dt><dd>Editierbare Texte, Bilder und weitere Elemente</dd></div></dl></div>
    <div class="cms-card"><h2>System</h2><dl class="config-list"><div><dt>Backend</dt><dd>PHP · Slim · Doctrine ORM</dd></div><div><dt>CMS-Theme</dt><dd>Rot / Weiß</dd></div><div><dt>Navigation</dt><dd>Native Fetch-API · ohne Neuladen</dd></div></dl></div>
</section>

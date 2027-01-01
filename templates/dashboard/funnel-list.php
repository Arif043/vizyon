<?php declare(strict_types=1); ?>
<section id="download-list" aria-labelledby="download-list-title" hidden>
    <header class="funnel-header">
        <h2 id="download-list-title" tabindex="-1">Funnels</h2>
        <a class="button button-primary" href="#downloads/new" data-download-link>Neuer Funnel</a>
    </header>
    <div id="download-list-empty" class="cms-notice" hidden>
        <p>Noch kein Funnel. Biete eine Datei gegen E-Mail-Adresse an oder sammle Newsletter-Anmeldungen.</p>
        <a class="button button-primary" href="#downloads/new" data-download-link>Neuer Funnel</a>
    </div>
    <div id="download-list-table">
        <p class="general-hint">Zahlen der letzten 30 Tage.</p>
        <div class="funnel-row funnel-row-head" aria-hidden="true"><span></span><span>Name</span><span>Besucher</span><span>Eingetragen</span><span>Bestätigt</span><span>Ziel</span></div>
        <ul id="download-rows" class="funnel-rows" aria-label="Funnels"></ul>
    </div>
    <p><a class="funnel-quiet-link" href="#downloads/contacts" data-download-link>Alle Kontakte</a></p>
    <section class="funnel-free" aria-labelledby="download-free-title">
        <header class="funnel-header">
            <h3 id="download-free-title">Freie Downloads</h3>
            <a class="button button-quiet" href="#downloads/free/new" data-download-link>Neuer freier Download</a>
        </header>
        <p class="general-hint">Dateien ohne E-Mail-Adresse. Hier wird nichts gemessen.</p>
        <p id="download-free-empty" class="general-hint" hidden>Noch keine freie Datei.</p>
        <ul id="download-free-list" class="campaign-list" aria-label="Freie Downloads"></ul>
    </section>
</section>
<section id="download-new" aria-labelledby="download-new-title" hidden>
    <a class="funnel-back" href="#downloads" data-download-link><?= $backIcon ?>Alle Funnels</a>
    <h2 id="download-new-title" tabindex="-1">Neuer Funnel</h2>
    <p>Womit gewinnst du die Adresse?</p>
    <ul class="funnel-kinds">
        <li><a class="funnel-card" href="#downloads/new/file" data-download-link><strong>Mit Datei (Lead-Magnet)</strong><span class="funnel-card-line">Besucher bekommen eine Datei gegen ihre E-Mail-Adresse.</span></a></li>
        <li><a class="funnel-card" href="#downloads/new/newsletter" data-download-link><strong>Nur Newsletter-Anmeldung</strong><span class="funnel-card-line">Ohne Datei, nur die Anmeldung zum Newsletter.</span></a></li>
    </ul>
</section>

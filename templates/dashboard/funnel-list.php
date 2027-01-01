<?php declare(strict_types=1); ?>
<section id="funnel-list" aria-labelledby="funnel-list-title" hidden>
    <header class="funnel-header">
        <h2 id="funnel-list-title" tabindex="-1">Funnels</h2>
        <a class="button button-primary" href="#funnels/new" data-funnel-link>Neuer Funnel</a>
    </header>
    <nav class="funnel-tabs" aria-label="Darstellung">
        <a id="funnel-list-tab-list" href="#funnels" data-funnel-link>Liste</a>
        <a id="funnel-list-tab-ladder" href="#funnels/ladder" data-funnel-link>Wertleiter</a>
    </nav>
    <div id="funnel-ladder" hidden></div>
    <div id="funnel-list-main">
    <div id="funnel-list-empty" class="cms-notice" hidden>
        <p>Noch kein Funnel. Biete eine Datei gegen E-Mail-Adresse an oder sammle Newsletter-Anmeldungen.</p>
        <a class="button button-primary" href="#funnels/new" data-funnel-link>Neuer Funnel</a>
    </div>
    <div id="funnel-list-table">
        <p class="general-hint">Zahlen der letzten 30 Tage.</p>
        <div class="funnel-row funnel-row-head" aria-hidden="true"><span></span><span>Name</span><span>Besucher</span><span>Eingetragen</span><span>Bestätigt</span><span>Ziel</span><span>Kosten</span><span>Urteil</span></div>
        <ul id="funnel-rows" class="funnel-rows" aria-label="Funnels"></ul>
    </div>
    <p><a class="funnel-quiet-link" href="#funnels/contacts" data-funnel-link>Alle Kontakte</a></p>
    <section class="funnel-free" aria-labelledby="funnel-free-title">
        <header class="funnel-header">
            <h3 id="funnel-free-title">Freie Downloads</h3>
            <a class="button button-quiet" href="#funnels/free/new" data-funnel-link>Neuer freier Download</a>
        </header>
        <p class="general-hint">Dateien ohne E-Mail-Adresse. Hier wird nichts gemessen.</p>
        <p id="funnel-free-empty" class="general-hint" hidden>Noch keine freie Datei.</p>
        <ul id="funnel-free-list" class="campaign-list" aria-label="Freie Downloads"></ul>
    </section>
    </div>
</section>
<section id="funnel-new" aria-labelledby="funnel-new-title" hidden>
    <a class="funnel-back" href="#funnels" data-funnel-link><?= $backIcon ?>Alle Funnels</a>
    <h2 id="funnel-new-title" tabindex="-1">Neuer Funnel</h2>
    <p>Womit gewinnst du die Adresse?</p>
    <ul class="funnel-kinds">
        <li><a class="funnel-card" href="#funnels/new/file" data-funnel-link><strong>Mit Datei (Lead-Magnet)</strong><span class="funnel-card-line">Besucher bekommen eine Datei gegen ihre E-Mail-Adresse.</span></a></li>
        <li><a class="funnel-card" href="#funnels/new/newsletter" data-funnel-link><strong>Nur Newsletter-Anmeldung</strong><span class="funnel-card-line">Ohne Datei, nur die Anmeldung zum Newsletter.</span></a></li>
        <li><a class="funnel-card" href="#funnels/new/application" data-funnel-link><strong>Bewerbung (Angebote über 2.000 Euro)</strong><span class="funnel-card-line">Fallstudie, Bewerbung mit deinen Fragen, Vorbereitung und Gespräch.</span></a></li>
        <li><a class="funnel-card" href="#funnels/new/sale" data-funnel-link><strong>Verkauf</strong><span class="funnel-card-line">Verkaufsseite, Bestellung mit Zusatzangebot, Upsell, Downsell und Bezahlung.</span></a></li>
    </ul>
</section>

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
    <form id="funnel-create" class="campaign-form" novalidate>
        <fieldset class="campaign-section">
            <legend>Womit gewinnst du die Adresse?</legend>
            <label class="campaign-choice"><input type="radio" name="funnel-kind" id="funnel-create-kind-file" value="file"><span>Mit Datei (Lead-Magnet) <span class="general-hint">Besucher bekommen eine Datei gegen ihre E-Mail-Adresse.</span></span></label>
            <label class="campaign-choice"><input type="radio" name="funnel-kind" id="funnel-create-kind-newsletter" value="newsletter"><span>Nur Newsletter-Anmeldung <span class="general-hint">Ohne Datei, nur die Anmeldung zum Newsletter.</span></span></label>
            <label class="campaign-choice"><input type="radio" name="funnel-kind" id="funnel-create-kind-application" value="application"><span>Bewerbung (Angebote über 2.000 Euro) <span class="general-hint">Fallstudie, Bewerbung mit deinen Fragen, Vorbereitung und Gespräch.</span></span></label>
            <label class="campaign-choice"><input type="radio" name="funnel-kind" id="funnel-create-kind-sale" value="sale"><span>Verkauf <span class="general-hint">Verkaufsseite, Bestellung mit Zusatzangebot, Upsell, Downsell und Bezahlung.</span></span></label>
        </fieldset>
        <div class="campaign-field">
            <label for="funnel-create-name">Name</label>
            <input id="funnel-create-name" type="text" maxlength="120" autocomplete="off" aria-describedby="funnel-create-name-error">
            <p id="funnel-create-name-error" class="field-error" hidden></p>
        </div>
        <div id="funnel-create-file-field" class="campaign-field">
            <label for="funnel-create-file">Datei, die Besucher bekommen</label>
            <input id="funnel-create-file" type="file" aria-describedby="funnel-create-file-error">
            <p id="funnel-create-file-error" class="field-error" hidden></p>
        </div>
        <div class="campaign-actions"><button type="submit" class="button button-primary">Funnel anlegen</button></div>
    </form>
</section>

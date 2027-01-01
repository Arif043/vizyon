<?php declare(strict_types=1);
$gearIcon = '<svg class="cms-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/></svg>';
?>
<section id="download-detail" class="funnels" aria-labelledby="funnel-name" hidden>
    <a class="funnel-back" href="#funnels" data-download-link><?= $backIcon ?>Alle Funnels</a>
    <header class="funnel-header">
        <div class="funnel-title"><h2 id="funnel-name" tabindex="-1"></h2><span id="funnel-state" class="campaign-state" data-status="draft" hidden>Entwurf</span></div>
        <div class="funnel-header-actions">
            <label for="funnel-period" class="sr-only">Zeitraum</label>
            <select id="funnel-period">
                <option value="7">Letzte 7 Tage</option>
                <option value="30" selected>Letzte 30 Tage</option>
                <option value="90">Letzte 90 Tage</option>
                <option value="365">Letzte 12 Monate</option>
            </select>
            <a id="funnel-contacts" class="button button-secondary" href="#funnels/contacts" data-download-link>Kontakte</a>
            <a id="funnel-gear" class="button button-secondary" href="#funnels" data-download-link><?= $gearIcon ?>Einstellungen</a>
        </div>
    </header>
    <div id="funnel-overview">
        <p id="funnel-traced" class="funnel-traced" role="status" hidden><span id="funnel-traced-name"></span> <button type="button" id="funnel-untrace" class="button button-secondary">Alle Quellen anzeigen</button></p>
        <div id="funnel-layout" class="funnel-layout">
            <div class="funnel-main">
                <section class="funnel-funnel" aria-labelledby="funnel-stations-title">
                    <h3 id="funnel-stations-title">Trichter</h3>
                    <ol id="funnel-stations" class="funnel-stations"></ol>
                    <div id="funnel-next" class="funnel-next" role="status"></div>
                    <div id="funnel-costs" class="funnel-costs" hidden></div>
                </section>
                <div id="funnel-groups" class="funnel-groups"></div>
            </div>
            <div id="funnel-side" class="funnel-side" hidden>
                <section id="funnel-panel" class="funnel-panel" aria-labelledby="funnel-panel-title" hidden></section>
            </div>
        </div>
    </div>
    <div id="funnel-settings" hidden>
        <nav class="appointment-tabs" aria-label="Einstellungen des Funnels">
            <a id="funnel-tab-offer" href="#funnels" data-download-link>Angebot</a>
            <a id="funnel-tab-page" href="#funnels" data-download-link>Formular und Seite</a>
            <a id="funnel-tab-shipping" href="#funnels" data-download-link>Versand</a>
            <a id="funnel-tab-ladder" href="#funnels" data-download-link>Wertleiter</a>
        </nav>
        <section id="funnel-shipping" class="funnel-panel" aria-labelledby="funnel-panel-title" hidden></section>
    </div>
</section>

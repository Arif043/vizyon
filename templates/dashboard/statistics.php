<?php declare(strict_types=1); ?>
<div id="statistics-panel" class="statistics-panel">
    <form id="statistics-filter" class="statistics-toolbar">
        <label for="statistics-from">Von <input id="statistics-from" name="from" type="date" required></label>
        <label for="statistics-to">Bis <input id="statistics-to" name="to" type="date" required></label>
        <button id="statistics-apply" class="button button-secondary" type="submit">Anzeigen</button>
    </form>
    <p class="general-hint">Websiteweite Messwerte für den gewählten Zeitraum (UTC), unabhängig von der Inhaltssprache. Erfasst werden nur Besuche mit Zustimmung.</p>
    <p id="statistics-loading" class="cms-notice" role="status" hidden>Statistik wird geladen …</p>
    <div id="statistics-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="statistics-error-message"></p>
        <button id="statistics-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div id="statistics-empty" class="cms-notice" hidden>
        <p>Noch keine Messdaten in diesem Zeitraum. Öffne die Website und erlaube dort die Nutzungsstatistik oder wähle einen anderen Zeitraum.</p>
        <a href="<?= $escape($basePath) ?>/" target="_blank" rel="noopener" class="button button-secondary">Website öffnen</a>
    </div>
    <p id="statistics-success" class="general-hint" role="status" hidden></p>
    <div id="statistics-results" hidden>
        <dl class="statistics-metrics">
            <div><dt>Seitenaufrufe</dt><dd id="statistics-pageViews">–</dd></div>
            <div><dt>Besuche</dt><dd id="statistics-visits">–</dd></div>
            <div><dt>Seiten je Besuch</dt><dd id="statistics-pagesPerVisit">–</dd></div>
            <div><dt>Durchschnittliche Besuchsdauer</dt><dd id="statistics-averageVisitSeconds">–</dd></div>
            <div><dt>Durchschnittliche Zeit pro Seite</dt><dd id="statistics-averagePageSeconds">–</dd></div>
            <div><dt>Durchschnittliche Scrolltiefe</dt><dd id="statistics-scrollDepth">–</dd></div>
        </dl>
        <h2 id="statistics-pages-heading">Seitenübersicht</h2>
        <p class="general-hint">Die 50 meistaufgerufenen Seiten; Sprachvarianten und Blog-Beiträge sind eigene Pfade.</p>
        <ul id="statistics-pages-mobile" class="statistics-mobile-list" aria-labelledby="statistics-pages-heading" role="list"></ul>
        <div class="statistics-table-scroll statistics-desktop" tabindex="0" role="region" aria-labelledby="statistics-pages-heading">
            <table class="statistics-table"><thead><tr><th scope="col">Seite</th><th scope="col">Aufrufe</th><th scope="col">Besuche</th><th scope="col">Ø Zeit</th><th scope="col">Ø Scrolltiefe</th></tr></thead><tbody id="statistics-pages"></tbody></table>
        </div>
        <details><summary>Tagesverlauf anzeigen</summary>
            <ul id="statistics-daily-mobile" class="statistics-mobile-list" aria-label="Tagesverlauf (UTC)" role="list"></ul>
            <div class="statistics-table-scroll statistics-desktop" tabindex="0" role="region" aria-label="Tagesverlauf">
                <table class="statistics-table"><thead><tr><th scope="col">Tag (UTC)</th><th scope="col">Seitenaufrufe</th><th scope="col">Besuche</th></tr></thead><tbody id="statistics-daily"></tbody></table>
            </div>
        </details>
    </div>
    <section id="appointment-statistics" class="statistics-appointments" aria-labelledby="appointment-statistics-title" hidden>
        <h2 id="appointment-statistics-title">Termine</h2>
        <p id="appointment-statistics-zone" class="general-hint">Gezählt nach Termintag in der Zeitzone der Website.</p>
        <p id="appointment-statistics-loading" class="cms-notice" role="status" hidden>Terminzahlen werden geladen …</p>
        <div id="appointment-statistics-error" class="cms-notice cms-error" role="alert" hidden>
            <p id="appointment-statistics-error-message"></p>
            <button id="appointment-statistics-retry" class="button button-secondary" type="button">Erneut versuchen</button>
        </div>
        <p id="appointment-statistics-empty" class="cms-notice" hidden>Keine Termine in diesem Zeitraum.</p>
        <div id="appointment-statistics-results" hidden>
            <dl id="appointment-statistics-metrics" class="statistics-metrics"></dl>
            <h3 id="appointment-statistics-types-heading">Nach Terminart</h3>
            <ul id="appointment-statistics-types-mobile" class="statistics-mobile-list" aria-labelledby="appointment-statistics-types-heading" role="list"></ul>
            <div class="statistics-table-scroll statistics-desktop" tabindex="0" role="region" aria-labelledby="appointment-statistics-types-heading">
                <table class="statistics-table"><thead><tr><th scope="col">Terminart</th><th scope="col">Buchungen</th><th scope="col">Wahrgenommen</th><th scope="col">Nicht erschienen</th><th scope="col">Vom Besucher abgesagt</th><th scope="col">Von uns abgesagt</th><th scope="col">Quote nicht erschienen</th></tr></thead><tbody id="appointment-statistics-types"></tbody></table>
            </div>
        </div>
    </section>
    <details><summary>Wie werden die Kennzahlen berechnet?</summary>
        <dl>
            <dt>Seitenaufrufe</dt><dd>Einmal pro Dokument und Besuch nach Zustimmung. Neuladen oder ein neuer Besuch nach 30 Minuten Inaktivität zählt erneut, Messaktualisierungen nicht.</dd>
            <dt>Besuche</dt><dd>Zusammenhängende Nutzung in einem Browser-Tab. Nach 30 Minuten ohne Interaktion beginnt ein neuer Besuch. Keine Erkennung eindeutiger Personen.</dd>
            <dt>Seiten je Besuch</dt><dd>Seitenaufrufe geteilt durch Besuche.</dd>
            <dt>Besuchsdauer und Zeit pro Seite</dt><dd>Summe aktiver Zeit geteilt durch Besuche beziehungsweise Seitenaufrufe. Versteckte Tabs und Inaktivität über 60 Sekunden zählen nicht.</dd>
            <dt>Scrolltiefe</dt><dd>Durchschnitt des höchsten sichtbaren Seitenanteils je Aufruf. Eine vollständig sichtbare kurze Seite erreicht 100 %.</dd>
            <dt>Termine</dt><dd>Buchungen mit Beginn im Zeitraum, nach Status. Wahrgenommen sind vergangene bestätigte Termine; die Quote „nicht erschienen“ bezieht sich auf alle vergangenen, nicht abgesagten Termine, die Absagequote auf alle Buchungen.</dd>
        </dl>
        <p class="general-hint">Alle Werte sind Näherungen: fehlende Zustimmung, blockiertes JavaScript oder verlorene Messanfragen führen zu Lücken. Daten werden dem UTC-Tag des Seitenaufrufs zugeordnet; Tagesbesuche dürfen nicht zur Gesamtzahl addiert werden.</p>
    </details>
</div>

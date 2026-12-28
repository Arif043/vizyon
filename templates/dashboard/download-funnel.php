<?php declare(strict_types=1); ?>
<section id="download-funnel" aria-labelledby="download-tab-funnel" hidden>
    <div class="download-contacts-toolbar">
        <div class="campaign-field"><label for="download-funnel-period">Zeitraum</label>
            <select id="download-funnel-period">
                <option value="7">Letzte 7 Tage</option>
                <option value="30" selected>Letzte 30 Tage</option>
                <option value="90">Letzte 90 Tage</option>
                <option value="365">Letzte 12 Monate</option>
            </select>
        </div>
    </div>
    <p class="general-hint">Ein Funnel führt Besucher Stufe für Stufe weiter: Formular sehen, eintragen, Adresse bestätigen, nächsten Schritt gehen, Termin buchen. Verbessere immer die erste Stufe, die unter ihrem Richtwert liegt.</p>
    <p id="download-funnel-empty" class="cms-notice" hidden>Noch kein Funnel. Er entsteht, sobald du eine Datei gegen E-Mail-Adresse anbietest.</p>
    <ul id="download-funnel-list" class="download-funnel-list" aria-label="Funnels der Dateien" hidden></ul>
    <p class="general-hint">Gezählt wird ohne Cookies und ohne Besucherprofil: Aufrufe des Formulars als Tagessumme, alles Weitere am Kontakt. Termine zählen, wenn dieselbe E-Mail-Adresse nach der Anfrage einen Termin bucht (mit <code>vizyon mail:send</code>).</p>
</section>

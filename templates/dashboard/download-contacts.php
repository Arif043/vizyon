<?php declare(strict_types=1); ?>
<section id="download-contacts" aria-labelledby="download-contacts-title" hidden>
    <a id="download-contacts-back" class="funnel-back" href="#downloads" data-download-link><?= $backIcon ?><span id="download-contacts-back-label">Alle Funnels</span></a>
    <h2 id="download-contacts-title" tabindex="-1">Alle Kontakte</h2>
    <div class="download-contacts-toolbar">
        <div class="campaign-field"><label for="download-filter">Anzeigen</label>
            <select id="download-filter">
                <option value="all">Alle Kontakte</option>
                <option value="confirmed">Bestätigt</option>
                <option value="pending">Noch nicht bestätigt</option>
                <option value="newsletter">Mit Newsletter-Einwilligung</option>
            </select>
        </div>
        <a id="download-export" class="button button-secondary" href="#" download>Als CSV exportieren</a>
    </div>
    <p id="download-contact-count" class="general-hint" role="status"></p>
    <p id="download-contact-empty" class="cms-notice" hidden>Noch keine Kontakte für diesen Filter. Sie entstehen, sobald Besucher ihre E-Mail-Adresse auf der Website eintragen.</p>
    <div id="download-contact-table" class="download-contacts-scroll" hidden>
        <table class="statistics-table">
            <thead><tr><th scope="col">E-Mail</th><th scope="col">Angebot</th><th scope="col">Status</th><th scope="col">Newsletter</th><th scope="col">Angefordert</th><th scope="col">Herkunft</th><th scope="col"><span class="sr-only">Aktionen</span></th></tr></thead>
            <tbody id="download-contact-rows"></tbody>
        </table>
    </div>
    <nav id="download-contact-pages" class="user-pagination" aria-label="Kontaktseiten" hidden>
        <button id="download-contact-previous" class="button button-secondary" type="button">Zurück</button>
        <span id="download-contact-page"></span>
        <button id="download-contact-next" class="button button-secondary" type="button">Weiter</button>
    </nav>
    <p class="general-hint">Unbestätigte Adressen werden gelöscht, sobald ihr Link abläuft (nach <?= \Vizyon\Feature\Download\Model\DownloadLead::LINK_DAYS ?> Tagen, mit <code>vizyon mail:send</code>). Der Export enthält die Einwilligungstexte, die die Besucher gesehen haben.</p>
</section>

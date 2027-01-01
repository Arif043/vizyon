<?php declare(strict_types=1); ?>
<section id="funnel-contacts-view" aria-labelledby="funnel-contacts-title" hidden>
    <a id="funnel-contacts-back" class="funnel-back" href="#funnels" data-funnel-link><?= $backIcon ?><span id="funnel-contacts-back-label">Alle Funnels</span></a>
    <h2 id="funnel-contacts-title" tabindex="-1">Alle Kontakte</h2>
    <div class="funnel-contacts-toolbar">
        <div class="campaign-field"><label for="funnel-filter">Anzeigen</label>
            <select id="funnel-filter">
                <option value="all">Alle Kontakte</option>
                <option value="confirmed">Bestätigt</option>
                <option value="pending">Noch nicht bestätigt</option>
                <option value="newsletter">Mit Newsletter-Einwilligung</option>
            </select>
        </div>
        <a id="funnel-export" class="button button-secondary" href="#" download>Als CSV exportieren</a>
    </div>
    <p id="funnel-contact-count" class="general-hint" role="status"></p>
    <p id="funnel-contact-empty" class="cms-notice" hidden>Noch keine Kontakte für diesen Filter. Sie entstehen, sobald Besucher ihre E-Mail-Adresse auf der Website eintragen.</p>
    <div id="funnel-contact-table" class="funnel-contacts-scroll" hidden>
        <table class="statistics-table">
            <thead><tr><th scope="col">E-Mail</th><th scope="col">Funnel</th><th scope="col">Status</th><th scope="col">Newsletter</th><th scope="col">Angefordert</th><th scope="col">Herkunft</th><th scope="col"><span class="sr-only">Aktionen</span></th></tr></thead>
            <tbody id="funnel-contact-rows"></tbody>
        </table>
    </div>
    <nav id="funnel-contact-pages" class="user-pagination" aria-label="Kontaktseiten" hidden>
        <button id="funnel-contact-previous" class="button button-secondary" type="button">Zurück</button>
        <span id="funnel-contact-page"></span>
        <button id="funnel-contact-next" class="button button-secondary" type="button">Weiter</button>
    </nav>
    <p class="general-hint">Unbestätigte Adressen werden gelöscht, sobald ihr Link abläuft (nach <?= \Vizyon\Feature\Funnel\Model\Contact::LINK_DAYS ?> Tagen, mit <code>vizyon mail:send</code>). Der Export enthält die Einwilligungstexte, die die Besucher gesehen haben.</p>
</section>

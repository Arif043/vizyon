<?php declare(strict_types=1);
$emailField = static function (string $name, string $label, string $hint, bool $long = false) use ($escape): string {
    $id = 'email-' . $name;
    $control = $long ? "<textarea id=\"$id\" name=\"$name\" rows=\"10\" aria-describedby=\"$id-hint $id-error\"></textarea>"
        : "<input id=\"$id\" name=\"$name\" type=\"text\" autocomplete=\"off\" aria-describedby=\"$id-hint $id-error\">";
    return "<div class=\"campaign-field\"><label for=\"$id\">" . $escape($label) . "</label>$control<p id=\"$id-hint\" class=\"general-hint\">" . $escape($hint) . "</p><p id=\"$id-error\" class=\"field-error\" hidden></p></div>";
};
?>
<div id="emails">
    <nav class="appointment-tabs" aria-label="Bereiche in E-Mails">
        <a data-emails-tab="list" href="#emails">E-Mails</a>
        <a data-emails-tab="system" href="#emails/system">Systemtexte</a>
        <a data-emails-tab="sending" href="#emails/sending">Versand</a>
        <a data-emails-tab="service" href="#emails/service">Newsletter-Dienst</a>
    </nav>
    <p id="emails-loading" class="cms-notice" role="status" hidden>E-Mails werden geladen …</p>
    <div id="emails-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="emails-error-message"></p>
        <button id="emails-retry" type="button" class="button button-secondary">Erneut versuchen</button>
    </div>
    <section id="emails-list" aria-labelledby="emails-list-title" hidden>
        <div class="emails-header">
            <h2 id="emails-list-title">Wiederverwendbare E-Mails</h2>
            <a class="button button-primary" href="#emails/new">Neue E-Mail</a>
        </div>
        <p class="general-hint">Funnels verweisen auf diese E-Mails. Eine Änderung gilt überall, wo die E-Mail verwendet wird.</p>
        <p id="emails-empty" class="cms-notice" hidden>Noch keine E-Mail. Lege mit „Neue E-Mail“ die erste an.</p>
        <ul id="emails-rows" class="emails-rows"></ul>
    </section>
    <section id="emails-editor" aria-labelledby="emails-editor-title" hidden>
        <a class="funnel-back" href="#emails">‹ Alle E-Mails</a>
        <h2 id="emails-editor-title" tabindex="-1">E-Mail</h2>
        <p id="emails-usage" class="general-hint"></p>
        <form id="emails-form" class="campaign-form" novalidate>
            <?= $emailField('subject', 'Betreff', '{title} wird durch den Namen des Angebots ersetzt.') ?>
            <?= $emailField('body', 'Text', 'Platzhalter: {title} Name des Angebots, {link} gemessener Link. Ohne {link} steht der Link unter dem Text.', true) ?>
            <?= $emailField('link', 'Link-Ziel (optional)', 'Pfad wie /termin oder eine https-Adresse. Klicks werden je Funnel gezählt.') ?>
            <?= $emailField('name', 'Interner Name (optional)', 'Nur im CMS sichtbar. Leer: der Betreff.') ?>
            <div class="campaign-actions">
                <button id="emails-save" type="submit" class="button button-primary">Speichern</button>
                <button id="emails-preview" type="button" class="button button-secondary">Vorschau</button>
                <button id="emails-duplicate" type="button" class="button button-secondary">Duplizieren</button>
                <button id="emails-delete" type="button" class="button button-quiet">Löschen</button>
                <p id="emails-result" role="status" class="general-hint"></p>
            </div>
        </form>
        <section id="emails-preview-box" aria-labelledby="emails-preview-title" tabindex="-1" hidden>
            <h3 id="emails-preview-title">Vorschau</h3>
            <p id="emails-preview-subject"></p>
            <iframe id="emails-preview-frame" class="emails-preview-frame" title="Vorschau der E-Mail" sandbox=""></iframe>
        </section>
    </section>
    <section id="emails-sending" aria-labelledby="emails-sending-title" hidden>
        <h2 id="emails-sending-title">Ausgang</h2>
        <div class="campaign-field">
            <label for="emails-state">Anzeigen</label>
            <select id="emails-state"><option value="">Alle</option><option value="pending">Wartend</option><option value="sent">Gesendet</option><option value="failed">Fehlgeschlagen</option></select>
        </div>
        <p id="emails-outbox-empty" class="cms-notice" hidden>Keine E-Mails in dieser Ansicht.</p>
        <ul id="emails-outbox" class="emails-rows"></ul>
        <h2>Sperrliste</h2>
        <p class="general-hint">Adressen, die Rückläufer, Beschwerden oder Abmeldungen gemeldet haben. Unzustellbare Adressen bekommen keine E-Mails mehr.</p>
        <form id="emails-unblock" class="emails-unblock" novalidate>
            <div class="campaign-field"><label for="emails-unblock-address">E-Mail-Adresse entsperren</label><input id="emails-unblock-address" type="email" autocomplete="off" aria-describedby="emails-unblock-error"><p id="emails-unblock-error" class="field-error" role="alert" hidden></p></div>
            <button type="submit" class="button button-secondary">Entsperren</button>
        </form>
        <p id="emails-blocked-empty" class="cms-notice" hidden>Keine Adresse steht auf der Sperrliste.</p>
        <ul id="emails-blocked" class="emails-rows"></ul>
    </section>
    <section id="emails-service" aria-labelledby="emails-service-title" hidden>
        <h2 id="emails-service-title">Newsletter-Dienst</h2>
        <p class="general-hint">Nur lesen: Diese E-Mails verschickt und bearbeitest du im Dienst selbst.</p>
        <div id="emails-service-body"></div>
    </section>
    <section id="emails-system" aria-label="Systemtexte" hidden>
        <div class="settings-panel"><?php require __DIR__ . '/mail-texts.php'; ?></div>
    </section>
</div>

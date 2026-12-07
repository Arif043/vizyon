<?php declare(strict_types=1);
$rules = [
    'cancelHours' => ['Online absagen bis', 'Stunden vor Beginn', 0, 168, 'Danach zeigt die Absageseite eure Kontaktdaten. 0 erlaubt die Absage bis zum Beginn.'],
    'reminderHours' => ['Erinnerung', 'Stunden vor Beginn', 0, 168, '0 schaltet Erinnerungen aus. Liegt die Erinnerung nach der Absagefrist, enthält sie statt des Links den Hinweis, per Antwort abzusagen.'],
    'retentionMonths' => ['Kontaktdaten löschen nach', 'Monaten nach dem Termin', 1, 60, 'Danach werden Name, E-Mail, Telefon, Nachricht und Notizen entfernt. Zeit, Terminart und Status bleiben für die Statistik.'],
    'openPerEmail' => ['Offene Termine je E-Mail-Adresse', 'höchstens', 1, 20, 'Schützt vor Massenbuchungen. Wer mehr braucht, sagt zuerst einen Termin ab.'],
];
?>
<section id="appointment-settings" class="appointment-panel" aria-labelledby="appointment-tab-settings" hidden>
    <form id="appointment-settings-form" class="campaign-form" novalidate>
        <fieldset id="appointment-settings-fields" class="campaign-section">
            <legend>Regeln für Buchungen</legend>
            <div class="appointment-rules">
                <?php foreach ($rules as $key => [$label, $unit, $min, $max, $help]): ?>
                <div class="campaign-field">
                    <label for="appointment-settings-<?= $key ?>"><?= $escape($label) ?></label>
                    <div class="appointment-unit"><input id="appointment-settings-<?= $key ?>" type="number" inputmode="numeric" min="<?= $min ?>" max="<?= $max ?>" step="1" required aria-describedby="appointment-settings-<?= $key ?>-unit appointment-settings-<?= $key ?>-help appointment-settings-<?= $key ?>-error"><span id="appointment-settings-<?= $key ?>-unit"><?= $escape($unit) ?></span></div>
                    <p id="appointment-settings-<?= $key ?>-help" class="general-hint"><?= $escape($help) ?></p>
                    <p id="appointment-settings-<?= $key ?>-error" class="field-error" hidden></p>
                </div>
                <?php endforeach; ?>
                <div class="campaign-field">
                    <label for="appointment-settings-notifyEmail">Benachrichtigung an (optional)</label>
                    <input id="appointment-settings-notifyEmail" type="email" maxlength="254" autocomplete="email" aria-describedby="appointment-settings-notifyEmail-help appointment-settings-notifyEmail-error">
                    <p id="appointment-settings-notifyEmail-help" class="general-hint">Erhält jede neue Buchung und jede Absage mit den Kontaktdaten. Leer: an die Absenderadresse.</p>
                    <p id="appointment-settings-notifyEmail-error" class="field-error" hidden></p>
                </div>
            </div>
        </fieldset>
        <div class="campaign-actions">
            <button id="appointment-settings-save" class="button button-primary" type="submit">Einstellungen speichern</button>
            <p id="appointment-settings-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
        </div>
    </form>
    <section class="campaign-section" aria-labelledby="appointment-sender-title">
        <h3 id="appointment-sender-title">Absender und Versand</h3>
        <dl id="appointment-sender" class="appointment-facts"></dl>
        <p class="general-hint">Absender und SMTP-Zugang stehen in der <code>.env</code> (<code>MAIL_FROM</code>, <code>MAIL_FROM_NAME</code>, <code>MAIL_SMTP_HOST</code>), nicht im CMS. Erinnerungen und Löschungen erledigt <code>vendor/bin/vizyon mail:send</code>, das per Cron jede Minute laufen muss.</p>
    </section>
    <section id="appointment-feed" class="campaign-section" aria-labelledby="appointment-feed-title">
        <h3 id="appointment-feed-title">Kalender-Abo</h3>
        <p class="general-hint">Alle Buchungen als Abo in Google Calendar, Outlook oder Apple Kalender. In Google Calendar: „Weitere Kalender“ → „Per URL“ → Adresse einfügen. Google lädt abonnierte Kalender nur alle paar Stunden neu; neue Buchungen kommen sofort per E-Mail.</p>
        <p id="appointment-feed-origin" class="cms-notice" hidden>Für die Kalender-Adresse fehlt <code>WEBSITE_ORIGIN</code> in der <code>.env</code>.</p>
        <div id="appointment-feed-field" class="campaign-field" hidden>
            <label for="appointment-feed-url">Geheime Adresse</label>
            <input id="appointment-feed-url" type="text" readonly aria-describedby="appointment-feed-url-help">
            <p id="appointment-feed-url-help" class="general-hint">Wer die Adresse kennt, sieht Termine mit Terminart und Namen, aber keine Kontaktdaten. Nicht weitergeben; bei Verdacht eine neue Adresse erstellen.</p>
        </div>
        <div class="campaign-actions">
            <button id="appointment-feed-copy" class="button button-primary" type="button" hidden>Adresse kopieren</button>
            <button id="appointment-feed-renew" class="button button-secondary" type="button">Adresse erstellen</button>
            <button id="appointment-feed-delete" class="button button-secondary appointment-delete" type="button" hidden>Abo beenden</button>
            <p id="appointment-feed-status" class="general-hint" role="status" hidden></p>
        </div>
    </section>
</section>

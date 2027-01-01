<?php declare(strict_types=1);
$backIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>';
// Elements marked data-file-only or data-newsletter-only follow the kind of the open form (download-admin.css).
$byKind = static fn (string $file, string $signUp): string => '<span data-file-only>' . $escape($file) . '</span><span data-newsletter-only>' . $escape($signUp) . '</span>';
$downloadField = static function (string $key, string $label, string $help, string $tag = 'input', string $extra = '', ?string $signUp = null) use ($escape, $byKind): string {
    $id = 'download-' . $key; $control = $tag === 'textarea' ? "<textarea id=\"$id\" rows=\"3\" $extra aria-describedby=\"$id-help $id-error\"></textarea>"
        : "<input id=\"$id\" type=\"text\" $extra aria-describedby=\"$id-help $id-error\">";
    return "<div class=\"campaign-field\"><label id=\"$id-label\" for=\"$id\">" . $escape($label) . "</label>$control<p id=\"$id-help\" class=\"general-hint\">" . ($signUp === null ? $escape($help) : $byKind($help, $signUp)) . "</p><p id=\"$id-error\" class=\"field-error\" hidden></p></div>";
};
?>
<div id="downloads">
    <nav class="appointment-tabs" aria-label="Funnels verwalten">
        <a id="download-tab-funnels" href="#downloads" data-download-link>Funnels</a>
        <a id="download-tab-offers" href="#downloads/files" data-download-link>Lead-Magnete</a>
        <a id="download-tab-contacts" href="#downloads/contacts" data-download-link>Kontakte</a>
    </nav>
    <p id="download-mail-warning" class="cms-notice cms-error" hidden></p>
    <p id="download-loading" class="cms-notice" role="status" hidden>Downloads werden geladen …</p>
    <div id="download-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="download-error-message"></p>
        <button id="download-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        <button id="download-reload" type="button" class="button button-secondary" hidden>Neu laden</button>
    </div>
    <p id="download-success" role="status" hidden></p>
    <section id="download-offers" aria-labelledby="download-tab-offers" hidden>
        <div id="download-split" class="split" data-view="overview">
            <div class="pane-list">
                <div class="pane-toolbar"><p id="download-count"></p><a class="button button-primary" href="#downloads/new" data-download-link>Lead-Magnet anbieten</a><a class="button button-secondary" href="#downloads/newsletter" data-download-link>Newsletter-Anmeldung anlegen</a></div>
                <div id="download-empty" class="cms-notice" hidden><p>Noch kein Lead-Magnet. Biete zum Beispiel eine Checkliste oder einen Ratgeber als PDF an. Besucher erhalten sie direkt oder nach Bestätigung ihrer E-Mail-Adresse. Ohne Datei geht es mit einer reinen Newsletter-Anmeldung.</p></div>
                <ul id="download-list" class="campaign-list" aria-label="Lead-Magnete"></ul>
            </div>
            <div class="pane-detail">
                <p class="pane-placeholder">Wähle links einen Lead-Magneten oder biete einen neuen an.</p>
                <form id="download-form" class="campaign-form" novalidate hidden>
                    <a class="pane-back" href="#downloads/files" data-download-link><?= $backIcon ?>Alle Lead-Magnete</a>
                    <header class="campaign-header"><h2 id="download-title" tabindex="-1">Neuer Lead-Magnet</h2><span id="download-state" class="campaign-state" hidden></span></header>
                    <fieldset class="campaign-section" data-file-only>
                        <legend>Datei</legend>
                        <p id="download-current" class="general-hint"></p>
                        <div class="media-actions"><span class="media-file-picker">
                            <input id="download-file" class="media-file-input" type="file" aria-describedby="download-file-help download-file-selected download-file-error">
                            <span id="download-file-label" class="button button-secondary" aria-hidden="true">Datei auswählen</span>
                        </span></div>
                        <p id="download-file-selected" class="general-hint" role="status"></p>
                        <p id="download-file-help" class="general-hint"></p>
                        <p id="download-file-error" class="field-error" hidden></p>
                    </fieldset>
                    <fieldset class="campaign-section">
                        <legend>Vorschaubild (optional)</legend>
                        <img id="download-preview-image" class="download-preview-image" alt="" hidden>
                        <p id="download-preview-current" class="general-hint"></p>
                        <div class="media-actions"><span class="media-file-picker">
                            <input id="download-preview" class="media-file-input" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="download-preview-help download-preview-selected download-preview-error">
                            <span id="download-preview-label" class="button button-secondary" aria-hidden="true">Bild auswählen</span>
                        </span><button id="download-preview-remove" class="button button-secondary" type="button" hidden>Bild entfernen</button></div>
                        <p id="download-preview-selected" class="general-hint" role="status"></p>
                        <p id="download-preview-help" class="general-hint"><?= $byKind('Zum Beispiel das Cover oder die erste Seite. Erscheint auf der Website über der Datei. JPG, PNG oder WebP.', 'Erscheint auf der Website über dem Formular. JPG, PNG oder WebP.') ?></p>
                        <p id="download-preview-error" class="field-error" hidden></p>
                        <?= $downloadField('previewAlt', 'Alternativtext (optional)', 'Beschreibt das Bild für Menschen, die es nicht sehen, z. B. „Erste Seite der Checkliste“. Leer lassen, wenn das Bild nur schmückt.', 'input', 'maxlength="200"') ?>
                    </fieldset>
                    <fieldset class="campaign-section">
                        <legend>Auf der Website</legend>
                        <?= $downloadField('heading', 'Titel · Pflichtfeld', 'Zum Beispiel „Checkliste für den Umzug“. Steht über dem Formular.', 'input', 'maxlength="120" required aria-required="true"', 'Zum Beispiel „Newsletter für Selbstständige“. Steht über dem Formular.') ?>
                        <?= $downloadField('description', 'Beschreibung (optional)', 'Ein, zwei Sätze, was in der Datei steht.', 'textarea', 'maxlength="1000"', 'Ein, zwei Sätze, was im Newsletter steht.') ?>
                        <div class="campaign-field"><label for="download-locale">Sprache</label><select id="download-locale" aria-describedby="download-locale-error"></select><p id="download-locale-error" class="field-error" hidden></p></div>
                    </fieldset>
                    <fieldset class="campaign-section">
                        <legend><?= $byKind('Zugang', 'Anmeldung') ?></legend>
                        <label class="campaign-choice" data-file-only><input type="radio" name="download-access" id="download-access-email" value="email"><span>Gegen E-Mail-Adresse <span class="general-hint">Besucher bekommen einen Link per E-Mail (Double-Opt-in). Erst der Download über diesen Link bestätigt die Adresse.</span></span></label>
                        <label class="campaign-choice" data-file-only><input type="radio" name="download-access" id="download-access-newsletter" value="newsletter"><span>Gegen Newsletter-Anmeldung <span class="general-hint">Die Datei ist das Dankeschön für die Anmeldung. Ein Pflicht-Häkchen für den Newsletter, bestätigt über den Link per E-Mail. Rechtlich eine Grauzone (Kopplungsverbot); sicherer ist „Gegen E-Mail-Adresse“ mit freiwilligem Newsletter-Häkchen.</span></span></label>
                        <label class="campaign-choice" data-file-only><input type="radio" name="download-access" id="download-access-free" value="free"><span>Frei herunterladbar <span class="general-hint">Ohne Formular, es werden keine Daten gesammelt.</span></span></label>
                        <div id="download-consent-fields">
                            <label id="download-button-choice" class="campaign-choice" hidden><input id="download-signUpByButton" type="checkbox"><span>Anmelden per Button, ohne Häkchen <span class="general-hint">Das Formular hat dann nur E-Mail-Feld und Button. Anmeldetext und Datenschutzhinweis stehen klein darunter; wer absendet, meldet sich an. Der Text muss den Newsletter deshalb klar nennen.</span></span></label>
                            <?= $downloadField('consentText', 'Datenschutzhinweis · Pflichtfeld', 'Besucher bestätigen ihn per Häkchen. Nenne Zweck und Speicherdauer und verweise auf die Datenschutzerklärung.', 'textarea', 'maxlength="1000"') ?>
                            <?= $downloadField('newsletterText', 'Newsletter-Einwilligung (optional)', 'Erscheint als eigenes, freiwilliges Häkchen. Leer lassen, wenn du keinen Newsletter anbietest. Gültig erst nach Bestätigung der Adresse.', 'textarea', 'maxlength="500"') ?>
                            <?= $downloadField('reachTags', 'Tags in Hostinger Reach (optional)', 'Newsletter-Kontakte dieses Angebots bekommen diese Tags, z. B. „Thema KI-Automatisierung“. Durch Komma getrennt, höchstens 5. Fehlende Tags legt Vizyon in Reach an.', 'input', 'maxlength="260"') ?>
                        </div>
                    </fieldset>
                    <fieldset class="campaign-section">
                        <legend>Eigene Seite (optional)</legend>
                        <p id="download-page-unavailable" class="general-hint" hidden><?= $byKind('Die Website hat keine Vorlage für Download-Seiten (templates/website/download-page.php). Bis sie eine bekommt, erscheint die Datei nur im Download-Baustein.', 'Die Website hat keine Vorlage für eigene Seiten (templates/website/download-page.php). Bis sie eine bekommt, erscheint die Anmeldung nur im Baustein.') ?></p>
                        <label class="campaign-choice"><input id="download-page-enabled" type="checkbox" aria-describedby="download-page-enabled-error"><span>Eigene Seite auf der Website <span class="general-hint"><?= $byKind('Eine Landingpage nur für diese Datei, mit Formular. Sie erscheint, solange die Datei veröffentlicht ist.', 'Eine Landingpage nur für diese Anmeldung. Sie erscheint, solange die Anmeldung veröffentlicht ist.') ?></span></span></label>
                        <p id="download-page-enabled-error" class="field-error" hidden></p>
                        <div id="download-page-fields" hidden>
                            <?= $downloadField('page-path', 'Pfad · Pflichtfeld', 'Zum Beispiel /checkliste-umzug: Kleinbuchstaben, Ziffern und Bindestriche. Seiten und Beiträge der Website haben Vorrang.', 'input', 'maxlength="160" autocomplete="off" spellcheck="false"') ?>
                            <?= $downloadField('page-eyebrow', 'Kleine Überschrift (optional)', 'Steht über der Überschrift, z. B. „Kostenlose Checkliste“.', 'input', 'maxlength="60"') ?>
                            <?= $downloadField('page-heading', 'Überschrift (optional)', 'Leer: der Titel der Datei. Ein Zeilenumbruch teilt sie, wenn die Website das vorsieht.', 'textarea', 'maxlength="160" rows="2"', 'Leer: der Titel. Ein Zeilenumbruch teilt sie, wenn die Website das vorsieht.') ?>
                            <?= $downloadField('page-intro', 'Einleitung (optional)', 'Leer: die Beschreibung der Datei.', 'textarea', 'maxlength="1000"', 'Leer: die Beschreibung.') ?>
                            <?= $downloadField('page-contents', 'Das steckt drin (optional)', 'Ein Punkt pro Zeile, höchstens 12.', 'textarea', 'maxlength="2000" rows="5"') ?>
                            <?= $downloadField('page-facts', 'Hinweis (optional)', 'Zum Beispiel „5 Seiten zum Ausfüllen, am Bildschirm oder ausgedruckt.“', 'input', 'maxlength="200"') ?>
                            <?= $downloadField('page-title', 'Seitentitel für Suchmaschinen (optional)', 'Steht im Browser-Tab und bei Google. Leer: der Titel der Datei.', 'input', 'maxlength="120"', 'Steht im Browser-Tab und bei Google. Leer: der Titel.') ?>
                            <?= $downloadField('page-description', 'Seitenbeschreibung für Suchmaschinen (optional)', 'Ein, zwei Sätze für Google und beim Teilen. Leer: die allgemeine Beschreibung der Website.', 'textarea', 'maxlength="300"') ?>
                        </div>
                    </fieldset>
                    <fieldset class="campaign-section">
                        <legend>Veröffentlichung</legend>
                        <label class="campaign-choice"><input id="download-published" type="checkbox"><span>Auf der Website anbieten <span class="general-hint"><?= $byKind('Nur veröffentlichte Dateien erscheinen im Download-Baustein und lassen sich herunterladen.', 'Nur veröffentlichte Anmeldungen erscheinen auf der Website.') ?></span></span></label>
                        <p id="download-embed" class="general-hint"></p>
                    </fieldset>
                    <div class="campaign-actions">
                        <button id="download-save" class="button button-primary" type="submit">Speichern</button>
                        <button id="download-delete" class="button button-secondary appointment-delete" type="button" hidden>Datei löschen</button>
                        <p id="download-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
                    </div>
                </form>
            </div>
        </div>
    </section>
    <?php require __DIR__ . '/download-contacts.php'; ?>
    <?php require __DIR__ . '/funnels.php'; ?>
</div>

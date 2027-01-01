<?php declare(strict_types=1);
$backIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>';
// Elements marked data-file-only or data-newsletter-only follow the kind of the open form (funnel-admin.css).
$byKind = static fn (string $file, string $signUp): string => '<span data-file-only>' . $escape($file) . '</span><span data-newsletter-only>' . $escape($signUp) . '</span>';
$funnelField = static function (string $key, string $label, string $help, string $tag = 'input', string $extra = '', ?string $signUp = null) use ($escape, $byKind): string {
    $id = 'funnel-' . $key; $control = $tag === 'textarea' ? "<textarea id=\"$id\" rows=\"3\" $extra aria-describedby=\"$id-help $id-error\"></textarea>"
        : "<input id=\"$id\" type=\"text\" $extra aria-describedby=\"$id-help $id-error\">";
    return "<div class=\"campaign-field\"><label id=\"$id-label\" for=\"$id\">" . $escape($label) . "</label>$control<p id=\"$id-help\" class=\"general-hint\">" . ($signUp === null ? $escape($help) : $byKind($help, $signUp)) . "</p><p id=\"$id-error\" class=\"field-error\" hidden></p></div>";
};
?>
<div id="funnel-area">
    <p id="funnel-mail-warning" class="cms-notice cms-error" hidden></p>
    <p id="funnel-loading" class="cms-notice" role="status" hidden>Funnels werden geladen …</p>
    <div id="funnel-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="funnel-error-message"></p>
        <button id="funnel-retry" type="button" class="button button-secondary">Erneut versuchen</button>
        <button id="funnel-reload" type="button" class="button button-secondary" hidden>Neu laden</button>
    </div>
    <p id="funnel-success" role="status" hidden></p>
    <?php require __DIR__ . '/funnel-list.php'; ?>
    <?php require __DIR__ . '/funnels.php'; ?>
    <section id="funnel-editor" aria-labelledby="funnel-title" hidden>
                <form id="funnel-form" class="campaign-form" data-mode="free" novalidate>
                    <a class="funnel-back funnel-editor-back" href="#funnels" data-funnel-link><?= $backIcon ?>Alle Funnels</a>
                    <header class="campaign-header"><h2 id="funnel-title" tabindex="-1">Angebot</h2></header>
                    <fieldset class="campaign-section" data-part="file" data-file-only>
                        <legend>Datei</legend>
                        <p id="funnel-current" class="general-hint"></p>
                        <div class="media-actions"><span class="media-file-picker">
                            <input id="funnel-file" class="media-file-input" type="file" aria-describedby="funnel-file-help funnel-file-selected funnel-file-error">
                            <span id="funnel-file-label" class="button button-secondary" aria-hidden="true">Datei auswählen</span>
                        </span></div>
                        <p id="funnel-file-selected" class="general-hint" role="status"></p>
                        <p id="funnel-file-help" class="general-hint"></p>
                        <p id="funnel-file-error" class="field-error" hidden></p>
                    </fieldset>
                    <fieldset class="campaign-section" data-part="preview">
                        <legend>Vorschaubild (optional)</legend>
                        <img id="funnel-preview-image" class="funnel-preview-image" alt="" hidden>
                        <p id="funnel-preview-current" class="general-hint"></p>
                        <div class="media-actions"><span class="media-file-picker">
                            <input id="funnel-preview" class="media-file-input" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="funnel-preview-help funnel-preview-selected funnel-preview-error">
                            <span id="funnel-preview-label" class="button button-secondary" aria-hidden="true">Bild auswählen</span>
                        </span><button id="funnel-preview-remove" class="button button-secondary" type="button" hidden>Bild entfernen</button></div>
                        <p id="funnel-preview-selected" class="general-hint" role="status"></p>
                        <p id="funnel-preview-help" class="general-hint"><?= $byKind('Zum Beispiel das Cover oder die erste Seite. Erscheint auf der Website über der Datei. JPG, PNG oder WebP.', 'Erscheint auf der Website über dem Formular. JPG, PNG oder WebP.') ?></p>
                        <p id="funnel-preview-error" class="field-error" hidden></p>
                        <?= $funnelField('previewAlt', 'Alternativtext (optional)', 'Beschreibt das Bild für Menschen, die es nicht sehen, z. B. „Erste Seite der Checkliste“. Leer lassen, wenn das Bild nur schmückt.', 'input', 'maxlength="200"') ?>
                    </fieldset>
                    <fieldset class="campaign-section" data-part="content">
                        <legend>Auf der Website</legend>
                        <?= $funnelField('heading', 'Titel · Pflichtfeld', 'Zum Beispiel „Checkliste für den Umzug“. Steht über dem Formular.', 'input', 'maxlength="120" required aria-required="true"', 'Zum Beispiel „Newsletter für Selbstständige“. Steht über dem Formular.') ?>
                        <?= $funnelField('description', 'Beschreibung (optional)', 'Ein, zwei Sätze, was in der Datei steht.', 'textarea', 'maxlength="1000"', 'Ein, zwei Sätze, was im Newsletter steht.') ?>
                        <div class="campaign-field"><label for="funnel-locale">Sprache</label><select id="funnel-locale" aria-describedby="funnel-locale-error"></select><p id="funnel-locale-error" class="field-error" hidden></p></div>
                    </fieldset>
                    <fieldset class="campaign-section" data-part="access">
                        <legend><?= $byKind('Zugang und Einwilligung', 'Anmeldung') ?></legend>
                        <label class="campaign-choice" data-part="kind" data-file-only><input type="radio" name="funnel-access" id="funnel-access-email" value="email"><span>Gegen E-Mail-Adresse <span class="general-hint">Besucher bekommen einen Link per E-Mail (Double-Opt-in). Erst der Download über diesen Link bestätigt die Adresse.</span></span></label>
                        <label class="campaign-choice" data-part="kind" data-file-only><input type="radio" name="funnel-access" id="funnel-access-newsletter" value="newsletter"><span>Gegen Newsletter-Anmeldung <span class="general-hint">Die Datei ist das Dankeschön für die Anmeldung. Ein Pflicht-Häkchen für den Newsletter, bestätigt über den Link per E-Mail. Rechtlich eine Grauzone (Kopplungsverbot); sicherer ist „Gegen E-Mail-Adresse“ mit freiwilligem Newsletter-Häkchen.</span></span></label>
                        <label class="campaign-choice" data-part="kind" data-file-only><input type="radio" name="funnel-access" id="funnel-access-free" value="free"><span>Frei herunterladbar <span class="general-hint">Ohne Formular, es werden keine Daten gesammelt.</span></span></label>
                        <div id="funnel-consent-fields">
                            <label id="funnel-button-choice" class="campaign-choice" hidden><input id="funnel-signUpByButton" type="checkbox"><span>Anmelden per Button, ohne Häkchen <span class="general-hint">Das Formular hat dann nur E-Mail-Feld und Button. Anmeldetext und Datenschutzhinweis stehen klein darunter; wer absendet, meldet sich an. Der Text muss den Newsletter deshalb klar nennen.</span></span></label>
                            <?= $funnelField('consentText', 'Datenschutzhinweis · Pflichtfeld', 'Besucher bestätigen ihn per Häkchen. Nenne Zweck und Speicherdauer und verweise auf die Datenschutzerklärung.', 'textarea', 'maxlength="1000"') ?>
                            <?= $funnelField('newsletterText', 'Newsletter-Einwilligung (optional)', 'Erscheint als eigenes, freiwilliges Häkchen. Leer lassen, wenn du keinen Newsletter anbietest. Gültig erst nach Bestätigung der Adresse.', 'textarea', 'maxlength="500"') ?>
                        </div>
                    </fieldset>
                    <fieldset class="campaign-section" data-part="page">
                        <legend>Eigene Seite (optional)</legend>
                        <p id="funnel-page-unavailable" class="general-hint" hidden><?= $byKind('Die Website hat keine Vorlage für eigene Funnel-Seiten (templates/website/download-page.php). Bis sie eine bekommt, erscheint die Datei nur im Download-Baustein.', 'Die Website hat keine Vorlage für eigene Seiten (templates/website/download-page.php). Bis sie eine bekommt, erscheint die Anmeldung nur im Baustein.') ?></p>
                        <label class="campaign-choice"><input id="funnel-page-enabled" type="checkbox" aria-describedby="funnel-page-enabled-error"><span>Eigene Seite auf der Website <span class="general-hint"><?= $byKind('Eine Landingpage nur für diese Datei, mit Formular. Sie erscheint, solange die Datei veröffentlicht ist.', 'Eine Landingpage nur für diese Anmeldung. Sie erscheint, solange die Anmeldung veröffentlicht ist.') ?></span></span></label>
                        <p id="funnel-page-enabled-error" class="field-error" hidden></p>
                        <p id="funnel-embed" class="general-hint"></p>
                        <div id="funnel-page-fields" hidden>
                            <?= $funnelField('page-path', 'Pfad · Pflichtfeld', 'Zum Beispiel /checkliste-umzug: Kleinbuchstaben, Ziffern und Bindestriche. Seiten und Beiträge der Website haben Vorrang.', 'input', 'maxlength="160" autocomplete="off" spellcheck="false"') ?>
                            <?= $funnelField('page-eyebrow', 'Kleine Überschrift (optional)', 'Steht über der Überschrift, z. B. „Kostenlose Checkliste“.', 'input', 'maxlength="60"') ?>
                            <div data-free-only><?= $funnelField('page-heading', 'Überschrift (optional)', 'Leer: der Titel der Datei. Ein Zeilenumbruch teilt sie, wenn die Website das vorsieht.', 'textarea', 'maxlength="160" rows="2"', 'Leer: der Titel. Ein Zeilenumbruch teilt sie, wenn die Website das vorsieht.') ?></div>
                            <div data-free-only><?= $funnelField('page-intro', 'Einleitung (optional)', 'Leer: die Beschreibung der Datei.', 'textarea', 'maxlength="1000"', 'Leer: die Beschreibung.') ?></div>
                            <?= $funnelField('page-contents', 'Das steckt drin (optional)', 'Ein Punkt pro Zeile, höchstens 12.', 'textarea', 'maxlength="2000" rows="5"') ?>
                            <?= $funnelField('page-facts', 'Hinweis (optional)', 'Zum Beispiel „5 Seiten zum Ausfüllen, am Bildschirm oder ausgedruckt.“', 'input', 'maxlength="200"') ?>
                            <?= $funnelField('page-title', 'Seitentitel für Suchmaschinen (optional)', 'Steht im Browser-Tab und bei Google. Leer: der Titel der Datei.', 'input', 'maxlength="120"', 'Steht im Browser-Tab und bei Google. Leer: der Titel.') ?>
                            <?= $funnelField('page-description', 'Seitenbeschreibung für Suchmaschinen (optional)', 'Ein, zwei Sätze für Google und beim Teilen. Leer: die allgemeine Beschreibung der Website.', 'textarea', 'maxlength="300"') ?>
                        </div>
                    </fieldset>
                    <fieldset class="campaign-section" data-part="publish">
                        <legend>Veröffentlichung</legend>
                        <label class="campaign-choice"><input id="funnel-published" type="checkbox"><span>Auf der Website anbieten <span class="general-hint"><?= $byKind('Nur veröffentlichte Dateien erscheinen im Download-Baustein und lassen sich herunterladen.', 'Nur veröffentlichte Anmeldungen erscheinen auf der Website.') ?></span></span></label>
                    </fieldset>
                    <div class="campaign-actions">
                        <button id="funnel-save" class="button button-primary" type="submit">Speichern</button>
                        <button id="funnel-delete" class="button button-secondary appointment-delete" type="button" hidden>Datei löschen</button>
                        <p id="funnel-form-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
                    </div>
                </form>
    </section>
    <?php require __DIR__ . '/funnel-contacts.php'; ?>
</div>

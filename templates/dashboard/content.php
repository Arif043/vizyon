<?php declare(strict_types=1); ?>
<div id="content-browser" class="content-browser" data-split data-assets-path="<?= $escape($assetsPath) ?>">
    <div id="content-status">
    <p id="content-loading" class="cms-notice" role="status" hidden>Inhalte werden geladen …</p>
    <div id="content-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="content-error-message"></p><ul id="content-error-fields"></ul><ul id="content-element-errors"></ul><ul id="content-blog-element-errors"></ul>
        <div class="preferences-actions">
            <button id="content-retry" type="button" class="button button-secondary">Erneut versuchen</button>
            <button id="content-reload" type="button" class="button button-secondary" hidden>Aktuellen Stand laden</button>
            <a href="#general" data-area="general" class="button button-secondary">Zu Allgemein</a>
        </div>
    </div>
    <p id="content-success" class="general-success" role="status" hidden>Gespeichert. Die Änderungen sind auf der Website sichtbar.</p>
    </div>
    <div id="content-empty" class="cms-notice" hidden>
        <p id="content-empty-message"></p>
        <p>Seiten und Abschnitte werden in <code>config/cms.json</code> definiert, nicht im CMS angelegt.</p>
        <button id="content-refresh" class="button button-secondary" type="button">Konfiguration erneut prüfen</button>
    </div>
    <div id="content-split" class="split" data-view="overview">
    <div id="content-overview" class="pane-list" hidden>
        <div class="general-field content-filter">
            <label for="content-search">Seiten suchen</label>
            <input id="content-search" type="search" autocomplete="off" placeholder="Name oder Pfad">
        </div>
        <p id="content-count" class="muted" role="status"></p>
        <p id="content-no-results" class="cms-notice" hidden>Keine passenden Seiten. Ändere oder leere den Suchbegriff.</p>
        <ul id="content-pages" class="content-list"></ul>
    </div>
    <div class="pane-detail">
        <nav id="content-breadcrumb" class="content-breadcrumb" aria-label="Inhaltsnavigation" hidden>
            <a href="#content" data-content-page="">Seiten</a>
            <a id="content-page-back" href="#content" data-content-page="" hidden>Zur Seite</a>
            <span id="content-current" aria-current="page" hidden></span>
        </nav>
        <p class="pane-placeholder">Wähle links eine Seite, um Titel, SEO, Abschnitte oder den Blog zu bearbeiten.</p>
    <article id="content-detail" hidden aria-labelledby="content-title">
        <header class="content-heading">
            <h2 id="content-title" tabindex="-1"></h2>
            <p id="content-path" class="muted"></p>
            <div id="content-funnels" hidden></div>
            <p id="content-language" class="general-hint"></p>
        </header>
        <p id="content-readonly" class="cms-notice" hidden>Deine Gruppe kann Inhalte ansehen, aber nicht bearbeiten.</p>
        <section id="content-publication" class="content-setting-row" aria-labelledby="content-visibility-setting-title" hidden>
            <a id="content-visibility-open" class="settings-row-link" href="#content" aria-controls="content-visibility-dialog">
                <div class="general-field"><h3 id="content-visibility-setting-title">Sichtbarkeit</h3><span id="content-visibility-summary" class="general-hint"></span></div>
                <?php require __DIR__ . '/row-chevron.php'; ?>
            </a>
        </section>
        <dialog id="content-visibility-dialog" class="seo-dialog content-settings-dialog" data-page aria-labelledby="content-visibility-dialog-title" aria-describedby="content-publication-status">
            <header class="seo-header">
                <h2 id="content-visibility-dialog-title" tabindex="-1">Sichtbarkeit</h2>
            </header>
            <p id="content-publication-status" class="general-hint" role="status"></p>
            <p class="general-hint">Gilt für diese Seite und die ausgewählte Inhaltssprache. Ausblenden nimmt die Inhalte von der Website, gespeicherte Werte bleiben erhalten. Anzeigen macht den gespeicherten Stand wieder sichtbar.</p>
            <div id="content-visibility-status"></div>
            <footer class="dialog-actions">
                <button id="content-visibility-close" type="button" class="button button-secondary">Schließen</button>
                <button id="content-publish" class="button button-primary" type="button">Anzeigen</button>
                <button id="content-unpublish" class="button button-primary" type="button" hidden>Ausblenden</button>
            </footer>
        </dialog>
        <form id="content-form" novalidate>
            <section class="content-setting-row" aria-labelledby="content-title-setting-title">
                <a id="content-title-open" class="settings-row-link" href="#content" aria-controls="content-title-dialog">
                    <div class="general-field"><h3 id="content-title-setting-title">Seitentitel</h3><span id="content-title-summary" class="general-hint"></span></div>
                    <?php require __DIR__ . '/row-chevron.php'; ?>
                </a>
            </section>
            <dialog id="content-title-dialog" class="seo-dialog content-settings-dialog" data-page aria-labelledby="content-title-dialog-title" aria-describedby="content-title-description">
                <header class="seo-header">
                    <h2 id="content-title-dialog-title" tabindex="-1">Seitentitel</h2>
                </header>
                <p id="content-title-description" class="general-hint">Leer lassen, um den Website-Standardtitel zu verwenden. Speichern übernimmt Titel und SEO direkt auf die Website.</p>
                <div id="content-title-status"></div>
                <p id="content-title-readonly" class="cms-notice" hidden>Die Einstellungen können nur angesehen werden.</p>
                <fieldset id="content-fields"><legend class="sr-only">Seitentitel</legend></fieldset>
                <p id="content-title-preview-status" class="general-hint preview-status" role="status" hidden></p>
                <footer class="dialog-actions">
                    <button id="content-title-close" type="button" class="button button-secondary">Schließen</button>
                    <button id="content-title-preview" type="button" class="button button-secondary" aria-describedby="content-title-preview-status" hidden>Vorschau</button>
                    <button id="content-save" class="button button-primary" type="submit" form="content-form">Speichern</button>
                </footer>
            </dialog>
            <section class="content-setting-row" aria-labelledby="content-seo-title">
                <a id="content-seo-open" class="settings-row-link" href="#content" aria-controls="content-seo-dialog">
                    <div class="general-field"><h3 id="content-seo-title">Seitenspezifisches SEO</h3><span id="content-seo-summary" class="general-hint"></span></div>
                    <?php require __DIR__ . '/row-chevron.php'; ?>
                </a>
            </section>
            <dialog id="content-seo-dialog" class="seo-dialog content-seo-dialog" data-page aria-labelledby="content-seo-dialog-title" aria-describedby="content-seo-description">
                <header class="seo-header">
                    <h2 id="content-seo-dialog-title" tabindex="-1">Seitenspezifisches SEO</h2>
                </header>
                <p id="content-seo-description" class="general-hint">Gilt für diese Seite und die ausgewählte Inhaltssprache. Gespeicherte Änderungen sind direkt auf der Website sichtbar.</p>
                <div id="content-seo-status"></div>
                <p id="content-seo-readonly" class="cms-notice" hidden>Die Einstellungen können nur angesehen werden.</p>
                <fieldset id="content-seo-fields"><legend class="sr-only">SEO-Einstellungen</legend></fieldset>
                <p id="content-seo-preview-status" class="general-hint preview-status" role="status" hidden></p>
                <footer class="dialog-actions">
                    <button id="content-seo-close" type="button" class="button button-secondary">Schließen</button>
                    <button id="content-seo-preview" type="button" class="button button-secondary" aria-describedby="content-seo-preview-status" hidden>Vorschau</button>
                    <button id="content-seo-save" class="button button-primary" type="submit" form="content-form">Speichern</button>
                </footer>
            </dialog>
        </form>
        <p id="content-draft-hint" class="general-hint content-draft-hint">Speichern übernimmt Änderungen direkt auf die Website – für die ausgewählte Inhaltssprache.</p>
        <section id="content-section-list" class="content-sections" aria-labelledby="content-sections-title">
            <div class="content-sections-heading">
                <h3 id="content-sections-title">Abschnitte</h3>
                <button id="content-visual-open" type="button" class="button button-secondary content-visual-open" aria-haspopup="dialog" hidden>Visuell bearbeiten</button>
            </div>
            <p class="general-hint">Öffne einen Abschnitt, um seine konfigurierten Elemente anzusehen.</p>
            <p id="content-sections-empty" class="muted" hidden>Für diese Seite sind keine Abschnitte konfiguriert.</p>
            <ul id="content-sections" class="content-list"></ul>
        </section>
        <section id="content-posts" class="content-sections" aria-labelledby="content-posts-title" hidden>
            <h3 id="content-posts-title">Blog</h3>
            <a id="content-blog-open" class="content-page-link" href="#content" data-content-page=""></a>
        </section>
    </article>
    <article id="content-section" hidden aria-labelledby="content-section-title">
        <header class="content-heading">
            <h2 id="content-section-title" tabindex="-1"></h2>
            <p id="content-section-context" class="general-hint"></p>
        </header>
        <p class="general-hint">Änderungen werden beim Speichern direkt auf die Website übernommen – für die ausgewählte Inhaltssprache.</p>
        <p id="content-element-readonly" class="cms-notice" hidden>Deine Gruppe kann die Formulare ansehen, aber nicht bearbeiten.</p>
        <p id="content-element-status" class="general-hint" role="status"></p>
        <p id="content-section-empty" class="cms-notice" hidden>Dieser Abschnitt enthält noch keine Elemente. Dein Website-Entwickler kann sie in der Config ergänzen. Über die Navigation gelangst du zurück zur Seite.</p>
        <form id="content-section-form" novalidate>
            <fieldset id="content-element-fields"><legend class="sr-only">Abschnitt bearbeiten</legend></fieldset>
            <div class="preferences-actions">
                <button id="content-element-save" type="submit" class="button button-primary">Abschnitt speichern</button>
                <button id="content-element-preview" type="button" class="button button-secondary" aria-describedby="content-element-preview-status" hidden>Vorschau</button>
            </div>
            <p id="content-element-preview-status" class="general-hint preview-status" role="status" hidden></p>
        </form>
    </article>
    <?php require __DIR__ . '/blog.php'; ?>
    </div>
    </div>
    <?php require __DIR__ . '/visual-editor.php'; ?>
</div>

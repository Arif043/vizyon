<?php declare(strict_types=1); ?>
<article id="content-blog" hidden aria-labelledby="content-blog-heading">
    <header class="content-heading">
        <h2 id="content-blog-heading" tabindex="-1">Blog</h2>
        <p id="content-blog-context" class="general-hint"></p>
    </header>
    <p class="general-hint">Beiträge werden als sprachabhängige Entwürfe gespeichert, nicht veröffentlicht.</p>
    <p id="content-blog-readonly" class="cms-notice" hidden>Deine Gruppe darf Beiträge ansehen, aber nicht bearbeiten.</p>
    <div id="content-blog-list" hidden>
        <a id="content-blog-create" class="button button-primary" href="#content" data-content-page="">Beitrag anlegen</a>
        <p id="content-blog-empty" class="cms-notice" hidden>Noch keine Beiträge für dieses Thema und diese Sprache. Lege den ersten Beitrag an.</p>
        <p id="content-blog-count" class="general-hint" role="status"></p>
        <ul id="content-blog-posts" class="content-list"></ul>
        <div class="preferences-actions">
            <button id="content-blog-previous" class="button button-secondary" type="button" hidden>Vorherige Beiträge</button>
            <button id="content-blog-next" class="button button-secondary" type="button" hidden>Weitere Beiträge</button>
        </div>
    </div>
    <form id="content-blog-form" novalidate hidden>
        <a id="content-blog-back" href="#content" data-content-page="" class="button button-secondary">Zur Beitragsübersicht</a>
        <fieldset id="content-blog-fields">
            <legend class="sr-only">Beitrag bearbeiten</legend>
            <section id="content-blog-custom" hidden aria-label="Konfigurierte Beitragsfelder">
                <p id="content-blog-element-readonly" class="cms-notice" hidden>Diese Felder können nur angesehen werden.</p>
                <p id="content-blog-element-status" class="general-hint" role="status"></p>
                <fieldset id="content-blog-element-fields"><legend class="sr-only">Konfigurierte Elemente</legend></fieldset>
            </section>
            <div class="general-field">
                <span id="content-blog-body-label">Beitragstext</span>
                <div class="blog-editor-shell">
                    <div id="content-blog-toolbar" class="blog-toolbar" role="group" aria-label="Textformatierung">
                        <button type="button" class="ql-bold" aria-pressed="false">Fett</button>
                        <button type="button" class="ql-italic" aria-pressed="false">Kursiv</button>
                        <button type="button" class="ql-underline" aria-pressed="false">Unterstrichen</button>
                        <button type="button" class="ql-strike" aria-pressed="false">Durchgestrichen</button>
                        <button type="button" class="ql-header" value="2" aria-label="Überschrift Ebene 2" aria-pressed="false">H2</button>
                        <button type="button" class="ql-header" value="3" aria-label="Überschrift Ebene 3" aria-pressed="false">H3</button>
                        <button type="button" class="ql-list" value="ordered" aria-pressed="false">Nummeriert</button>
                        <button type="button" class="ql-list" value="bullet" aria-pressed="false">Aufzählung</button>
                        <button type="button" class="ql-blockquote" aria-pressed="false">Zitat</button>
                        <button type="button" class="ql-link" aria-pressed="false">Link</button>
                        <button type="button" class="ql-clean">Formatierung entfernen</button>
                    </div>
                    <div id="content-blog-editor"></div>
                </div>
                <p id="content-blog-body-help" class="general-hint">Formatiere Text mit der Toolbar. Bilder und Videos werden über die konfigurierten Medienfelder gepflegt.</p>
                <p id="content-blog-body-empty" class="general-hint" role="status">Noch kein Beitragstext. Schreibe deinen ersten Absatz.</p>
                <p id="content-blog-body-count" class="general-hint"></p>
                <p id="content-blog-body-error" class="field-error" hidden></p>
            </div>
        </fieldset>
        <div class="preferences-actions">
            <button id="content-blog-save" class="button button-primary" type="submit">Entwurf speichern</button>
            <button id="content-blog-delete" class="button button-secondary" type="button" hidden>Beitrag löschen</button>
        </div>
    </form>
</article>

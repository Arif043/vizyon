<?php declare(strict_types=1); ?>
<article id="content-blog" hidden aria-labelledby="content-blog-heading">
    <header class="content-heading">
        <a id="content-blog-origin" class="page-back" href="#content" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg><span id="content-blog-origin-label">Zurück</span></a>
        <h2 id="content-blog-heading" tabindex="-1">Blog</h2>
        <p id="content-blog-context" class="general-hint"></p>
    </header>
    <p id="content-blog-draft-hint" class="general-hint">Speichern übernimmt den Beitrag direkt auf die Website – für die ausgewählte Inhaltssprache.</p>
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
        <p id="content-blog-publication-status" class="general-hint" role="status"></p>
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
                        <select class="ql-header" aria-label="Absatzformat" title="Absatzformat">
                            <option value="" selected>Normal</option>
                            <option value="2">Überschrift 2</option>
                            <option value="3">Überschrift 3</option>
                        </select>
                        <span class="blog-toolbar-group" role="group" aria-label="Zeichenformatierung">
                        <button type="button" class="ql-bold" aria-label="Fett" title="Fett" aria-pressed="false">Fett</button>
                        <button type="button" class="ql-italic" aria-label="Kursiv" title="Kursiv" aria-pressed="false">Kursiv</button>
                        <button type="button" class="ql-underline" aria-label="Unterstrichen" title="Unterstrichen" aria-pressed="false">Unterstrichen</button>
                        <button type="button" class="ql-strike" aria-label="Durchgestrichen" title="Durchgestrichen" aria-pressed="false">Durchgestrichen</button>
                        <button type="button" class="ql-code" aria-label="Code im Text" title="Code im Text" aria-pressed="false">Code</button>
                        </span>
                        <span class="blog-toolbar-group" role="group" aria-label="Listen und Zitate">
                        <button type="button" class="ql-list" value="ordered" aria-pressed="false">Nummeriert</button>
                        <button type="button" class="ql-list" value="bullet" aria-pressed="false">Aufzählung</button>
                        <button type="button" class="ql-blockquote" aria-pressed="false">Zitat</button>
                        </span>
                        <select class="ql-code-block" aria-label="Codeblock" title="Codeblock">
                            <option value="" selected>Kein Code</option>
                            <option value="plain">Codeblock</option>
                            <option value="bash">Codeblock: Bash</option>
                            <option value="css">Codeblock: CSS</option>
                            <option value="dart">Codeblock: Dart</option>
                            <option value="html">Codeblock: HTML</option>
                            <option value="java">Codeblock: Java</option>
                            <option value="javascript">Codeblock: JavaScript</option>
                            <option value="json">Codeblock: JSON</option>
                            <option value="kotlin">Codeblock: Kotlin</option>
                            <option value="php">Codeblock: PHP</option>
                            <option value="python">Codeblock: Python</option>
                            <option value="sql">Codeblock: SQL</option>
                            <option value="swift">Codeblock: Swift</option>
                            <option value="typescript">Codeblock: TypeScript</option>
                            <option value="yaml">Codeblock: YAML</option>
                        </select>
                        <span class="blog-toolbar-group" role="group" aria-label="Links und Formatierung">
                        <button type="button" class="ql-link" aria-pressed="false">Link</button>
                        <button type="button" class="ql-figure" aria-label="Bild einfügen" title="Bild einfügen">Bild</button>
                        <button type="button" class="ql-clean">Formatierung entfernen</button>
                        </span>
                    </div>
                    <div class="blog-editor-stage">
                        <div id="content-blog-editor"></div>
                        <button id="content-blog-insert-image" type="button" class="blog-insert-image" aria-label="Bild einfügen" title="Bild einfügen" tabindex="-1" hidden>+</button>
                    </div>
                    <input id="content-blog-image-file" type="file" accept="image/png,image/jpeg,image/webp" multiple hidden>
                </div>
                <p id="content-blog-body-help" class="general-hint">Formatiere Text mit der Toolbar. Bilder fügst du über „Bild einfügen“, das Plus an einer leeren Zeile, per Ziehen oder Einfügen ein (PNG, JPEG oder WebP, maximal 20 MB, bis zu 30 pro Beitrag). Neue Bilder werden beim Speichern hochgeladen.</p>
                <?php require __DIR__ . '/blog-image-panel.php'; ?>
                <p id="content-blog-body-empty" class="general-hint" role="status">Noch kein Beitragstext. Schreibe deinen ersten Absatz.</p>
                <p id="content-blog-body-count" class="general-hint"></p>
                <p id="content-blog-body-error" class="field-error" hidden></p>
            </div>
        </fieldset>
        <div class="preferences-actions">
            <button id="content-blog-save" class="button button-primary" type="submit">Speichern</button>
            <button id="content-blog-preview" type="button" class="button button-secondary" aria-describedby="content-blog-preview-status" hidden>Vorschau</button>
            <button id="content-blog-publish" class="button button-secondary" type="button" hidden>Anzeigen</button>
            <button id="content-blog-unpublish" class="button button-secondary" type="button" hidden>Ausblenden</button>
            <button id="content-blog-delete" class="button button-secondary" type="button" hidden>Beitrag löschen</button>
        </div>
        <p id="content-blog-preview-status" class="general-hint preview-status" role="status" hidden></p>
    </form>
    <?php require __DIR__ . '/comments.php'; ?>
</article>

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
            <div class="general-field">
                <label for="content-blog-title">Titel</label>
                <input id="content-blog-title" type="text" maxlength="200" required aria-describedby="content-blog-title-error">
                <p id="content-blog-title-error" class="field-error" hidden></p>
            </div>
            <div class="general-field">
                <label for="content-blog-excerpt">Kurzbeschreibung</label>
                <textarea id="content-blog-excerpt" rows="3" maxlength="500" aria-describedby="content-blog-excerpt-error"></textarea>
                <p id="content-blog-excerpt-error" class="field-error" hidden></p>
            </div>
            <div class="general-field">
                <label for="content-blog-body">Beitragstext</label>
                <textarea id="content-blog-body" rows="16" maxlength="100000" aria-describedby="content-blog-body-help content-blog-body-error"></textarea>
                <p id="content-blog-body-help" class="general-hint">Klartext mit Absätzen; HTML wird nicht unterstützt.</p>
                <p id="content-blog-body-error" class="field-error" hidden></p>
            </div>
        </fieldset>
        <div class="preferences-actions">
            <button id="content-blog-save" class="button button-primary" type="submit">Entwurf speichern</button>
            <button id="content-blog-delete" class="button button-secondary" type="button" hidden>Beitrag löschen</button>
        </div>
    </form>
</article>

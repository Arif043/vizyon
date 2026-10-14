<?php declare(strict_types=1); ?>
<div id="content-browser" class="content-browser">
    <nav id="content-breadcrumb" class="content-breadcrumb" aria-label="Inhaltsnavigation" hidden>
        <a href="#content" data-content-page="" class="button button-secondary">Zur Seitenübersicht</a>
        <span id="content-current"></span>
    </nav>
    <p id="content-loading" class="cms-notice" role="status" hidden>Inhalte werden geladen …</p>
    <div id="content-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="content-error-message"></p><ul id="content-error-fields"></ul>
        <div class="preferences-actions">
            <button id="content-retry" type="button" class="button button-secondary">Erneut versuchen</button>
            <button id="content-reload" type="button" class="button button-secondary" hidden>Aktuellen Stand laden</button>
            <a href="#general" data-area="general" class="button button-secondary">Zu Allgemein</a>
        </div>
    </div>
    <p id="content-success" class="general-success" role="status" hidden>Entwurf gespeichert. Die Website wurde nicht veröffentlicht.</p>
    <div id="content-empty" class="cms-notice" hidden>
        <p id="content-empty-message"></p>
        <p>Seiten und Abschnitte werden in <code>config/cms.json</code> definiert, nicht im CMS angelegt.</p>
        <button id="content-refresh" class="button button-secondary" type="button">Konfiguration erneut prüfen</button>
    </div>
    <div id="content-overview" hidden>
        <div class="general-field content-filter">
            <label for="content-search">Seiten suchen</label>
            <input id="content-search" type="search" autocomplete="off" placeholder="Name oder Pfad">
        </div>
        <p id="content-count" class="muted" role="status"></p>
        <p id="content-no-results" class="cms-notice" hidden>Keine passenden Seiten. Ändere oder leere den Suchbegriff.</p>
        <ul id="content-pages" class="content-list"></ul>
    </div>
    <article id="content-detail" hidden aria-labelledby="content-title">
        <header class="content-heading">
            <h2 id="content-title" tabindex="-1"></h2>
            <p id="content-path" class="muted"></p>
            <p id="content-language" class="general-hint"></p>
        </header>
        <p class="general-hint">Du bearbeitest einen Metadaten-Entwurf. Speichern veröffentlicht keine Website-Inhalte.</p>
        <p id="content-readonly" class="cms-notice" hidden>Deine Gruppe kann Inhalte ansehen, aber nicht bearbeiten.</p>
        <form id="content-form" novalidate>
            <fieldset id="content-fields"><legend class="sr-only">Seitentitel und SEO</legend></fieldset>
            <button id="content-save" class="button button-primary" type="submit">Entwurf speichern</button>
        </form>
        <section class="content-sections" aria-labelledby="content-sections-title">
            <h3 id="content-sections-title">Abschnitte</h3>
            <p class="general-hint">Die Abschnitte stammen aus der Config. Ihr Element- und Containereditor ist noch nicht implementiert.</p>
            <p id="content-sections-empty" class="muted" hidden>Für diese Seite sind keine Abschnitte konfiguriert.</p>
            <ul id="content-sections" class="content-list"></ul>
        </section>
        <section id="content-posts" class="content-sections" aria-labelledby="content-posts-title" hidden>
            <h3 id="content-posts-title">Beiträge</h3>
            <p class="muted">In der Config freigegeben. Beitragseditor und Kommentare sind noch nicht implementiert.</p>
        </section>
    </article>
</div>

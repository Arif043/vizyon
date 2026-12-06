<?php declare(strict_types=1); ?>
<div id="blogs-overview" class="blogs-overview">
    <p id="blogs-context" class="general-hint"></p>
    <p id="blogs-loading" class="cms-notice" role="status" hidden>Blogs werden geladen …</p>
    <div id="blogs-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="blogs-error-message"></p>
        <button id="blogs-retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div id="blogs-empty" class="cms-notice" hidden>
        <p>Für diese Inhaltssprache ist noch kein Blog eingerichtet. Ein Blog gehört immer zu einer Seite: Dein Website-Entwickler ergänzt dafür in <code>config/cms.json</code> bei der Seite einen <code>blog</code>-Eintrag.</p>
    </div>
    <div id="blogs-results" hidden>
        <section aria-labelledby="blogs-list-heading">
            <h2 id="blogs-list-heading">Alle Blogs</h2>
            <ul id="blogs-list" class="blogs-list" role="list"></ul>
        </section>
        <section aria-labelledby="blogs-recent-heading">
            <h2 id="blogs-recent-heading">Zuletzt bearbeitet</h2>
            <p id="blogs-recent-empty" class="muted" hidden>Noch keine Beiträge in dieser Inhaltssprache.</p>
            <ul id="blogs-recent" class="blogs-recent" role="list"></ul>
        </section>
    </div>
</div>

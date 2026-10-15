<?php declare(strict_types=1); ?>
<section id="content-comments-panel" class="comment-section comment-moderation-page" aria-labelledby="content-blog-heading" hidden>
    <a id="content-comments-back" href="#content" data-content-page="" class="button button-secondary">Zur Beitragsübersicht</a>
    <p class="general-hint">Alle CMS-Gruppen dürfen Kommentare verwalten; Beitragstexte bleiben unverändert.</p>
    <form id="content-comments-settings" class="comment-settings">
        <div class="general-field">
            <label for="content-comments-mode">Kommentarfunktion für diesen Beitrag</label>
            <select id="content-comments-mode" aria-describedby="content-comments-mode-help" disabled>
                <option value="disabled">Deaktiviert</option>
                <option value="moderated">Mit Freigabe veröffentlichen</option>
                <option value="direct">Direkt veröffentlichen</option>
            </select>
            <p id="content-comments-mode-help" class="general-hint">Gilt sofort für neue Kommentare. Vorhandene Kommentare behalten ihren Status. Die Config muss Kommentare für das Blog-Thema erlauben.</p>
        </div>
        <button id="content-comments-settings-save" class="button button-secondary" type="submit" disabled>Einstellung speichern</button>
    </form>
    <p id="content-comments-disabled" class="cms-notice" hidden>Die Kommentarfunktion ist für diesen Beitrag deaktiviert. Vorhandene Kommentare bleiben hier verwaltbar.</p>
    <div class="general-field">
        <label for="content-comments-filter">Kommentarstatus</label>
        <select id="content-comments-filter"><option value="">Alle</option><option value="pending">Wartet auf Freigabe</option><option value="approved">Freigegeben</option><option value="hidden">Ausgeblendet</option></select>
    </div>
    <p id="content-comments-loading" class="cms-notice" role="status" hidden>Kommentare werden geladen …</p>
    <div id="content-comments-error" class="cms-notice cms-error" role="alert" tabindex="-1" hidden>
        <p id="content-comments-error-message"></p>
        <button id="content-comments-retry" class="button button-secondary" type="button">Erneut versuchen / neu laden</button>
    </div>
    <p id="content-comments-empty" class="general-hint" hidden>Keine Kommentare in dieser Auswahl. Nach einem Besucherkommentar kannst du ihn hier freigeben.</p>
    <p id="content-comments-success" class="general-success" role="status" hidden></p>
    <p id="content-comments-count" class="general-hint" role="status"></p>
    <ol id="content-comments-list" class="comment-list"></ol>
    <div class="preferences-actions">
        <button id="content-comments-previous" class="button button-secondary" type="button" hidden>Vorherige Kommentare</button>
        <button id="content-comments-next" class="button button-secondary" type="button" hidden>Weitere Kommentare</button>
    </div>
</section>

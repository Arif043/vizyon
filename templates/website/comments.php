<?php declare(strict_types=1); ?>
<section class="comment-section" data-public-comments data-base-path="<?= $escape($basePath) ?>"
    data-url="<?= $escape('/api/v1/content/' . $pageKey . '/blog/' . $blogPost['id'] . '/comments?locale=' . rawurlencode($locale)) ?>"
    aria-labelledby="comments-heading">
    <h2 id="comments-heading">Kommentare</h2>
    <p data-comment="loading" role="status">Kommentare werden geladen …</p>
    <div data-comment="error" class="comment-error" role="alert" tabindex="-1" hidden>
        <p data-comment="error-message"></p><ul data-comment="errors" class="comment-errors"></ul>
        <button data-comment="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <p data-comment="disabled" hidden>Die Kommentarfunktion ist für diesen Beitrag deaktiviert.</p>
    <p data-comment="empty" hidden>Noch keine freigegebenen Kommentare. Schreibe den ersten Kommentar.</p>
    <p data-comment="count" role="status"></p>
    <ol data-comment="list" class="comment-list"></ol>
    <div class="comment-actions">
        <button data-comment="previous" class="button button-secondary" type="button" hidden>Vorherige Kommentare</button>
        <button data-comment="next" class="button button-secondary" type="button" hidden>Weitere Kommentare</button>
    </div>
    <form data-comment="form" novalidate>
        <p id="comment-help" data-comment="help">Dein Name und Kommentar werden nach redaktioneller Freigabe öffentlich angezeigt. Bitte keine vertraulichen Angaben eintragen.</p>
        <fieldset data-comment="fields" class="comment-fields" disabled>
            <legend class="sr-only">Kommentar schreiben</legend>
            <div>
                <label for="comment-authorName">Dein Name</label>
                <input id="comment-authorName" name="authorName" data-comment="authorName" autocomplete="name" required minlength="2" maxlength="100" aria-describedby="comment-authorName-error comment-help">
                <p id="comment-authorName-error" data-comment="authorName-error" class="comment-error" hidden></p>
            </div>
            <div>
                <label for="comment-body">Dein Kommentar</label>
                <textarea id="comment-body" name="body" data-comment="body" rows="5" required maxlength="5000" aria-describedby="comment-body-error comment-help"></textarea>
                <p id="comment-body-error" data-comment="body-error" class="comment-error" hidden></p>
            </div>
            <button data-comment="submit" class="button button-primary" type="submit">Kommentar senden</button>
        </fieldset>
    </form>
    <p data-comment="success" role="status" hidden>Danke! Dein Kommentar wartet auf Freigabe.</p>
    <noscript><p>Zum Laden und Schreiben von Kommentaren bitte JavaScript aktivieren.</p></noscript>
</section>

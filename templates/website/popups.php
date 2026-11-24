<?php declare(strict_types=1); ?>
<?php if (!empty($popupContext)): ?>
<link rel="stylesheet" href="<?= $escape($popupContext['assetsPath']) ?>/css/popups.css">
<script type="module" src="<?= $escape($popupContext['assetsPath']) ?>/js/popups/bootstrap.js"></script>
<div data-website-popups data-endpoint="<?= $escape($popupContext['endpoint']) ?>" data-base-path="<?= $escape($popupContext['basePath']) ?>"<?php if (isset($popupContext['preview'])): ?> data-preview="<?= $escape(json_encode($popupContext['preview'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>"<?php endif; ?>>
    <p data-popup-loading class="sr-only" role="status" hidden>Website-Hinweis wird geladen …</p>
    <div data-popup-error role="status" hidden><p>Ein optionaler Website-Hinweis konnte nicht geladen werden.</p><button type="button" class="button button-secondary" data-popup-retry>Erneut versuchen</button><button type="button" class="button button-secondary" data-popup-dismiss>Hinweis ausblenden</button></div>
    <p data-popup-empty class="sr-only" hidden>Kein aktiver Website-Hinweis.</p>
    <dialog class="website-popup" data-popup-dialog aria-labelledby="website-popup-title">
        <header><h2 id="website-popup-title"></h2><button type="button" class="button button-secondary" data-popup-close>Schließen</button></header>
        <div data-popup-content></div>
    </dialog>
</div>
<?php endif; ?>

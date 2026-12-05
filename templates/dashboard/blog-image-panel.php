<?php declare(strict_types=1); ?>
<section id="content-blog-image-panel" class="blog-image-panel" aria-labelledby="content-blog-image-title" hidden>
    <h3 id="content-blog-image-title">Bild im Beitrag</h3>
    <div class="general-field">
        <label for="content-blog-image-caption">Bildunterschrift</label>
        <input id="content-blog-image-caption" type="text" maxlength="500" aria-describedby="content-blog-image-caption-hint">
        <p id="content-blog-image-caption-hint" class="general-hint">Optional, steht unter dem Bild. Maximal 500 Zeichen.</p>
    </div>
    <div class="general-field">
        <label for="content-blog-image-alt">Alternativtext</label>
        <input id="content-blog-image-alt" type="text" maxlength="300" aria-describedby="content-blog-image-alt-hint">
        <p id="content-blog-image-alt-hint" class="general-hint">Optional. Beschreibt das Bild für Menschen, die es nicht sehen können. Bei rein dekorativen Bildern leer lassen.</p>
    </div>
    <fieldset class="blog-image-size">
        <legend>Breite</legend>
        <label class="blog-image-choice"><input type="radio" name="content-blog-image-size" value="text"> Textbreite</label>
        <label class="blog-image-choice"><input type="radio" name="content-blog-image-size" value="wide"> Breit</label>
    </fieldset>
    <div class="media-actions">
        <button id="content-blog-image-edit" type="button" class="button button-secondary">Bild bearbeiten</button>
        <button id="content-blog-image-remove" type="button" class="button button-secondary">Bild entfernen</button>
        <button id="content-blog-image-done" type="button" class="button button-primary">Fertig</button>
    </div>
</section>

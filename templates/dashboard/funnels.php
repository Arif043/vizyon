<?php declare(strict_types=1); ?>
<section id="download-funnels" class="funnels" aria-labelledby="download-tab-funnels" hidden>
    <p id="funnel-loading" class="cms-notice" role="status" hidden>Funnels werden geladen …</p>
    <div id="funnel-error" class="cms-notice cms-error" role="alert" hidden>
        <p id="funnel-error-message"></p>
        <button type="button" id="funnel-retry" class="button button-secondary">Erneut versuchen</button>
    </div>
    <div id="funnel-empty" class="cms-notice" hidden>
        <p>Noch kein Funnel. Ein Funnel entsteht für jeden Lead-Magneten, den du gegen eine E-Mail-Adresse anbietest, und für jede Newsletter-Anmeldung.</p>
        <a class="button button-primary" href="#downloads/new" data-download-link>Lead-Magnet anbieten</a>
        <a class="button button-secondary" href="#downloads/newsletter" data-download-link>Newsletter-Anmeldung anlegen</a>
    </div>
    <div id="funnel-work" class="funnel-work" hidden>
        <div class="funnels-toolbar">
            <div class="campaign-field"><label for="funnel-choice">Funnel</label><select id="funnel-choice"></select></div>
            <div class="campaign-field"><label for="funnel-period">Zeitraum</label>
                <select id="funnel-period">
                    <option value="7">Letzte 7 Tage</option>
                    <option value="30" selected>Letzte 30 Tage</option>
                    <option value="90">Letzte 90 Tage</option>
                    <option value="365">Letzte 12 Monate</option>
                </select>
            </div>
            <div class="campaign-field"><label for="funnel-trace">Nachverfolgen</label><select id="funnel-trace" aria-describedby="funnel-trace-hint"></select></div>
            <div id="funnel-add" class="funnel-add" role="group" aria-label="Schritt hinzufügen">
                <button type="button" class="button button-secondary" data-add="source">+ Quelle</button>
                <button type="button" class="button button-secondary" data-add="mail">+ E-Mail</button>
                <button type="button" class="button button-secondary" data-add="goal">+ Ziel</button>
                <button type="button" class="button button-secondary" data-add="link">+ Link in E-Mail</button>
                <button type="button" class="button button-secondary" data-add="reach">+ Reach-Automation</button>
            </div>
        </div>
        <p id="funnel-trace-hint" class="general-hint">„Nachverfolgen“ zeigt den Weg der Besucher einer einzelnen Quelle. Die Linien sind so dick wie die Zahl der Menschen, die sie gehen. Gezählt wird ohne Cookies und ohne Besucherprofil.</p>
        <section id="funnel-followup" class="funnel-followup" aria-label="Versand der Follow-ups und Tags" hidden></section>
        <p id="funnel-status" class="funnel-status" role="status" tabindex="-1"></p>
        <div class="funnel-stage">
            <div id="funnel-canvas" class="funnel-canvas" role="group" aria-label="Diagramm des Funnels">
                <div class="funnel-plane">
                    <svg class="funnel-edges" aria-hidden="true"></svg>
                    <div class="funnel-labels" aria-hidden="true"></div>
                    <div class="funnel-nodes"></div>
                </div>
                <div class="funnel-controls" role="group" aria-label="Ansicht des Diagramms">
                    <button type="button" class="funnel-control" data-view="out" aria-label="Verkleinern">−</button>
                    <span class="funnel-zoom" role="status" aria-label="Zoom">100 %</span>
                    <button type="button" class="funnel-control" data-view="in" aria-label="Vergrößern">+</button>
                    <button type="button" class="funnel-control" data-view="fit">Einpassen</button>
                    <button type="button" id="funnel-fullscreen" class="funnel-control" aria-pressed="false">Vollbild</button>
                </div>
            </div>
            <ol id="funnel-steps" class="funnel-steps" aria-label="Schritte des Funnels"></ol>
            <aside id="funnel-inspector" class="funnel-inspector" aria-labelledby="funnel-inspector-title" hidden></aside>
        </div>
        <p class="general-hint funnel-canvas-help">Das Mausrad und Ziehen auf freier Fläche verschieben die Ansicht, Strg oder Cmd mit dem Mausrad zoomt. Karten lassen sich ziehen oder mit Alt und den Pfeiltasten verschieben. Das Plus an der Dankeseite und an einer E-Mail verbindet sie mit dem nächsten Schritt.</p>
        <div class="campaign-actions">
            <button type="button" id="funnel-save" class="button button-primary">Funnel speichern</button>
            <p id="funnel-dirty" class="general-hint" role="status" hidden>Ungespeicherte Änderungen.</p>
        </div>
    </div>
</section>

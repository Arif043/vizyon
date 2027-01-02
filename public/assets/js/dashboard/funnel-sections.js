/** What the fields of each Baustein are made of: its page, its panels on the draft and parts of the funnel's form. */
import { el, link } from './funnel-dom.js';
import { afterPanel } from './funnel-panel-after.js';
import { APPLICATION_PANELS } from './funnel-panel-application.js';
import { followUpPanel } from './funnel-panel-followup.js';
import { ladderPanel } from './funnel-panel-ladder.js';
import { goalPanel, signupPanel, thanksPanel } from './funnel-panel-offers.js';
import { resultPanel } from './funnel-panel-result.js';
import { SALE_PANELS } from './funnel-panel-sale.js';
import { sourcesPanel } from './funnel-panel-sources.js';
import { comparePanel, variantsPanel } from './funnel-panel-variants.js';
import { entryRole } from './funnel-page-values.js';
import { shippingPanel } from './funnel-shipping.js';

const mailText = () => [el('p', 'general-hint', 'Die Bestätigungs-E-Mail führt auf die Dankeseite. Ihren Text änderst du unter E-Mails bei den Systemtexten.'),
    Object.assign(el('a', 'button button-secondary', 'Zu den E-Mail-Texten'), { href: '#emails' })];

function confirmPanels(funnel) {
    if (funnel.sale) return [['Nach dem Kauf', thanksPanel], SALE_PANELS.orders];
    return [['E-Mail', mailText], ['Angebot auf der Dankeseite', thanksPanel]];
}

const PANELS = {
    welcome: () => [['Angebot', signupPanel]],
    upsell: () => [SALE_PANELS.upsell],
    downsell: () => [SALE_PANELS.downsell],
    confirm: confirmPanels,
    apply: () => [APPLICATION_PANELS.apply, APPLICATION_PANELS.prepare, APPLICATION_PANELS.call],
    followup: () => [['E-Mails', followUpPanel], ['Versand', shippingPanel]],
    goal: () => [['Ziel', goalPanel], ['Danach', afterPanel], ['Wertleiter', ladderPanel], ['Kosten und Ergebnis', resultPanel]],
};

/** The first page: its product, then all variants side by side, their tabs and the sources. */
const entryPanels = funnel => [...(funnel.sale ? [SALE_PANELS.order] : []),
    ['Varianten-Vergleich', comparePanel], ['Varianten', variantsPanel], ['Quellen und Links', sourcesPanel]];

function formParts(funnel, key) {
    if (key === 'optin') return funnel.application || funnel.newsletterOnly ? ['content', 'preview', 'access'] : ['file', 'preview', 'content', 'access'];
    return key === 'sales' ? ['content', 'preview', 'access'] : [];
}

/** {panels: [[title, build]], form: [part]} of one Baustein. */
export const sectionsOf = (funnel, key) => ({ panels: key === entryRole(funnel) ? entryPanels(funnel) : PANELS[key]?.(funnel) ?? [], form: formParts(funnel, key) });

/** Panels that only show data, and the one with its own save button. */
export const isReadOnly = build => build === resultPanel || build === mailText || build.readOnly === true;

/** The view "Wertleiter": the steps from the top down to the lead funnels, with the ways between funnels. */
import { el, link } from './funnel-dom.js';
import { money } from './funnel-money.js';
import { totals } from './funnel-flow.js';
import { STAGES } from './funnel-panel-ladder.js';
import { wayNames, wayNumbers } from './funnel-targets.js';

function card(funnel) {
    const item = el('li', 'funnel-ladder-funnel');
    const anchor = link('', `#funnels/${funnel.id}`, 'funnel-card');
    const head = el('span', 'funnel-card-head');
    head.append(el('strong', '', funnel.name));
    if (!funnel.published) head.append(el('span', 'campaign-state', 'Entwurf'));
    const price = funnel.ladder?.price;
    const sum = totals(funnel);
    anchor.append(head, el('span', 'funnel-card-line', `${price === null || price === undefined ? 'Ohne Preis' : money(price, 'EUR')} · ${sum.optin ?? 0} Besucher, ${sum.thanks ?? 0} bestätigt`));
    item.append(anchor, ...(funnel.transitions?.out ?? []).map(way => el('p', 'funnel-ladder-way', `↑ zu „${way.name}“ (${wayNames(way)}): ${wayNumbers(way)}`)));
    return item;
}

function stage([key, name, about], level, funnels) {
    const item = el('li', funnels.length ? 'funnel-stage' : 'funnel-stage funnel-stage-empty');
    item.setAttribute('data-stage', key);
    const heading = el('h3', '', `${level}. ${name}`);
    const list = el('ul', 'funnel-ladder-list');
    list.append(...funnels.map(card));
    const empty = el('p', 'funnel-issue', 'Auf dieser Stufe gibt es noch keinen Funnel. Wer weitergehen will, findet hier nichts.');
    item.append(heading, el('p', 'general-hint', about), funnels.length ? list : empty);
    return item;
}

/** Fills the view with the funnels of the overview, the highest step first. */
export function renderLadder(root, funnels) {
    const at = key => funnels.filter(funnel => (funnel.ladder?.stage ?? 'lead') === key);
    const list = el('ol', 'funnel-ladder');
    list.append(...STAGES.map((data, index) => stage(data, index + 1, at(data[0]))).reverse());
    root.replaceChildren(el('p', 'cms-notice', 'Erst einen Funnel zum Laufen bringen, dann die nächste Stufe bauen.'), list);
}

/** The entry of the section: one row per funnel with its numbers of the last 30 days, and the downloads without a form. */
import { el, link, number } from './funnel-dom.js';
import { totals } from './funnel-flow.js';
import { offersGoal } from './funnel-model.js';

const COLUMNS = [['optin', 'Besucher'], ['confirm', 'Eingetragen'], ['thanks', 'Bestätigt'], ['goal', 'Ziel']];
const ICONS = {
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
    newsletter: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
};

/** The four numbers of a funnel; "–" without data. */
export function listNumbers(funnel) {
    const sum = totals(funnel);
    return COLUMNS.map(([id]) => (id === 'goal' && !offersGoal(funnel) && !sum.goal) || sum[id] === undefined ? '–' : number(sum[id]));
}

function icon(kind) {
    const span = el('span', 'funnel-row-icon');
    // Fixed markup of this module, no data in it.
    span.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICONS[kind]}</svg>`;
    span.append(el('span', 'sr-only', kind === 'file' ? 'Mit Datei' : 'Newsletter-Anmeldung'));
    return span;
}

function row(funnel) {
    const item = el('li');
    const anchor = link('', `#downloads/${funnel.id}`, 'funnel-row');
    const name = el('span', 'funnel-row-name');
    name.append(el('strong', '', funnel.name));
    if (!funnel.published) {
        const badge = el('span', 'campaign-state', 'Entwurf');
        badge.setAttribute('data-status', 'draft');
        name.append(badge);
    }
    const figures = listNumbers(funnel).map((value, index) => {
        const cell = el('span', 'funnel-row-figure');
        cell.append(el('span', 'funnel-row-label', COLUMNS[index][1]), el('span', '', value));
        return cell;
    });
    anchor.append(icon(funnel.newsletterOnly ? 'newsletter' : 'file'), name, ...figures);
    item.append(anchor);
    return item;
}

function freeRow(offer) {
    const item = el('li');
    const anchor = link('', `#downloads/free/${offer.id}`);
    const meta = el('span', 'campaign-meta', `${offer.published ? '' : 'Entwurf · '}${offer.downloads} ${offer.downloads === 1 ? 'Download' : 'Downloads'}`);
    anchor.append(el('span', '', offer.title), meta);
    item.append(anchor);
    return item;
}

/** Fills both lists with funnels of the overview and offers without an e-mail form. */
export function renderList(get, funnels, offers) {
    get('list-empty').hidden = funnels.length > 0;
    get('list-table').hidden = funnels.length === 0;
    get('rows').replaceChildren(...funnels.map(row));
    const free = offers.filter(offer => !offer.requiresEmail);
    get('free-empty').hidden = free.length > 0;
    get('free-list').replaceChildren(...free.map(freeRow));
}

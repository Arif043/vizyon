/** The entry of the section: one row per funnel with its numbers of the last 30 days, and the free downloads (no form). */
import { el, link, number } from './funnel-dom.js';
import { money, verdictBadge } from './funnel-money.js';
import { totals } from './funnel-flow.js';
import { hasGoalButton } from './funnel-model.js';

const COLUMNS = [['optin', 'Besucher'], ['confirm', 'Eingetragen'], ['thanks', 'Bestätigt'], ['goal', 'Ziel']];
const SALE_COLUMNS = [['optin', 'Besucher'], ['order', 'Bestellmaske'], ['sale', 'Käufe'], ['upsell', 'Upsells']];
const columns = funnel => (funnel.sale ? SALE_COLUMNS : COLUMNS);
const ICONS = {
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
    sale: '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l3 12h11l3-8H6"/>',
    application: '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    newsletter: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
};

/** The four numbers of a funnel; "–" without data. */
export function listNumbers(funnel) {
    const sum = totals(funnel);
    return columns(funnel).map(([id]) => (id === 'goal' && !hasGoalButton(funnel) && !sum.goal) || sum[id] === undefined ? '–' : number(sum[id]));
}

function icon(kind) {
    const span = el('span', 'funnel-row-icon');
    // Fixed markup of this module, no data in it.
    span.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICONS[kind]}</svg>`;
    span.append(el('span', 'sr-only', { file: 'Mit Datei', newsletter: 'Newsletter-Anmeldung', application: 'Bewerbung', sale: 'Verkauf' }[kind]));
    return span;
}

function row(funnel) {
    const item = el('li');
    const anchor = link('', `#funnels/${funnel.id}`, 'funnel-row');
    const name = el('span', 'funnel-row-name');
    name.append(el('strong', '', funnel.name));
    if (!funnel.published) {
        const badge = el('span', 'campaign-state', 'Entwurf');
        badge.setAttribute('data-status', 'draft');
        name.append(badge);
    }
    const figures = listNumbers(funnel).map((value, index) => {
        const cell = el('span', 'funnel-row-figure');
        cell.append(el('span', 'funnel-row-label', columns(funnel)[index][1]), el('span', '', value));
        return cell;
    });
    anchor.append(icon(funnel.sale ? 'sale' : funnel.application ? 'application' : funnel.newsletterOnly ? 'newsletter' : 'file'), name, ...figures, ...result(funnel.economics));
    item.append(anchor);
    return item;
}

/** Cost of the period and the verdict. */
function result(economics) {
    if (!economics) return [];
    const cost = el('span', 'funnel-row-figure');
    cost.append(el('span', 'funnel-row-label', 'Kosten'), el('span', '', economics.summary.cost ? money(economics.summary.cost, economics.currency) : '–'));
    const verdict = el('span', 'funnel-row-verdict');
    verdict.append(verdictBadge(economics.summary.verdict));
    return [cost, verdict];
}

function freeRow(funnel) {
    const item = el('li');
    const anchor = link('', `#funnels/free/${funnel.id}`);
    const meta = el('span', 'campaign-meta', `${funnel.published ? '' : 'Entwurf · '}${funnel.downloads} ${funnel.downloads === 1 ? 'Download' : 'Downloads'}`);
    anchor.append(el('span', '', funnel.title), meta);
    item.append(anchor);
    return item;
}

/** Fills both lists with funnels of the overview and records without an e-mail form. */
export function renderList(get, funnels, records) {
    get('list-empty').hidden = funnels.length > 0;
    get('list-table').hidden = funnels.length === 0;
    get('rows').replaceChildren(...funnels.map(row));
    const free = records.filter(record => !record.requiresEmail);
    get('free-empty').hidden = free.length > 0;
    get('free-list').replaceChildren(...free.map(freeRow));
}

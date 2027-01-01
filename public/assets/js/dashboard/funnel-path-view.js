/** Draws the Bausteine as connected cards; between them a "+" adds an optional one. */
import { button, el, link, number } from './funnel-dom.js';
import { NAMES, addable, bausteine } from './funnel-path.js';

const ICONS = {
    hooks: '<path d="M3 11l18-5v12L3 14z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
    page: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    welcome: '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M12 8v13M3 12h18M12 8C9 2 4 5 7 8M12 8c3-6 8-3 5 0"/>',
    confirm: '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    apply: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
    sales: '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l3 12h11l3-8H6"/>',
    followup: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    goal: '<path d="M5 21V4M5 4h13l-3 4 3 4H5"/>',
};

function icon(key) {
    const span = el('span', 'funnel-row-icon');
    // Fixed markup of this module, no data in it.
    span.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICONS[key] ?? ICONS.page}</svg>`;
    return span;
}

/** "40 · Eingetragen · 40 % · Richtwert 20 %"; the judgement is also said in words. */
export function figureText(figure) {
    if (!figure) return '';
    const rate = figure.rate === null || figure.rate === undefined ? '' : ` · ${number(figure.rate)} %`;
    const guide = rate && figure.guide ? ` · Richtwert ${figure.guide} %` : '';
    const judged = { weak: ' (darunter)', good: ' (erreicht)' }[figure.state] ?? '';
    return `${number(figure.count)} ${figure.label}${rate}${guide}${judged}`;
}

function card(funnel, item, selected) {
    const anchor = link('', `#funnels/${funnel.id}/${item.key}`, 'funnel-block');
    if (item.key === selected) anchor.setAttribute('aria-current', 'true');
    const body = el('span', 'funnel-block-body');
    const note = el('span', 'funnel-block-state', item.warning ? `Achtung: ${item.text}` : item.text);
    if (item.warning) note.setAttribute('data-warning', '');
    const figure = el('span', 'funnel-block-figure', figureText(item.figure));
    if (item.figure?.state) figure.setAttribute('data-state', item.figure.state);
    body.append(el('strong', '', item.name), note, figure);
    anchor.append(icon(item.key), body);
    return anchor;
}

/** `view`: selected key, source, just added key and add(key). */
export function renderPath(list, funnel, view) {
    const entries = [];
    for (const item of bausteine(funnel, view)) {
        const entry = el('li');
        entry.append(card(funnel, item, view.selected));
        const extra = addable(funnel, item.key, view.added);
        if (extra) entry.append(button(`+ ${NAMES[extra]}`, 'button button-quiet funnel-block-add', () => view.add(extra)));
        entries.push(entry);
    }
    list.replaceChildren(...entries);
}

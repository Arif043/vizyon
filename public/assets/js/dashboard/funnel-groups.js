/** Draws the three groups: every row opens the panel of its step; the chosen one is marked. */
import { button, el, link } from './funnel-dom.js';
import { MAX_HOOKS } from './funnel-hooks.js';
import { groups } from './funnel-rows.js';

const ICONS = {
    hook: '<path d="M3 11l18-5v12L3 14z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
    page: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    gift: '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M12 8v13M3 12h18M12 8C9 2 4 5 7 8M12 8c3-6 8-3 5 0"/>',
    check: '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
    cart: '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l3 12h11l3-8H6"/>',
    flag: '<path d="M5 21V4M5 4h13l-3 4 3 4H5"/>',
    talk: '<path d="M21 12a8 8 0 0 1-12 7l-5 2 2-5a8 8 0 1 1 15-4z"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    next: '<path d="M4 12h15M13 6l6 6-6 6"/>',
};

function icon(name) {
    const span = el('span', 'funnel-row-icon');
    // Fixed markup of this module, no data in it.
    span.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICONS[name]}</svg>`;
    return span;
}

/** Whether a row is the open one; among the hooks it is the chosen hook, else the first. */
function current(data, rows, { selected, hook }) {
    if (data.key !== selected) return false;
    if (!data.hook) return true;
    return data.hook === (rows.some(item => item.hook === hook) ? hook : rows[0].hook);
}

function item(funnel, data, rows, view) {
    const entry = el('li');
    const anchor = link('', `#funnels/${funnel.id}/${data.key}`, 'funnel-step');
    if (current(data, rows, view)) anchor.setAttribute('aria-current', 'true');
    if (data.hook) anchor.addEventListener('click', () => view.choose(data.hook));
    const name = el('span', 'funnel-step-name');
    name.append(el('strong', '', data.name), ...(data.detail ? [el('span', 'funnel-step-detail', data.detail)] : []));
    const note = el('span', 'funnel-step-note');
    note.append(el('span', '', data.note), ...(data.extra ? [el('span', '', data.extra)] : []));
    anchor.append(icon(data.icon), name, note);
    entry.append(anchor);
    return entry;
}

/** "Aufhänger hinzufügen" and the way to the sources, below the hooks. */
function tools(funnel, rows, view) {
    const box = el('div', 'funnel-group-tools');
    const add = button('Aufhänger hinzufügen', 'button button-quiet', view.add);
    add.disabled = rows.length >= MAX_HOOKS;
    const sources = link('Quellen und Links', `#funnels/${funnel.id}/sources`, 'funnel-quiet-link');
    if (view.selected === 'sources') sources.setAttribute('aria-current', 'true');
    box.append(add, sources);
    return box;
}

function card(funnel, group, index, view) {
    const box = el('section', 'funnel-group');
    const list = el('ul', 'funnel-steps');
    list.append(...group.rows.map(data => item(funnel, data, group.rows, view)));
    box.append(el('h3', '', group.title), list, ...(index === 0 ? [tools(funnel, group.rows, view)] : []));
    return box;
}

/** `view`: source, selected step, chosen hook and the actions choose(id) and add(). */
export function renderGroups(root, funnel, view) {
    root.replaceChildren(...groups(funnel, view.source).map((group, index) => card(funnel, group, index, view)));
}

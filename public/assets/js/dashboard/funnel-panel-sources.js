/** Panel of the sources: numbers, add, change, remove and tracing one of them through the chain. */
import { button, el, field, number } from './funnel-dom.js';
import { MAX_SOURCES, addSource, ofType, removeStep } from './funnel-model.js';
import { wayLines } from './funnel-targets.js';

const KINDS = [['link', 'Kampagnenlink'], ['page', 'Seite oder Blogbeitrag']];
const TARGETS = { link: 'Wert von utm_source im Link, z. B. linkedin', page: 'Pfad der Seite, z. B. /blog/mein-beitrag' };

/** All sources of the funnel. */
export function sourcesPanel(ctx) {
    const sources = ofType(ctx.funnel, 'source');
    const list = el('ul', 'funnel-items');
    list.append(...sources.map(node => item(ctx, node)));
    const add = button('Quelle hinzufügen', 'button button-secondary', () => ctx.edit(() => addSource(ctx.funnel), true));
    add.disabled = sources.length > MAX_SOURCES;
    return [el('p', 'general-hint', 'Besucher zählen zu einer Quelle, wenn ihr Link oder ihre Einstiegsseite passt. Gezählt wird ohne Cookies.'), list, add, ...wayLines(ctx.funnel, 'in').map(text => el('p', 'general-hint', text))];
}

function item(ctx, node) {
    const entry = el('li', 'funnel-item');
    const visitors = ctx.funnel.stats?.[node.id]?.[node.id] ?? 0;
    const traced = ctx.source === node.id;
    const trace = button(traced ? 'Nachverfolgen beenden' : 'Nachverfolgen', 'button button-quiet', () => ctx.trace(traced ? '' : node.id));
    trace.setAttribute('aria-pressed', String(traced));
    const head = el('div', 'funnel-item-head');
    head.append(el('strong', '', node.title), el('span', 'general-hint', `${number(visitors)} Besucher`));
    entry.append(head, trace);
    if (node.id !== 'other') entry.append(settings(ctx, node));
    return entry;
}

function settings(ctx, node) {
    const box = el('details', 'funnel-details');
    const errors = key => ctx.errors[`${node.id}.${key}`];
    box.open = !node.settings.target || ['title', 'kind', 'target'].some(errors);
    const change = (key, value) => ctx.edit(() => {
        if (key === 'title') node.title = value;
        else node.settings = { ...node.settings, [key]: value };
    }, key === 'kind');
    const input = (key, label, options) => field(`funnel-field-${node.id}-${key}`, label,
        { ...options, error: errors(key), change: value => change(key, value) });
    box.append(el('summary', 'button button-secondary', 'Bearbeiten'),
        input('title', 'Name der Quelle', { value: node.title }),
        input('kind', 'Art', { kind: 'select', choices: KINDS, value: node.settings.kind }),
        input('target', TARGETS[node.settings.kind] ?? TARGETS.link, { value: node.settings.target }),
        button('Quelle entfernen', 'button button-secondary', () => ctx.edit(() => {
            removeStep(ctx.funnel, node.id);
            if (ctx.source === node.id) ctx.trace('');
        }, true)));
    return box;
}

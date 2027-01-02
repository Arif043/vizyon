/** The tabs "Standard" and one per variant, operable with mouse, arrow keys, Home and End. */
import { button, el } from './funnel-dom.js';

const MOVES = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };

/** The tab to open for a key, or -1 when the key is not meant for the tabs. */
export function tabTarget(key, index, count) {
    if (key === 'Home') return 0;
    if (key === 'End') return count - 1;
    return key in MOVES ? (index + MOVES[key] + count) % count : -1;
}

/** `select(id)` opens a variant; `add` creates one and is left out where none can be created. */
export function variantTabs(hooks, selected, { select, add = null }) {
    const list = el('div', 'funnel-variant-list');
    list.setAttribute('role', 'tablist');
    list.setAttribute('aria-label', 'Varianten der Seite');
    list.append(...hooks.map((hook, index) => tab(hooks, index, hook.id === selected, select)));
    const bar = el('div', 'funnel-variant-bar');
    bar.append(list, ...(add ? [button('Variante hinzufügen', 'button button-secondary', add)] : []));
    return bar;
}

function tab(hooks, index, active, select) {
    const hook = hooks[index];
    const node = button(index ? hook.name : 'Standard', 'funnel-variant-tab', () => select(hook.id));
    node.id = `funnel-tab-${hook.id}`;
    node.tabIndex = active ? 0 : -1;
    node.setAttribute('role', 'tab');
    node.setAttribute('aria-selected', String(active));
    node.setAttribute('aria-controls', 'funnel-variant-panel');
    node.addEventListener('keydown', event => {
        const next = tabTarget(event.key, index, hooks.length);
        if (next < 0) return;
        event.preventDefault();
        select(hooks[next].id);
    });
    return node;
}

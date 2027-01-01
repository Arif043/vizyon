/** A tiny DOM and two example offers shared by the download UI tests. */
/** A tiny DOM: enough for text-only widgets that keep references to the nodes they build. */
export function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, dataset: {}, hidden: false, value: '', checked: false, textContent: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, getAttribute(key) { return this.attributes[key] ?? null; },
        focus() { this.focused = true; }, closest() { return null; } };
}
globalThis.document = { createElement: element };
globalThis.history = { pushState(a, b, hash) { location.hash = hash; }, replaceState(a, b, hash) { location.hash = hash; } };
globalThis.location = { hash: '' };

export function root(prefix, data = {}) {
    const nodes = {}; const node = element('section'); Object.assign(node.dataset, data);
    node.querySelector = selector => { const key = /"([^"]+)"|#(.+)$/.exec(selector); const name = key ? key[1] ?? key[2] : selector; const found = nodes[name] ??= element();
        found.querySelector ??= node.querySelector; found.querySelectorAll ??= () => []; return found; };
    return { node, nodes, get: name => node.querySelector(`[data-${prefix}="${name}"]`) };
}
export const find = (tree, test) => { if (test(tree)) return tree; for (const child of tree.children || []) { const hit = find(child, test); if (hit) return hit; } return null; };
export const gated = { id: 'a'.repeat(32), title: 'Checkliste', description: 'Eine Seite.', requiresEmail: true, consentText: 'Hinweis', newsletterText: 'Newsletter?', file: { name: 'liste.pdf', size: 1258291 } };
export const free = { ...gated, id: 'b'.repeat(32), title: 'Preise', requiresEmail: false, newsletterText: '', file: { name: 'preise.txt', size: 12 } };

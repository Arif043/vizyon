import { readFile } from 'node:fs/promises';

const base = new URL('../../../public/assets/js/dashboard/', import.meta.url);
const encode = text => `data:text/javascript;base64,${Buffer.from(text).toString('base64')}`;
let source = await readFile(new URL('content.js', base), 'utf8');
for (const file of ['content-form.js', 'content-view.js', 'content-seo-dialog.js']) {
    source = source.replace(`'./${file}'`, JSON.stringify(encode(await readFile(new URL(file, base), 'utf8'))));
}
export const { ContentBrowser, contentKey, contentRoute } = await import(encode(source));

export function fixture(request) {
    const nodes = {};
    function node() {
        const item = { children: [], attributes: {}, events: {}, dataset: {}, hidden: true, value: '',
            append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
            addEventListener(key, callback) { this.events[key] = callback; },
            setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
            getAttribute(key) { return this[key] ?? this.attributes[key]; },
            showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
            focus() { this.focused = true; } };
        Object.defineProperty(item, 'id', { get() { return this._id; }, set(value) { this._id = value; nodes[value] = this; } });
        return item;
    }
    const root = node(); root.querySelector = selector => nodes[selector.slice(1)] ??= node();
    globalThis.document = { createElement: node };
    globalThis.location = { hash: '#content' };
    globalThis.window = { confirm: () => true };
    globalThis.history = { pushState(a, b, hash) { location.hash = hash; }, replaceState(a, b, hash) { location.hash = hash; } };
    const api = { contentLocale: 'de-DE', request };
    return { browser: new ContentBrowser(root, api), nodes, api };
}
export const definition = { type: 'text', label: 'Titel', order: 0 };
export const detail = (key = 'home') => ({ key, label: key, path: '/', locale: 'de-DE', values: { title: '', seo: {}, version: 0 },
    titleDefinition: definition, seoFields: {}, sections: [], canEdit: true, schemaHash: 'hash', defaultTitle: 'Default' });

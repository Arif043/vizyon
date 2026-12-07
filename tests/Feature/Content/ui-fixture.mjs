import { FakeQuill } from './FakeQuill.mjs';
import { dialogs } from '../../../public/assets/js/dashboard/action-dialog.js';
export { ContentBrowser, contentKey, contentRoute } from '../../../public/assets/js/dashboard/content.js';
import { ContentBrowser } from '../../../public/assets/js/dashboard/content.js';
import { loading } from '../../../public/assets/js/dashboard/loading-notice.js';
export { ElementForm } from '../../../public/assets/js/dashboard/element-form.js';
export { elementError, linkError, elementState } from '../../../public/assets/js/dashboard/element-core.js';

export function fixture(request) {
    const nodes = {};
    function node() {
        const item = { children: [], attributes: {}, events: {}, dataset: {}, hidden: true, value: '',
            append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
            addEventListener(key, callback) { this.events[key] = callback; },
            setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
            getAttribute(key) { return this[key] ?? this.attributes[key]; },
            querySelectorAll() { return []; },
            showModal() { this.open = true; }, close() { this.open = false; this.events.close?.(); },
            focus() { this.focused = true; } };
        Object.defineProperty(item, 'id', { get() { return this._id; }, set(value) { this._id = value; nodes[value] = this; } });
        return item;
    }
    const root = node(); root.querySelector = selector => nodes[selector.slice(1)] ??= node();
    globalThis.document = { createElement: tag => { const item = node(); item.tagName = tag.toUpperCase(); return item; } };
    globalThis.document.createElementNS = (namespace, tag) => globalThis.document.createElement(tag);
    globalThis.location = { hash: '#content' };
    globalThis.window = {};
    dialogs.confirm = () => true;
    globalThis.Quill = FakeQuill;
    globalThis.history = { pushState(a, b, hash) { location.hash = hash; }, replaceState(a, b, hash) { location.hash = hash; } };
    const api = { contentLocale: 'de-DE', request };
    ContentBrowser.loadingDelay = 0; loading.delay = 0;
    return { browser: new ContentBrowser(root, api), nodes, api, root };
}
export const definition = { type: 'text', label: 'Titel', order: 0 };
export const detail = (key = 'home') => ({ key, label: key, path: '/', locale: 'de-DE', values: { title: '', seo: {}, version: 0 },
    titleDefinition: definition, seoFields: {}, sections: [], canEdit: true, schemaHash: 'hash', defaultTitle: 'Default' });

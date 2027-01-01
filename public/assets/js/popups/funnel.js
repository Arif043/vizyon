/** The form of a funnel inside a popup, chosen with a download field as "<funnel>" or "<funnel>:<hook>". */
import { PublicFunnels } from '../funnels/public.js';

const node = (tag, name, text = '') => {
    const element = document.createElement(tag);
    if (name) element.setAttribute('data-funnel-part', name);
    element.textContent = text;
    return element;
};

/** The styles of the funnel forms, once per page. */
function styles() {
    if (document.querySelector('link[href$="/css/funnels.css"]')) return;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = new URL('../../css/funnels.css', import.meta.url).href;
    document.head.append(link);
}

/** Puts the same block as templates/website/funnels.php into `host` and loads the funnel. */
export function popupFunnel(host, value, basePath, Funnels = PublicFunnels) {
    const [funnel, hook] = String(value).split(':');
    if (!/^[a-f0-9]{32}$/.test(funnel)) return null;
    styles();
    host.className = 'funnels';
    Object.assign(host.dataset, { funnel, basePath, locale: document.documentElement.lang || 'de-DE', ...(hook ? { hook } : {}) });
    const error = node('div', 'error');
    error.setAttribute('role', 'alert');
    error.tabIndex = -1;
    error.hidden = true;
    const retry = node('button', 'retry', 'Erneut versuchen');
    retry.type = 'button';
    retry.className = 'button button-secondary';
    error.append(node('p', 'error-message'), retry);
    const list = node('ul', 'list');
    list.className = 'funnels-list';
    const empty = node('p', 'empty', 'Dieses Angebot ist gerade nicht verfügbar.');
    empty.hidden = true;
    host.append(node('p', 'loading', 'Wird geladen …'), error, empty, list);
    const block = new Funnels(host);
    block.load();
    return block;
}

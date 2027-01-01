/** The form of a download or newsletter sign-up inside a popup, chosen with a download field as "<offer>" or "<offer>:<hook>". */
import { PublicDownloads } from '../downloads/public.js';

const node = (tag, name, text = '') => {
    const element = document.createElement(tag);
    if (name) element.setAttribute('data-download', name);
    element.textContent = text;
    return element;
};

/** The styles of the download forms, once per page. */
function styles() {
    if (document.querySelector('link[href$="/css/downloads.css"]')) return;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = new URL('../../css/downloads.css', import.meta.url).href;
    document.head.append(link);
}

/** Puts the same block as templates/website/downloads.php into `host` and loads the offer. */
export function popupDownload(host, value, basePath, Downloads = PublicDownloads) {
    const [offer, hook] = String(value).split(':');
    if (!/^[a-f0-9]{32}$/.test(offer)) return null;
    styles();
    host.className = 'download-offers';
    Object.assign(host.dataset, { offer, basePath, locale: document.documentElement.lang || 'de-DE', ...(hook ? { hook } : {}) });
    const error = node('div', 'error');
    error.setAttribute('role', 'alert');
    error.tabIndex = -1;
    error.hidden = true;
    const retry = node('button', 'retry', 'Erneut versuchen');
    retry.type = 'button';
    retry.className = 'button button-secondary';
    error.append(node('p', 'error-message'), retry);
    const list = node('ul', 'list');
    list.className = 'download-offers-list';
    const empty = node('p', 'empty', 'Dieses Angebot ist gerade nicht verfügbar.');
    empty.hidden = true;
    host.append(node('p', 'loading', 'Wird geladen …'), error, empty, list);
    const downloads = new Downloads(host);
    downloads.load();
    return downloads;
}

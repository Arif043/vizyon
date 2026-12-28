import { node } from './view.js';

/**
 * Funnel signals of the download widget. Nothing is stored in the browser and no visitor identity is sent: a form
 * view is an anonymous count, the origin is read from the address of the current page and travels with the request.
 */

/** Where the visitor came from: campaign parameters of this page, else the referring website, and the page itself. */
export function origin(variant = '', place = globalThis.location, referrer = globalThis.document?.referrer || '') {
    const query = new URLSearchParams(place?.search || ''); let source = (query.get('utm_source') || '').trim().toLowerCase();
    if (!source && referrer) {
        try { const host = new URL(referrer).hostname.replace(/^www\./, ''); if (host && host !== (place?.hostname || '').replace(/^www\./, '')) source = host; } catch { /* no usable referrer */ }
    }
    return { source: source.slice(0, 60), campaign: (query.get('utm_campaign') || '').trim().slice(0, 80), entryPath: (place?.pathname || '').slice(0, 200), variant: variant === 'a' || variant === 'b' ? variant : '' };
}

/** Sends a count to the API without waiting; a lost signal never disturbs the visitor. */
export function sendSignal(url, body = {}) {
    try {
        fetch(url, { method: 'POST', keepalive: true, credentials: 'omit', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).catch(() => {});
    } catch { /* counting is optional */ }
}

/** Calls `seen` once when the element is on screen; without IntersectionObserver right away. */
export function whenSeen(element, seen) {
    if (typeof IntersectionObserver === 'undefined') { seen(); return; }
    const observer = new IntersectionObserver(entries => { if (entries.some(entry => entry.isIntersecting)) { observer.disconnect(); seen(); } }, { threshold: 0.5 });
    observer.observe(element);
}

/** The offer after the download: heading, text and one button to the next step; site paths get the base path. `onClick` runs before the visitor leaves. */
export function nextStepBlock(step, onClick = null, heading = 'h3', basePath = '') {
    const block = node('aside', '', 'download-next-step'); block.setAttribute('aria-label', 'Nächster Schritt');
    block.append(node(heading, step.heading));
    if (step.text) block.append(node('p', step.text));
    const link = node('a', step.label, 'button button-primary'); link.href = step.url.startsWith('/') ? basePath + step.url : step.url;
    if (onClick) link.addEventListener('click', () => onClick());
    block.append(link); return block;
}

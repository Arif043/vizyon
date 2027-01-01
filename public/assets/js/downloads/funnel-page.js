import { origin, sendSignal } from './funnel.js';

/** The way on keeps the campaign parameters of the bridge page's address. */
export function forward(link, search = globalThis.location?.search ?? '') {
    const kept = [...new URLSearchParams(search)].filter(([key]) => key.startsWith('utm_'));
    if (kept.length) link.setAttribute('href', `${link.getAttribute('href')}&${new URLSearchParams(kept)}`);
}

/** Counts the view of a funnel page once and the first click on the offer, or on a bridge page the way on. */
export function countFunnelPage(root, signal = sendSignal) {
    const base = `${root.dataset.basePath || ''}/api/v1/downloads/${root.dataset.offer}`;
    const hook = root.dataset.hook || '';
    signal(`${base}/views`, { ...origin(hook), step: root.dataset.funnelPage });
    const next = root.querySelector('[data-funnel-next]');
    if (next) {
        forward(next);
        let left = false;
        next.addEventListener('click', () => {
            if (!left && root.dataset.funnelPage === 'bridge') signal(`${base}/views`, { ...origin(hook), step: 'bridge-click' });
            left = true;
        });
    }
    let counted = false;
    root.querySelector('[data-funnel-offer]')?.addEventListener('click', () => {
        if (!counted) signal(`${base}/welcome`, origin());
        counted = true;
    });
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    document.querySelectorAll('[data-funnel-page]').forEach(root => countFunnelPage(root));
}

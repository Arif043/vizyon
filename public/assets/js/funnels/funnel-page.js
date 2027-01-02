import { origin, sendSignal } from './funnel.js';

/** Counts the view of a funnel page once and the first click on the offer. */
export function countFunnelPage(root, signal = sendSignal) {
    const base = `${root.dataset.basePath || ''}/api/v1/funnels/${root.dataset.funnel}`;
    const hook = root.dataset.hook || '';
    signal(`${base}/views`, { ...origin(hook), step: root.dataset.funnelPage });
    let counted = false;
    root.querySelector('[data-funnel-offer]')?.addEventListener('click', () => {
        if (!counted) signal(`${base}/welcome`, origin());
        counted = true;
    });
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    document.querySelectorAll('[data-funnel-page]').forEach(root => countFunnelPage(root));
}

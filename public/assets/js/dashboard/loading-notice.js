/**
 * Shared timing for area loads, matching Inhalt: fast loads swap views without a notice,
 * only a load slower than `loading.delay` milliseconds shows its "… wird geladen" notice.
 */
export const loading = { delay: 300 };

const timers = new WeakMap();

/** Shows a loading notice at once when `immediate` (saving), otherwise only after the delay. */
export function showLoading(notice, immediate = false) {
    clearTimeout(timers.get(notice));
    if (immediate || !loading.delay) { notice.hidden = false; return; }
    timers.set(notice, setTimeout(() => { notice.hidden = false; }, loading.delay));
}

/** Hides a loading notice and cancels one that is still waiting to appear. */
export function hideLoading(notice) {
    clearTimeout(timers.get(notice)); timers.delete(notice);
    notice.hidden = true;
}

/**
 * Keeps the previous area on screen while `pending` loads the next one, then calls `show`;
 * a slow load shows the area after the delay with its loading notice. `current` drops stale reveals.
 */
export function revealWhenReady(pending, show, current = () => true) {
    let shown = false;
    const reveal = () => { if (!shown && current()) { shown = true; show(); } };
    const timer = loading.delay ? setTimeout(reveal, loading.delay) : null;
    if (!timer) return reveal();
    Promise.resolve(pending).catch(() => {}).finally(() => { clearTimeout(timer); reveal(); });
}

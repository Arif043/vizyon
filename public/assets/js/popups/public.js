import { popupElements } from './elements.js';

/** Optional first-party popup delivery with native modal focus and bounded live windows. */
export class WebsitePopups {
    constructor(root) {
        this.root = root; this.get = name => root.querySelector(`[data-popup-${name}]`); this.dialog = this.get('dialog'); this.generation = 0;
        this.get('close').addEventListener('click', () => this.close());
        this.dialog.addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('retry').addEventListener('click', () => this.load());
        this.get('dismiss').addEventListener('click', () => { this.get('error').hidden = true; });
        this.visibility = () => { if (!document.hidden && this.popup) { if (this.expired()) this.close(); else this.open(); } };
        document.addEventListener('visibilitychange', this.visibility);
        window.addEventListener('pagehide', () => this.destroy(), { once: true });
    }
    state(name) {
        for (const key of ['loading', 'error', 'empty']) this.get(key).hidden = name !== key;
        this.root.setAttribute('aria-busy', String(name === 'loading'));
    }
    async load() {
        this.close(); const generation = ++this.generation; this.state('loading');
        this.controller?.abort(); this.controller = new AbortController(); const controller = this.controller; const timeout = setTimeout(() => controller.abort(), 12000);
        try {
            const body = await this.delivery(controller.signal);
            if (generation !== this.generation) return;
            if (!body.data || !Object.hasOwn(body.data, 'popup') || !Number.isFinite(body.data.serverTime)) throw new Error('delivery');
            this.offset = body.data.serverTime * 1000 - Date.now(); this.popup = body.data.popup;
            if (!this.popup) return this.state('empty');
            this.showAt = Date.now() + this.popup.delay * 1000; this.state('success');
            this.root.querySelector('#website-popup-title').textContent = this.popup.label;
            this.get('content').replaceChildren(); popupElements(this.get('content'), this.popup.definitions, this.popup.elements, this.popup.media, this.root.dataset.basePath || '');
            this.timer = setTimeout(() => this.open(), this.popup.delay * 1000);
            this.expiry = setInterval(() => { if (this.expired()) this.close(); }, 1000);
        } catch { if (generation === this.generation) { this.close(); this.state('error'); } }
        finally { clearTimeout(timeout); }
    }
    /** Live delivery, or the unsaved campaign of an authenticated CMS preview embedded in the page. */
    async delivery(signal) {
        if (this.root.dataset.preview) return { data: { popup: JSON.parse(this.root.dataset.preview), serverTime: Math.floor(Date.now() / 1000) } };
        const response = await fetch(this.root.dataset.endpoint, { credentials: 'omit', cache: 'no-store', signal, headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('delivery');
        return response.json();
    }
    expired() { return this.popup?.endsAt && Date.parse(this.popup.endsAt) <= Date.now() + this.offset; }
    open() {
        if (!this.popup || this.dialog.open || document.hidden || Date.now() < this.showAt) return;
        if (this.expired()) return this.close();
        if (document.querySelector('dialog[open]')) { clearTimeout(this.timer); this.timer = setTimeout(() => this.open(), 500); return; }
        this.trigger = document.activeElement; this.dialog.showModal(); this.get('close').focus();
    }
    close() {
        clearTimeout(this.timer); clearInterval(this.expiry); this.popup = null;
        for (const video of this.get('content').querySelectorAll('video')) video.pause();
        if (this.dialog.open) { this.dialog.close(); if (this.trigger?.isConnected) this.trigger.focus(); }
    }
    destroy() { ++this.generation; this.controller?.abort(); this.close(); document.removeEventListener('visibilitychange', this.visibility); }
}

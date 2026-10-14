/** Reuses native modal semantics and keeps the existing AJAX feedback inside the active editor. */
export class ContentSeoDialog {
    constructor(root) {
        this.root = root; this.busy = false;
        this.get('seo-open').addEventListener('click', () => this.open());
        this.get('seo-close').addEventListener('click', () => this.close());
        this.get('seo-dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('seo-dialog').addEventListener('close', () => this.restore());
    }
    get(id) { return this.root.querySelector(`#content-${id}`); }
    feedback(host) {
        for (const id of ['loading', 'error', 'success']) host.append(this.get(id));
    }
    open() {
        if (this.get('seo-dialog').open) return;
        this.feedback(this.get('seo-status'));
        this.get('seo-dialog').showModal(); this.get('seo-close').focus();
    }
    close(force = false) {
        if (this.busy && !force) return;
        if (this.get('seo-dialog').open) { this.get('seo-dialog').close(); this.get('seo-open').focus(); }
        this.restore();
    }
    restore() { this.feedback(this.get('status')); }
    setBusy(busy) { this.busy = busy; this.get('seo-close').disabled = busy; }
    reveal(path) { if (path.startsWith('seo.')) this.open(); else this.close(true); }
}

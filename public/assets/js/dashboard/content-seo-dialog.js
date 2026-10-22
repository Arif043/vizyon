/** Shares modal behavior between the compact title and SEO settings rows. */
export class ContentSeoDialog {
    constructor(root) {
        this.root = root; this.busy = false;
        for (const kind of ['title', 'seo']) {
            this.get(`${kind}-open`).addEventListener('click', () => this.open(kind));
            this.get(`${kind}-close`).addEventListener('click', () => this.close());
            this.get(`${kind}-dialog`).addEventListener('cancel', event => { event.preventDefault(); this.close(); });
            this.get(`${kind}-dialog`).addEventListener('close', () => this.restore());
        }
    }
    get(id) { return this.root.querySelector(`#content-${id}`); }
    feedback(host) {
        for (const id of ['loading', 'error', 'success']) host.append(this.get(id));
    }
    open(kind = 'seo') {
        if (this.get(`${kind}-dialog`).open) return;
        this.close(true);
        this.feedback(this.get(`${kind}-status`));
        this.get(`${kind}-dialog`).showModal(); this.get(`${kind}-dialog-title`).focus();
    }
    close(force = false) {
        if (this.busy && !force) return;
        for (const kind of ['title', 'seo']) {
            if (this.get(`${kind}-dialog`).open) { this.get(`${kind}-dialog`).close(); this.get(`${kind}-open`).focus(); }
        }
        this.restore();
    }
    restore() {
        if (!['title', 'seo'].some(kind => this.get(`${kind}-dialog`).open)) this.feedback(this.get('status'));
    }
    setBusy(busy) {
        this.busy = busy;
        for (const kind of ['title', 'seo']) this.get(`${kind}-close`).disabled = busy;
    }
    reveal(path) { this.open(path.startsWith('seo.') ? 'seo' : 'title'); }
}

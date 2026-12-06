import { present, guardPageLink, pageChrome } from './settings-pager.js';

const kinds = ['title', 'seo', 'visibility'];

/**
 * Shares page behavior between the visibility, title and SEO rows of a content page: each opens as a
 * pushed page with its own URL (`#content/<page>/visibility|title|seo`) and pops back to the page.
 */
export class ContentSeoDialog {
    constructor(root, pageKey = () => '') {
        this.root = root; this.busy = false; this.pageKey = pageKey; this.backs = [];
        for (const kind of kinds) {
            guardPageLink(this.get(`${kind}-open`));
            this.get(`${kind}-open`).addEventListener('click', () => this.open(kind));
            this.get(`${kind}-close`).addEventListener('click', () => this.close());
            this.get(`${kind}-dialog`).addEventListener('cancel', event => { event.preventDefault(); this.close(); });
            this.get(`${kind}-dialog`).addEventListener('close', () => this.restore());
            this.backs.push(pageChrome(this.get(`${kind}-dialog`), 'Seite', () => this.close()));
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
        for (const back of this.backs) back?.lastElementChild && (back.lastElementChild.textContent = this.get('title').textContent || 'Seite');
        present(this.get(`${kind}-dialog`)); this.get(`${kind}-dialog-title`).focus();
        this.get('detail').dataset.paged = kind;
        const key = this.pageKey();
        if (key && location.hash !== `#content/${key}/${kind}`) history.pushState(null, '', `#content/${key}/${kind}`);
        window.scrollTo?.({ top: 0 });
    }
    close(force = false) {
        if (this.busy && !force) return;
        let popped = false;
        for (const kind of kinds) {
            if (!this.get(`${kind}-dialog`).open) continue;
            popped = true;
            this.get(`${kind}-dialog`).close(); delete this.get('detail').dataset.paged; this.get(`${kind}-open`).focus();
            const key = this.pageKey();
            if (key && location.hash === `#content/${key}/${kind}`) history.replaceState(null, '', `#content/${key}`);
        }
        this.restore();
        if (popped && !force) this.slideBack();
    }
    /** Lets the page slide back in from the left, mirroring the pushed page that came in from the right. */
    slideBack() {
        const detail = this.get('detail');
        detail.removeAttribute?.('data-push'); void detail.offsetWidth; detail.setAttribute?.('data-push', 'back');
    }
    restore() {
        if (kinds.some(kind => this.get(`${kind}-dialog`).open)) return;
        delete this.get('detail').dataset.paged;
        this.feedback(this.get('status'));
    }
    /** Opens or closes the page a deep link or history step asks for. */
    sync(kind = '') {
        if (kinds.includes(kind) && !this.get(`${kind}-open`).hidden) this.open(kind);
        else this.close();
    }
    setBusy(busy) {
        this.busy = busy;
        for (const kind of kinds) this.get(`${kind}-close`).disabled = busy;
    }
    reveal(path) { this.open(path.startsWith('seo.') ? 'seo' : 'title'); }
}

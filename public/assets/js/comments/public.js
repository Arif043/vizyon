import { AuthApi } from '../auth/api.js';
import { commentItem } from './view.js';

/** Optional visitor UI; no CMS membership or visitor credentials are requested. */
export class PublicComments {
    constructor(root, api = new AuthApi(root.dataset.basePath || '')) {
        this.root = root; this.api = api; this.offset = 0; this.requestId = this.identity();
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.submit(); });
        this.get('retry').addEventListener('click', () => this.retry?.());
        for (const [name, delta] of [['previous', -50], ['next', 50]]) this.get(name).addEventListener('click', () => {
            this.offset = Math.max(0, this.offset + delta); this.load();
        });
    }
    get(name) { return this.root.querySelector(`[data-comment="${name}"]`); }
    identity() { return crypto.randomUUID().replaceAll('-', ''); }
    async load() {
        if (this.busy) return;
        this.begin('Kommentare werden geladen …'); this.retry = () => this.load();
        try {
            const data = await this.api.request(this.root.dataset.url + `&offset=${this.offset}`);
            this.enabled = data.enabled;
            this.get('help').textContent = data.moderationRequired === false
                ? 'Dein Name und Kommentar werden direkt öffentlich angezeigt. Bitte keine vertraulichen Angaben eintragen.'
                : 'Dein Name und Kommentar werden nach redaktioneller Freigabe öffentlich angezeigt. Bitte keine vertraulichen Angaben eintragen.';
            this.get('disabled').hidden = data.enabled; this.get('form').hidden = !data.enabled;
            this.get('empty').hidden = !data.enabled || data.comments.length !== 0;
            this.get('count').textContent = data.enabled ? `${data.total} freigegebene Kommentare` : '';
            this.get('previous').hidden = !data.enabled || this.offset === 0;
            this.get('next').hidden = !data.enabled || this.offset + data.limit >= data.total;
            this.get('list').replaceChildren(...data.comments.map(comment => commentItem(comment).item));
        } catch (error) { this.error(error); }
        finally { this.finish(); }
    }
    async submit() {
        if (this.busy || !this.enabled) return;
        const payload = { authorName: this.get('authorName').value.trim(), body: this.get('body').value.trim(), requestId: this.requestId };
        const fields = {};
        if ([...payload.authorName].length < 2 || [...payload.authorName].length > 100) fields.authorName = 'Bitte einen Namen mit 2 bis 100 Zeichen eingeben.';
        if (!payload.body || [...payload.body].length > 5000) fields.body = 'Bitte einen Kommentar mit 1 bis 5.000 Zeichen eingeben.';
        if (Object.keys(fields).length) { this.error(Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { fields })); return; }
        this.begin('Kommentar wird gesendet …'); this.retry = () => this.submit();
        try {
            // The session and its CSRF token are requested only now, so reading comments stays cookie-free.
            if (!this.api.csrfToken) await this.api.request(this.root.dataset.url.replace('/comments?', '/comments/token?'));
            const receipt = await this.api.request(this.root.dataset.url, payload);
            this.get('body').value = ''; this.requestId = this.identity(); this.fields();
            if (receipt.published) { this.busy = false; this.offset = 0; await this.load(); }
            this.get('success').textContent = receipt.published ? 'Danke! Dein Kommentar wurde veröffentlicht.' : 'Danke! Dein Kommentar wartet auf Freigabe.';
            this.get('success').hidden = false;
        } catch (error) {
            if (error.code === 'invalid_csrf_token') this.api.csrfToken = '';
            if (error.code === 'comment_request_conflict') this.requestId = this.identity();
            this.error(error);
        } finally { this.finish(); }
    }
    begin(message) {
        this.busy = true; this.get('loading').textContent = message; this.get('loading').hidden = false;
        this.get('error').hidden = this.get('success').hidden = true; this.fields();
        this.root.setAttribute('aria-busy', 'true'); this.access();
    }
    finish() {
        this.busy = false; this.get('loading').hidden = true;
        this.root.setAttribute('aria-busy', 'false'); this.access();
    }
    access() {
        this.get('fields').disabled = this.busy || !this.enabled;
        for (const button of this.root.querySelectorAll('button')) button.disabled = this.busy;
    }
    fields(errors = {}) {
        this.get('errors').replaceChildren();
        for (const name of ['authorName', 'body']) {
            const input = this.get(name); const error = this.get(`${name}-error`); const message = errors[name];
            error.textContent = message || ''; error.hidden = !message;
            if (message) {
                input.setAttribute('aria-invalid', 'true'); const item = document.createElement('li'); const link = document.createElement('a');
                link.href = `#comment-${name}`; link.textContent = message;
                link.addEventListener('click', event => { event.preventDefault(); input.focus(); }); item.append(link); this.get('errors').append(item);
            } else input.removeAttribute('aria-invalid');
        }
    }
    error(error) {
        this.get('success').hidden = true;
        this.get('error-message').textContent = error.message; this.fields(error.fields);
        this.get('error').hidden = false; this.get('error').focus();
    }
}

if (typeof document !== 'undefined') {
    for (const root of document.querySelectorAll('[data-public-comments]')) new PublicComments(root).load();
}

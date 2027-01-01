/** The area "E-Mails": list and editor of the reusable e-mails, system texts, sending and the newsletter service. */
import { dialogs } from './action-dialog.js';
import { EmailEditor } from './emails-editor.js';
import { SendingView } from './emails-sending.js';
import { renderList, renderService } from './emails-views.js';

const ROUTE = '/api/v1/admin/emails';

/** Which view a hash shows: list, system, sending, service or the editor of "new" or an id. */
export function emailRoute(hash) {
    const part = /^#emails\/([a-z0-9]+)/.exec(hash)?.[1] ?? '';
    if (['system', 'sending', 'service'].includes(part)) return { view: part, id: '' };
    return part === 'new' || /^[a-f0-9]{32}$/.test(part) ? { view: 'editor', id: part } : { view: 'list', id: '' };
}

export class Emails {
    #generation = 0;

    constructor(root, api, changed = () => {}) {
        this.root = root; this.api = api; this.changed = changed;
        this.data = null; this.hash = '#emails'; this.busy = false;
        this.editor = new EmailEditor(this);
        this.sending = new SendingView(this);
        this.get('retry').addEventListener('click', () => this.retry?.());
    }

    get(name) { return this.root.querySelector(`#emails-${name}`); }

    get dirty() { return this.editor.dirty; }

    /** Asks before unsaved changes are dropped. */
    async allowLeave() {
        if (this.busy || this.dirty && !await dialogs.confirm('Ungespeicherte Änderungen verwerfen?')) return false;
        this.editor.dirty = false;
        return true;
    }

    /** Loads the e-mails anew and shows the view of `hash`. */
    async load(hash = location.hash) {
        const generation = ++this.#generation;
        this.hash = hash.startsWith('#emails') ? hash : '#emails';
        this.editor.dirty = false;
        this.#hide();
        const data = await this.run(() => this.api.request(ROUTE), () => this.load(this.hash));
        if (data && generation === this.#generation) { this.data = data; this.show(this.hash); }
    }

    /** Shows a view of the loaded data. */
    async show(hash, focus = false) {
        if (hash === this.hash && this.dirty) return;
        if (this.dirty && !await this.allowLeave()) { history.replaceState(null, '', this.hash); return; }
        this.hash = hash;
        const { view, id } = emailRoute(hash);
        this.get('error').hidden = true;
        this.#hide();
        this.get(view).hidden = false;
        for (const tab of this.root.querySelectorAll('[data-emails-tab]')) {
            if (tab.dataset.emailsTab === (view === 'editor' ? 'list' : view)) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        }
        if (view === 'list') renderList(this.root, this.data.emails);
        if (view === 'service') renderService(this.get('service-body'), this.data.service);
        if (view === 'editor') this.editor.open(id);
        if (view === 'sending') this.sending.load();
        if (focus) this.get(`${view}-title`)?.focus();
    }

    /** Takes a fresh overview after a write; funnels read it anew. */
    stored(data) {
        this.data = { emails: data.emails, service: data.service };
        this.changed();
    }

    /** Runs a request with loading notice and an error with retry; returns null when it failed. */
    async run(operation, retry) {
        this.retry = retry;
        this.busy = true;
        this.get('error').hidden = true;
        this.get('loading').hidden = false;
        this.root.setAttribute('aria-busy', 'true');
        try {
            return await operation();
        } catch (error) {
            await this.fail(error);
            return null;
        } finally {
            this.busy = false;
            this.get('loading').hidden = true;
            this.root.setAttribute('aria-busy', 'false');
        }
    }

    async fail(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        this.get('error-message').textContent = error.message;
        this.get('error').hidden = false;
        this.get('retry').hidden = [403, 404, 409, 422].includes(error.status);
        this.get('error').focus();
    }

    #hide() {
        for (const view of ['list', 'editor', 'sending', 'service', 'system']) this.get(view).hidden = true;
    }

    suspend() { ++this.#generation; }

    reset() {
        ++this.#generation;
        this.data = null; this.busy = false; this.editor.dirty = false;
        this.#hide();
    }
}

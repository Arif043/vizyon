/** Editor of one reusable e-mail: save, preview, copy and delete. */
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

const FIELDS = ['subject', 'body', 'link', 'name'];
const ROUTE = '/api/v1/admin/emails';

/** "Verwendet in …" for one e-mail. */
export const usageText = used => (used?.length
    ? `Verwendet in: ${used.map(entry => `${entry.name}${entry.draft ? ' (Entwurf)' : ''}`).join(', ')}. Änderungen gelten überall dort.`
    : 'Wird noch nirgends verwendet.');

export class EmailEditor {
    #owner; #email = null;

    /** Whether the form holds unsaved changes. */
    dirty = false;

    constructor(owner) {
        this.#owner = owner;
        const form = owner.get('form');
        form.addEventListener('input', () => { this.dirty = true; owner.get('result').textContent = ''; });
        form.addEventListener('submit', event => { event.preventDefault(); this.save(); });
        owner.get('preview').addEventListener('click', () => this.preview());
        owner.get('duplicate').addEventListener('click', () => this.duplicate());
        owner.get('delete').addEventListener('click', () => this.remove());
    }

    #input(name) { return this.#owner.root.querySelector(`#email-${name}`); }

    #values() { return Object.fromEntries(FIELDS.map(name => [name, this.#input(name).value])); }

    /** Fills the form for an id or "new". */
    open(id) {
        const owner = this.#owner;
        this.#email = owner.data.emails.find(email => email.id === id) ?? null;
        const missing = id !== 'new' && !this.#email;
        owner.get('form').hidden = missing;
        owner.get('preview-box').hidden = true;
        owner.get('editor-title').textContent = missing ? 'E-Mail nicht gefunden' : this.#email?.name ?? 'Neue E-Mail';
        owner.get('usage').textContent = missing ? 'Diese E-Mail gibt es nicht mehr.' : this.#email ? usageText(this.#email.usedIn) : '';
        for (const name of FIELDS) this.#input(name).value = this.#email?.[name] ?? '';
        owner.get('duplicate').hidden = owner.get('delete').hidden = !this.#email;
        owner.get('delete').disabled = Boolean(this.#email?.usedIn.length);
        owner.get('result').textContent = '';
        this.#errors({});
        this.dirty = false;
    }

    #errors(fields) {
        for (const name of FIELDS) {
            const note = this.#owner.root.querySelector(`#email-${name}-error`);
            note.textContent = fields[name] ?? '';
            note.hidden = !fields[name];
            this.#input(name).toggleAttribute('aria-invalid', Boolean(fields[name]));
        }
    }

    /** One write; field errors land on their inputs, everything else in the area's error notice. */
    async #send(path, payload) {
        this.#errors({});
        return this.#owner.run(() => this.#owner.api.request(`${ROUTE}${path}`, payload).catch(error => {
            this.#errors(error.fields ?? {});
            throw error;
        }), null);
    }

    #go(data, id, message) {
        this.#owner.stored(data);
        this.dirty = false;
        const hash = id ? `#emails/${id}` : '#emails';
        history.replaceState(null, '', hash);
        this.#owner.show(hash, true);
        snackbar.show(message);
    }

    async save() {
        const email = this.#email;
        const data = await this.#send(email ? `/${email.id}` : '', { ...this.#values(), ...(email ? { version: email.version } : {}) });
        if (data) this.#go(data, data.id, 'E-Mail gespeichert.');
    }

    async preview() {
        const data = await this.#send('/preview', this.#values());
        if (!data) return;
        const owner = this.#owner;
        owner.get('preview-subject').textContent = `Betreff: ${data.subject}`;
        owner.get('preview-frame').srcdoc = data.html;
        owner.get('preview-box').hidden = false;
        owner.get('preview-box').focus();
    }

    async duplicate() {
        if (!await this.#owner.allowLeave()) return;
        const data = await this.#send(`/${this.#email.id}/duplicate`, {});
        if (data) this.#go(data, data.id, 'Kopie angelegt.');
    }

    async remove() {
        const email = this.#email;
        if (!await dialogs.confirm(`E-Mail „${email.name}“ löschen?`)) return;
        const data = await this.#send(`/${email.id}/delete`, { version: email.version });
        if (data) this.#go(data, '', 'E-Mail gelöscht.');
    }
}

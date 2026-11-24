import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { present } from './settings-pager.js';

/** Independent async form lifecycle, retaining drafts and accessible validation errors. */
export class SettingsSection {
    constructor(root, api, key, route) {
        this.root = root;
        this.api = api;
        this.key = key;
        this.route = route;
        this.busy = false;
        this.loaded = false;
        this.saving = false;
        this.admin = false;
        this.retry = () => this.load(true);
        this.get('open').addEventListener('click', () => this.open());
        this.get('close').addEventListener('click', () => this.close());
        this.get('dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('dialog').addEventListener('close', () => this.get('open').focus());
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('retry').addEventListener('click', async () => {
            if (!this.reloadConflict || await dialogs.confirm('Liste neu laden und ungespeicherte Änderungen verwerfen?')) this.retry();
        });
    }

    get(name) { return this.root.querySelector(`#${this.key}-${name}`); }

    async open() {
        present(this.get('dialog'));
        this.get('dialog-title').focus();
        await this.load();
    }

    close() {
        if (!this.saving) this.get('dialog').close();
    }

    setAccess(admin) {
        this.admin = admin;
        this.get('readonly').hidden = admin;
        this.get('save').hidden = !admin;
        this.get('save').disabled = this.busy || !admin || !this.loaded;
        this.get('fields').disabled = this.busy || !admin;
        this.get('close').disabled = this.saving;
    }

    clearErrors() {
        this.root.querySelectorAll('[data-field]').forEach(field => {
            field.removeAttribute('aria-invalid');
            const error = this.root.querySelector(`#${field.id}-error`);
            if (error) { error.hidden = true; error.textContent = ''; }
        });
        this.get('error-links').replaceChildren();
    }

    fieldErrors(fields = {}) {
        for (const [key, message] of Object.entries(fields)) {
            const field = [...this.root.querySelectorAll('[data-field]')].find(node => node.dataset.field === key);
            if (!field) continue;
            field.setAttribute('aria-invalid', 'true');
            const error = this.root.querySelector(`#${field.id}-error`);
            error.textContent = message;
            error.hidden = false;
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = `#${field.id}`;
            link.textContent = message;
            link.addEventListener('click', event => { event.preventDefault(); field.focus(); });
            item.append(link);
            this.get('error-links').append(item);
        }
    }

    async run(operation, retry, saving = false) {
        if (this.busy) return;
        this.retry = retry;
        this.begin(saving);
        try { await operation(); }
        catch (error) { await this.error(error); }
        finally {
            this.busy = false;
            this.saving = false;
            this.get('loading').hidden = true;
            this.get('dialog').setAttribute('aria-busy', 'false');
            this.setAccess(this.admin);
        }
    }

    begin(saving) {
        this.busy = true;
        this.saving = saving;
        this.reloadConflict = false;
        this.get('retry').textContent = 'Erneut versuchen';
        this.get('error').hidden = this.get('success').hidden = true;
        this.clearErrors();
        this.get('loading').textContent = saving ? 'Einstellungen werden gespeichert …' : 'Einstellungen werden geladen …';
        this.get('loading').hidden = false;
        this.get('dialog').setAttribute('aria-busy', 'true');
        this.setAccess(this.admin);
    }

    async error(error) {
        if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
        if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') this.admin = false;
        if (error.code === 'profiles_changed') {
            this.reloadConflict = true;
            this.retry = () => this.load(true);
            this.get('retry').textContent = 'Liste neu laden';
        }
        this.get('error-message').textContent = error.message;
        this.fieldErrors(error.fields);
        this.get('error').hidden = false;
        if (this.get('dialog').open) this.get('error').focus();
    }

    async load(force = false) {
        if (this.loaded && !force || this.busy) return;
        await this.run(async () => {
            this.render(await this.read());
            this.loaded = true;
            this.get('form').hidden = false;
        }, () => this.load(true));
    }

    async read() { return this.api.request('/api/v1/general'); }

    async save() {
        if (!this.admin || this.busy || !this.loaded || !this.get('form').reportValidity()) return;
        const payload = this.payload();
        await this.run(async () => {
            this.render(await this.api.request(this.route, payload));
            this.get('success').hidden = false;
            snackbar.show(this.successMessage ?? (this.key === 'social' ? 'Social-Media-Profile gespeichert.' : 'Sprache und Darstellung gespeichert.'), this.get('success'));
        }, () => this.save(), true);
    }
}

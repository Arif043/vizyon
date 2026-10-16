import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

/** Administrator token lifecycle with one-time secret display and no credential persistence. */
export class ApiTokens {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0; this.admin = false; this.busy = false; this.writing = false;
        root.addEventListener('click', event => {
            const button = event.target.closest('button[data-action="tokens"]');
            if (button) this.open(button.closest('form').dataset.userId, button);
        });
        this.get('close').addEventListener('click', () => this.close());
        this.get('dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('dialog').addEventListener('close', () => { this.clearSecret(); this.trigger?.focus(); });
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.create(); });
        this.get('form').addEventListener('input', () => this.clearErrors());
        this.get('retry').addEventListener('click', () => this.load());
        this.get('copy').addEventListener('click', () => this.copySecret());
    }
    get(key) { return this.root.querySelector(`#api-tokens-${key}`); }
    path() { return `/api/v1/admin/users/${this.userId}/tokens`; }
    setAccess(admin) { this.admin = admin; if (!admin) this.reset(); }
    clearSecret() {
        this.get('secret').value = ''; this.get('issued').hidden = true; this.copying = false;
        this.get('copy').disabled = true; this.get('copy').textContent = 'Token kopieren';
        this.get('copy-status').textContent = ''; this.get('copy-status').hidden = true;
    }
    async copySecret() {
        if (!this.admin || this.busy || this.copying || this.get('issued').hidden || !this.get('secret').value) return;
        const generation = this.generation;
        this.copying = true; this.get('copy').disabled = true; this.get('copy').textContent = 'Wird kopiert …';
        this.get('copy-status').hidden = true;
        try {
            await navigator.clipboard.writeText(this.get('secret').value);
            if (generation !== this.generation) return;
            this.get('copy-status').textContent = 'Token kopiert. Jetzt im Fremdsystem hinterlegen.';
        } catch {
            if (generation !== this.generation) return;
            this.get('secret').focus(); this.get('secret').select();
            this.get('copy-status').textContent = 'Kopieren nicht möglich. Der Token ist markiert – bitte manuell kopieren oder erneut versuchen.';
        } finally {
            if (generation === this.generation) {
                this.copying = false; this.get('copy').textContent = 'Token kopieren'; this.get('copy-status').hidden = false; this.controls(this.busy);
            }
        }
    }
    clearErrors() {
        for (const key of ['name', 'expiresAt']) { this.get(key).removeAttribute('aria-invalid'); this.get(`${key}-error`).hidden = true; }
    }
    reset() {
        ++this.generation; this.busy = this.writing = false; this.data = null; this.clearSecret();
        this.get('form').reset(); this.get('list').replaceChildren(); this.get('content').hidden = true;
        this.get('dialog').close(); this.controls(false);
    }
    close() {
        if (this.writing) return;
        ++this.generation; this.busy = false; this.clearSecret(); this.get('dialog').close(); this.controls(false);
    }
    async open(userId, trigger) {
        if (!this.admin || this.busy) return;
        this.trigger = trigger; this.userId = userId; this.data = null; this.clearSecret(); this.clearErrors();
        this.get('create-section').open = true;
        this.get('form').reset(); this.get('content').hidden = true; this.get('success').hidden = true;
        const now = Date.now(); const day = 86400000;
        this.get('expiresAt').value = new Date(now + 90 * day).toISOString().slice(0, 10);
        this.get('expiresAt').min = new Date(now).toISOString().slice(0, 10);
        this.get('expiresAt').max = new Date(now + 365 * day).toISOString().slice(0, 10);
        this.get('dialog').showModal(); this.get('close').focus(); await this.load();
    }
    controls(busy) {
        this.get('fields').disabled = busy || !this.admin;
        this.get('close').disabled = this.writing; this.get('retry').disabled = busy;
        this.get('copy').disabled = busy || this.copying || !this.get('secret').value;
        this.get('list').querySelectorAll('button').forEach(button => { button.disabled = busy; });
        this.get('loading').hidden = !busy; this.get('dialog').setAttribute('aria-busy', String(busy));
    }
    async run(operation, writing = false) {
        if (this.busy || !this.admin) return;
        const generation = ++this.generation;
        this.busy = true; this.writing = writing; this.clearErrors(); this.controls(true);
        this.get('retry').hidden = false;
        this.get('error').hidden = true; this.get('success').hidden = true;
        this.get('loading').textContent = writing ? 'API-Zugang wird gespeichert …' : 'API-Zugänge werden geladen …';
        try { await operation(() => generation === this.generation); }
        catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            if (generation !== this.generation) return;
            if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') {
                this.admin = false; this.clearSecret(); this.get('content').hidden = true; this.get('retry').hidden = true;
            }
            this.get('error-message').textContent = error.message;
            for (const key of ['name', 'expiresAt']) if (error.fields?.[key]) {
                this.get(key).setAttribute('aria-invalid', 'true'); this.get(`${key}-error`).textContent = error.fields[key]; this.get(`${key}-error`).hidden = false;
            }
            this.get('error').hidden = false; this.get('error').focus();
        } finally { if (generation === this.generation) { this.busy = this.writing = false; this.controls(false); } }
    }
    async load() {
        await this.run(async current => {
            const data = await this.api.request(this.path());
            if (current()) { this.data = data; this.render(); }
        });
    }
    render() {
        this.get('owner').textContent = `${this.data.user.fullName || this.data.user.username} · ${this.data.user.groupLabel}`;
        this.get('content').hidden = false; this.get('empty').hidden = this.data.tokens.length !== 0;
        this.get('list').replaceChildren();
        for (const token of this.data.tokens) {
            const item = document.createElement('li'); const name = document.createElement('p'); const metadata = document.createElement('p');
            name.textContent = token.name; metadata.className = 'general-hint api-token-metadata';
            const status = document.createElement('span'); status.className = 'api-token-status'; status.setAttribute('data-status', token.status);
            status.textContent = { active: 'Aktiv', revoked: 'Widerrufen', expired: 'Abgelaufen' }[token.status];
            const expiry = document.createElement('span'); const used = document.createElement('span');
            const date = value => new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(value));
            expiry.textContent = `Gültig bis ${date(token.expiresAt)} (UTC)`;
            used.textContent = `Zuletzt genutzt: ${token.lastUsedAt ? date(token.lastUsedAt) + ' (UTC)' : 'Noch nie'}`;
            metadata.append(status, expiry, used);
            item.append(name, metadata);
            if (token.status !== 'revoked') {
                const button = document.createElement('button'); button.type = 'button'; button.className = 'button button-secondary';
                button.textContent = 'Widerrufen'; button.setAttribute('aria-label', `API-Zugang ${token.name} widerrufen`);
                button.addEventListener('click', () => this.revoke(token)); item.append(button);
            }
            this.get('list').append(item);
        }
    }
    async create() {
        if (!this.admin || this.busy || !this.data || !this.get('form').reportValidity()) return;
        const payload = { name: this.get('name').value, expiresAt: `${this.get('expiresAt').value}T23:59:59Z` };
        await this.run(async current => {
            const issued = await this.api.request(this.path(), payload);
            if (!current()) return;
            this.data.tokens.unshift(issued.token); this.render(); this.get('name').value = '';
            this.get('create-section').open = false;
            this.get('secret').value = issued.plainToken; this.get('issued').hidden = false; this.get('secret').focus();
            snackbar.show('API-Zugang erstellt. Token jetzt sicher aufbewahren.');
        }, true);
    }
    async revoke(token) {
        const generation = this.generation;
        if (!this.admin || this.busy || !await dialogs.confirm(`API-Zugang „${token.name}“ sofort widerrufen? Das Fremdsystem verliert damit seinen Zugriff.`) || !this.admin || this.busy || generation !== this.generation) return;
        await this.run(async current => {
            const data = await this.api.request(`${this.path()}/${token.id}/revoke`, {});
            if (!current()) return;
            this.data = data; this.render(); this.clearSecret(); this.get('success').hidden = false;
            snackbar.show('API-Zugang widerrufen.', this.get('success'));
        }, true);
    }
}

import { snackbar } from './snackbar.js';

/** One password dialog for self-service and administrator resets; secrets never leave local form state before save. */
export class PasswordChange {
    constructor(root, api, onAccessLoss = async () => {}) {
        this.root = root; this.api = api; this.onAccessLoss = onAccessLoss; this.generation = 0; this.busy = false;
        this.ownTrigger = root.querySelector('#password-open');
        this.ownTrigger.addEventListener('click', () => this.open(this.user, this.ownTrigger));
        root.addEventListener('click', event => {
            const button = event.target.closest('button[data-action="password"]');
            if (!button || !this.user?.admin) return;
            const form = button.closest('form');
            this.open({ id: Number(form.dataset.userId), username: form.dataset.username }, button);
        });
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => { this.clearErrors(); this.empty(); });
        this.get('retry').addEventListener('click', () => this.save());
        this.get('close').addEventListener('click', () => this.close());
        this.get('dialog').addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('dialog').addEventListener('keydown', event => { if (event.key === 'Escape' && this.busy) event.preventDefault(); });
        this.get('dialog').addEventListener('close', () => { if (!this.get('dialog').open) { this.clearSecrets(); this.trigger?.focus(); } });
        for (const key of ['currentPassword', 'password']) this.get(`${key}-toggle`).addEventListener('click', () => {
            if (!this.busy) this.visible(key, this.get(key).type === 'password');
        });
        this.setUser(null);
    }
    get(key) { return this.root.querySelector(`#password-${key}`); }
    setUser(user) {
        if (!user || this.user?.id !== user.id || this.target && this.target.id !== user.id && !user.admin) this.reset();
        this.user = user; this.ownTrigger.hidden = !user;
    }
    allowed() { return Boolean(this.user && this.target && (this.user.admin || this.user.id === this.target.id)); }
    open(target, trigger) {
        if (this.busy || !this.user || !target || (!this.user.admin && target.id !== this.user.id)) return;
        this.reset(); this.trigger = trigger; this.target = target; this.self = target.id === this.user.id;
        this.get('owner').textContent = `${this.self ? 'Dein Konto' : 'Benutzer'}: ${target.username}`;
        this.get('currentPassword-field').hidden = !this.self; this.get('currentPassword').required = this.self;
        this.get('form').action = this.api.basePath + this.path();
        this.controls(false); this.empty(); this.get('dialog').showModal(); this.get('title').focus();
    }
    path() { return this.self ? '/api/v1/admin/account/password' : `/api/v1/admin/users/${this.target.id}/password`; }
    clearSecrets() {
        for (const key of ['currentPassword', 'password']) { this.get(key).value = ''; this.visible(key, false); }
    }
    visible(key, visible) {
        this.get(key).type = visible ? 'text' : 'password';
        const button = this.get(`${key}-toggle`); button.textContent = visible ? 'Verbergen' : 'Anzeigen';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', `${key === 'password' ? 'Neues Passwort' : 'Aktuelles Passwort'} ${visible ? 'verbergen' : 'anzeigen'}`);
    }
    clearErrors() {
        for (const key of ['currentPassword', 'password']) { this.get(key).removeAttribute('aria-invalid'); this.get(`${key}-error`).hidden = true; }
    }
    empty() { this.get('empty').hidden = Boolean(this.get('password').value) || this.busy; }
    reset() {
        this.generation++; this.busy = false; this.target = null; this.clearSecrets(); this.clearErrors();
        this.get('error').hidden = this.get('success').hidden = true;
        if (this.get('dialog').open) this.get('dialog').close();
        this.controls(false); this.empty();
    }
    close() { if (!this.busy) this.reset(); }
    controls(busy) {
        this.get('fields').disabled = busy || !this.allowed(); this.get('save').disabled = busy || !this.allowed();
        this.get('close').disabled = this.get('retry').disabled = busy;
        this.get('loading').hidden = !busy; this.get('dialog').setAttribute('aria-busy', String(busy));
        this.get('dialog').setAttribute('closedby', busy ? 'none' : 'closerequest');
    }
    errors(error) {
        this.get('error-message').textContent = error.message;
        for (const key of ['password', 'currentPassword']) if (error.fields?.[key]) {
            this.get(key).setAttribute('aria-invalid', 'true'); this.get(`${key}-error`).textContent = error.fields[key]; this.get(`${key}-error`).hidden = false;
        }
        this.get('error').hidden = false; this.get('error').focus();
    }
    validate() {
        this.clearErrors(); const fields = {};
        for (const key of this.self ? ['password', 'currentPassword'] : ['password']) {
            const value = this.get(key).value; const length = new TextEncoder().encode(value).length;
            if (length < (key === 'password' ? 12 : 1) || length > 72 || value.includes('\0')) {
                fields[key] = key === 'password' ? 'Bitte ein neues Passwort mit 12 bis 72 Bytes eingeben.' : 'Bitte das aktuelle Passwort eingeben (maximal 72 Bytes).';
            }
        }
        if (Object.keys(fields).length) { this.errors({ message: 'Bitte die markierten Passwortfelder prüfen.', fields }); return false; }
        return true;
    }
    async save() {
        if (!this.allowed() || this.busy || !this.validate()) return;
        const generation = this.generation;
        const payload = { password: this.get('password').value, ...(this.self ? { currentPassword: this.get('currentPassword').value } : {}) };
        this.busy = true; this.controls(true); this.empty(); this.get('error').hidden = this.get('success').hidden = true;
        try {
            await this.api.request(this.path(), payload);
            if (generation !== this.generation) return;
            this.busy = false; this.clearSecrets(); this.get('success').hidden = false;
            this.get('dialog').close(); snackbar.show('Passwort geändert.', this.get('success'));
        } catch (error) {
            if (generation !== this.generation) return;
            if (error.code === 'invalid_csrf_token') {
                const session = await this.api.session().catch(() => null);
                if (generation !== this.generation) return;
                if (session?.user === null) { this.setUser(null); await this.onAccessLoss(); return; }
            }
            if (generation !== this.generation) return;
            if (error.status === 401 || error.status === 403 && error.code !== 'invalid_csrf_token') {
                this.setUser(null); await this.onAccessLoss(); return;
            }
            this.errors(error);
        } finally { if (generation === this.generation) { this.busy = false; this.controls(false); this.empty(); } }
    }
}

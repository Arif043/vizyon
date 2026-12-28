import { AuthApi } from '../auth/api.js';

/** The page behind the unsubscribe link: says what the e-mails belong to and stops them on an explicit click. */
export class DownloadUnsubscribe {
    constructor(root, token, api = new AuthApi(root.dataset.basePath || '')) {
        this.root = root; this.token = token; this.api = api;
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('confirm').addEventListener('click', () => this.confirm());
    }
    get(name) { return this.root.querySelector(`[data-download="${name}"]`); }
    path() { return `/api/v1/downloads/unsubscribe/${this.token}`; }
    async load() {
        if (!/^[A-Za-z0-9_-]{43}$/.test(this.token)) return this.error({ status: 404, message: 'Der Link ist unvollständig. Bitte den Link aus der E-Mail vollständig öffnen.' });
        this.retry = () => this.load();
        await this.run(async () => this.show(await this.api.request(this.path())));
    }
    async confirm() {
        this.retry = () => this.confirm();
        await this.run(async () => this.show(await this.api.request(this.path(), {})));
    }
    show(state) {
        this.get('summary').textContent = `${state.email} bekommt E-Mails zu „${state.title}“. Hier kannst du sie abbestellen.`;
        this.get('details').hidden = state.unsubscribed; this.get('done').hidden = !state.unsubscribed;
        if (state.unsubscribed) this.get('done').focus();
    }
    async run(task) {
        this.get('loading').hidden = false; this.get('error').hidden = true; this.get('confirm').disabled = true; this.root.setAttribute('aria-busy', 'true');
        try { await task(); }
        catch (error) { this.error(error); }
        finally { this.get('loading').hidden = true; this.get('confirm').disabled = false; this.root.setAttribute('aria-busy', 'false'); }
    }
    error(error) {
        this.get('loading').hidden = true; this.get('error-message').textContent = error.message;
        this.get('retry').hidden = error.status !== undefined && error.status < 500 && error.status !== 429;
        if (error.status === 404) this.get('details').hidden = true;
        this.get('error').hidden = false; this.get('error').focus();
    }
}

if (typeof document !== 'undefined' && document.querySelector) {
    const root = document.querySelector('[data-download-unsubscribe]');
    if (root) {
        const page = new DownloadUnsubscribe(root, location.hash.slice(1)); page.load();
        // A second link opened in the same tab changes only the fragment, so the page loads that link anew.
        window.addEventListener('hashchange', () => { page.token = location.hash.slice(1); page.get('details').hidden = page.get('done').hidden = true; page.load(); });
    }
}

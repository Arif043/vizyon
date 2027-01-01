import { AuthApi } from '../auth/api.js';
import { fileFacts } from './view.js';
import { sendSignal, nextStepBlock } from './funnel.js';

/**
 * The page behind the e-mail link: shows the funnel and downloads it on an explicit click, which confirms the address.
 * A newsletter sign-up has no file: the click only confirms. After the download or confirmation it offers the next step of the funnel, if it has one; the first click on it is counted.
 */
export class FunnelConfirm {
    constructor(root, token, api = new AuthApi(root.dataset.basePath || ''), save = saveFile, signal = sendSignal) {
        this.root = root; this.token = token; this.api = api; this.save = save; this.signal = signal;
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('download').addEventListener('click', () => this.download());
    }
    get(name) { return this.root.querySelector(`[data-download="${name}"]`); }
    path() { return `/api/v1/funnels/links/${this.token}`; }
    async load() {
        if (!/^[A-Za-z0-9_-]{43}$/.test(this.token)) return this.error({ status: 404, message: 'Der Link ist unvollständig. Bitte den Link aus der E-Mail vollständig öffnen.' });
        this.retry = () => this.load();
        await this.run('Wird geladen …', async () => {
            const funnel = await this.api.request(this.path());
            this.wording(funnel.newsletterOnly === true, funnel.application === true);
            this.get('title').textContent = funnel.title; this.get('facts').textContent = funnel.file ? fileFacts(funnel.file) : '';
            this.file = funnel.file; this.step = funnel.nextStep || null; this.get('next').hidden = true; this.get('details').hidden = false;
        });
    }
    /** Heading, explanation and button of a sign-up speak of no file. */
    wording(signUp, application = false) {
        this.signUp = signUp;
        // Websites with their own copy of the template may lack these two elements.
        const fill = (name, text) => { const element = this.get(name); if (element) element.textContent = text; };
        fill('heading', signUp ? 'Deine Newsletter-Anmeldung' : 'Dein Download');
        fill('explain', signUp ? 'Mit dem Klick bestätigst du deine E-Mail-Adresse und deine Anmeldung.' : 'Mit dem Download bestätigst du deine E-Mail-Adresse.');
        this.get('download').textContent = signUp ? 'Anmeldung bestätigen' : 'Datei herunterladen';
        this.get('done').textContent = signUp ? 'Danke, deine E-Mail-Adresse ist bestätigt. Du bist angemeldet.' : 'Danke, deine E-Mail-Adresse ist bestätigt. Der Download hat begonnen.';
        if (!application) return;
        fill('heading', 'Deine E-Mail-Adresse');
        fill('explain', 'Mit dem Klick bestätigst du deine E-Mail-Adresse.');
        this.get('download').textContent = 'E-Mail bestätigen';
        this.get('done').textContent = 'Danke, deine E-Mail-Adresse ist bestätigt.';
    }
    async download() {
        this.retry = () => this.download();
        await this.run(this.signUp ? 'Anmeldung wird bestätigt …' : 'Datei wird geladen …', async () => {
            const response = await fetch(this.api.basePath + this.path(), { method: 'POST', credentials: 'omit', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: '{}' });
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw { status: response.status, message: body.error?.message || this.signUp ? 'Die Anmeldung konnte nicht bestätigt werden. Bitte erneut versuchen.' : 'Die Datei konnte nicht geladen werden. Bitte erneut versuchen.' };
            }
            if (!this.signUp) this.save(await response.blob(), this.file?.name || 'download');
            this.get('download').textContent = 'Erneut herunterladen'; this.get('download').hidden = this.signUp;
            this.get('done').hidden = false; this.get('done').focus(); this.next();
        });
    }
    /** Shows the offer's next step under the finished download. */
    next() {
        const place = this.get('next'); place.hidden = !this.step;
        place.replaceChildren(...(this.step ? [nextStepBlock(this.step, () => this.signal(`${this.api.basePath}${this.path()}/next`), 'h2', this.api.basePath)] : []));
    }
    async run(message, task) {
        this.get('loading').textContent = message; this.get('loading').hidden = false; this.get('error').hidden = true;
        this.get('download').disabled = true; this.root.setAttribute('aria-busy', 'true');
        try { await task(); }
        catch (error) { this.error(error instanceof TypeError ? { message: 'Die Verbindung ist fehlgeschlagen. Bitte erneut versuchen.' } : error); }
        finally { this.get('loading').hidden = true; this.get('download').disabled = false; this.root.setAttribute('aria-busy', 'false'); }
    }
    reset() {
        this.file = this.step = null; this.get('details').hidden = this.get('done').hidden = this.get('error').hidden = this.get('next').hidden = true;
        this.get('download').textContent = 'Datei herunterladen'; this.get('download').hidden = false;
    }
    error(error) {
        this.get('loading').hidden = true; this.get('error-message').textContent = error.message;
        this.get('retry').hidden = error.status !== undefined && error.status < 500 && error.status !== 429;
        if (error.status === 404) this.get('details').hidden = true;
        this.get('error').hidden = false; this.get('error').focus();
    }
}

/** Hands a downloaded file to the browser's save dialog. */
function saveFile(blob, name) {
    const url = URL.createObjectURL(blob); const link = document.createElement('a');
    link.href = url; link.download = name; document.body.append(link); link.click(); link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 60000);
}

if (typeof document !== 'undefined' && document.querySelector) {
    const root = document.querySelector('[data-download-confirm]');
    // A thank-you block on a content page stays hidden for visitors who did not come through the e-mail link.
    if (root && (root.dataset.optional === undefined || location.hash.length > 1)) {
        root.hidden = false;
        if (root.dataset.offer) sendSignal(`${root.dataset.basePath || ''}/api/v1/funnels/${root.dataset.offer}/views`, { step: 'thanks' });
        const page = new FunnelConfirm(root, location.hash.slice(1)); page.load();
        // A second link opened in the same tab changes only the fragment, so the page loads that link anew.
        window.addEventListener('hashchange', () => { page.token = location.hash.slice(1); page.reset(); page.load(); });
    }
}

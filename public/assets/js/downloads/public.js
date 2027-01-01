import { AuthApi } from '../auth/api.js';
import { FunnelForm } from './form.js';
import { node, fileFacts, previewImage } from './view.js';
import { origin, sendSignal, whenSeen, nextStepBlock } from './funnel.js';

/**
 * Lists the published funnels of the page language; free files link directly, others show the request form.
 * With `data-kind="newsletter"` it shows newsletter sign-ups; otherwise they appear only when `data-offer` names one.
 * A form that comes on screen is counted once (anonymously); `data-hook` names the hook the page shows.
 */
export class PublicFunnels {
    constructor(root, api = new AuthApi(root.dataset.basePath || ''), signal = sendSignal) {
        this.root = root; this.api = api; this.signal = signal; this.locale = root.dataset.locale || 'de-DE'; this.hook = root.dataset.hook || '';
        this.get('retry').addEventListener('click', () => this.load());
    }
    get(name) { return this.root.querySelector(`[data-download="${name}"]`); }
    async load() {
        this.get('loading').hidden = false; this.get('error').hidden = true; this.get('retry').disabled = true; this.root.setAttribute('aria-busy', 'true');
        try {
            const data = await this.api.request('/api/v1/funnels?' + new URLSearchParams({ locale: this.locale }));
            this.render(data.funnels);
        } catch (error) {
            this.get('list').hidden = this.get('empty').hidden = true;
            this.get('error-message').textContent = error.message; this.get('error').hidden = false; this.get('error').focus();
        } finally {
            this.get('loading').hidden = true; this.get('retry').disabled = false; this.root.setAttribute('aria-busy', 'false');
        }
    }
    render(funnels) {
        const { offer: chosen, kind } = this.root.dataset; const signUps = kind === 'newsletter';
        const shown = funnels.filter(funnel => (chosen ? funnel.id === chosen : !funnel.application && !!funnel.newsletterOnly === signUps));
        this.get('empty').hidden = shown.length > 0; this.get('list').hidden = shown.length === 0;
        this.get('list').replaceChildren(...shown.map(funnel => this.item(funnel)));
    }
    item(funnel) {
        const item = node('li', '', 'download-offer'); const image = previewImage(funnel.preview, this.api.basePath);
        if (image) item.append(image);
        item.append(node('h3', funnel.title));
        if (funnel.description) item.append(node('p', funnel.description, 'download-offer-description'));
        if (!funnel.newsletterOnly) item.append(node('p', fileFacts(funnel.file, this.locale), 'download-offer-hint'));
        if (!funnel.requiresEmail) {
            const link = node('a', 'Herunterladen', 'button button-primary download-offer-direct');
            link.href = `${this.api.basePath}/api/v1/downloads/${funnel.id}/file`; link.setAttribute('download', funnel.file.name);
            link.setAttribute('aria-label', `${funnel.title} herunterladen (${fileFacts(funnel.file, this.locale)})`);
            item.append(link); if (funnel.nextStep) this.after(item, link, funnel.nextStep);
            return item;
        }
        const clicked = () => this.signal(`${this.api.basePath}/api/v1/funnels/${funnel.id}/welcome`, origin(this.hook));
        const form = new FunnelForm(funnel, this.api, this.root.dataset.privacyUrl || '', () => origin(this.hook), clicked);
        item.append(form.root); whenSeen(form.root, () => this.signal(`${this.api.basePath}/api/v1/funnels/${funnel.id}/views`, origin(this.hook)));
        return item;
    }
    /** Free files have no e-mail link page: their next step appears under the link once it was used. */
    after(item, link, step) {
        const block = nextStepBlock(step, null, 'h4', this.api.basePath); block.hidden = true; item.append(block);
        link.addEventListener('click', () => { block.hidden = false; });
    }
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    document.querySelectorAll('[data-public-downloads]').forEach(root => new PublicFunnels(root).load());
}

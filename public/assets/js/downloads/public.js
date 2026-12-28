import { AuthApi } from '../auth/api.js';
import { OfferForm } from './form.js';
import { node, fileFacts, previewImage } from './view.js';
import { origin, sendSignal, whenSeen, nextStepBlock } from './funnel.js';

/**
 * Lists the published offers of the page language; free files link directly, others show the request form.
 * A form that comes on screen is counted once (anonymously); `data-variant` names the split-test variant of the page.
 */
export class PublicDownloads {
    constructor(root, api = new AuthApi(root.dataset.basePath || ''), signal = sendSignal) {
        this.root = root; this.api = api; this.signal = signal; this.locale = root.dataset.locale || 'de-DE'; this.variant = root.dataset.variant || '';
        this.get('retry').addEventListener('click', () => this.load());
    }
    get(name) { return this.root.querySelector(`[data-download="${name}"]`); }
    async load() {
        this.get('loading').hidden = false; this.get('error').hidden = true; this.get('retry').disabled = true; this.root.setAttribute('aria-busy', 'true');
        try {
            const data = await this.api.request('/api/v1/downloads?' + new URLSearchParams({ locale: this.locale }));
            this.render(data.offers);
        } catch (error) {
            this.get('list').hidden = this.get('empty').hidden = true;
            this.get('error-message').textContent = error.message; this.get('error').hidden = false; this.get('error').focus();
        } finally {
            this.get('loading').hidden = true; this.get('retry').disabled = false; this.root.setAttribute('aria-busy', 'false');
        }
    }
    render(offers) {
        const shown = this.root.dataset.offer ? offers.filter(offer => offer.id === this.root.dataset.offer) : offers;
        this.get('empty').hidden = shown.length > 0; this.get('list').hidden = shown.length === 0;
        this.get('list').replaceChildren(...shown.map(offer => this.item(offer)));
    }
    item(offer) {
        const item = node('li', '', 'download-offer'); const image = previewImage(offer.preview, this.api.basePath);
        if (image) item.append(image);
        item.append(node('h3', offer.title));
        if (offer.description) item.append(node('p', offer.description, 'download-offer-description'));
        item.append(node('p', fileFacts(offer.file, this.locale), 'download-offer-hint'));
        if (!offer.requiresEmail) {
            const link = node('a', 'Herunterladen', 'button button-primary download-offer-direct');
            link.href = `${this.api.basePath}/api/v1/downloads/${offer.id}/file`; link.setAttribute('download', offer.file.name);
            link.setAttribute('aria-label', `${offer.title} herunterladen (${fileFacts(offer.file, this.locale)})`);
            item.append(link); if (offer.nextStep) this.after(item, link, offer.nextStep);
            return item;
        }
        const form = new OfferForm(offer, this.api, this.root.dataset.privacyUrl || '', () => origin(this.variant));
        item.append(form.root); whenSeen(form.root, () => this.signal(`${this.api.basePath}/api/v1/downloads/${offer.id}/views`, { variant: this.variant }));
        return item;
    }
    /** Free files have no e-mail link page: their next step appears under the link once it was used. */
    after(item, link, step) {
        const block = nextStepBlock(step, null, 'h4', this.api.basePath); block.hidden = true; item.append(block);
        link.addEventListener('click', () => { block.hidden = false; });
    }
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    document.querySelectorAll('[data-public-downloads]').forEach(root => new PublicDownloads(root).load());
}

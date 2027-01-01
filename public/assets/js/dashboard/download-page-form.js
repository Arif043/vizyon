const texts = ['path', 'eyebrow', 'heading', 'intro', 'contents', 'facts', 'title', 'description'];
// The second heading and introduction of a split test are edited in the funnel's form panel; this form hands them back unchanged.
const kept = ['headingB', 'introB'];

/** The optional own page of a download offer: switch, path and texts; errors arrive as "page.<field>". */
export class OfferPage {
    constructor(get) {
        this.get = get;
        get('page-enabled').addEventListener('change', () => this.toggle());
    }
    fill(data, offer) {
        const page = offer?.page ?? {}; this.saved = page;
        this.get('page-unavailable').hidden = data.pages?.available === true;
        this.get('page-enabled').checked = page.enabled === true;
        for (const key of texts) this.get(`page-${key}`).value = key === 'contents' ? (page.contents ?? []).join('\n') : page[key] ?? '';
        this.toggle();
    }
    toggle() { this.get('page-fields').hidden = !this.get('page-enabled').checked; }
    /** The page as the server reads it; the texts stay saved while the page is switched off. */
    payload() {
        return Object.fromEntries([['enabled', this.get('page-enabled').checked], ...texts.map(key => [key, this.get(`page-${key}`).value]), ...kept.map(key => [key, this.saved?.[key] ?? ''])]);
    }
    /** Where the page appears, for the hint under "Veröffentlichung"; empty without a page. */
    hint(offer) {
        if (!offer?.page?.enabled) return '';
        return ` Eigene Seite: ${offer.page.path}${offer.published ? '' : ' (erscheint nach dem Veröffentlichen)'}.`;
    }
    errors(messages = {}) {
        for (const key of ['enabled', ...texts]) {
            const message = messages[`page.${key}`] || ''; const error = this.get(`page-${key}-error`);
            error.textContent = message; error.hidden = !message;
            if (message) this.get(`page-${key}`).setAttribute('aria-invalid', 'true'); else this.get(`page-${key}`).removeAttribute('aria-invalid');
        }
        if (texts.some(key => messages[`page.${key}`])) { this.get('page-enabled').checked = true; this.toggle(); }
    }
}

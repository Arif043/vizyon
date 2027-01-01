const texts = ['path', 'eyebrow', 'heading', 'intro', 'contents', 'facts', 'title', 'description'];
// Heading and introduction are the texts of the standard hook; the other hooks are edited in the funnel's form panel.

/** The optional own page of a funnel: switch, path and texts; errors arrive as "page.<field>". */
export class FunnelPageForm {
    constructor(get) {
        this.get = get;
        get('page-enabled').addEventListener('change', () => this.toggle());
    }
    fill(data, funnel) {
        const page = funnel?.page ?? {};
        this.get('page-unavailable').hidden = data.pages?.available === true;
        this.get('page-enabled').checked = page.enabled === true;
        for (const key of texts) this.get(`page-${key}`).value = key === 'contents' ? (page.contents ?? []).join('\n') : page[key] ?? '';
        this.toggle();
    }
    toggle() { this.get('page-fields').hidden = !this.get('page-enabled').checked; }
    /** The page as the server reads it; the texts stay saved while the page is switched off. */
    payload() {
        return Object.fromEntries([['enabled', this.get('page-enabled').checked], ...texts.map(key => [key, this.get(`page-${key}`).value])]);
    }
    /** Where the page appears, for the hint under "Veröffentlichung"; empty without a page. */
    hint(funnel) {
        if (!funnel?.page?.enabled) return '';
        return ` Eigene Seite: ${funnel.page.path}${funnel.published ? '' : ' (erscheint nach dem Veröffentlichen)'}.`;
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

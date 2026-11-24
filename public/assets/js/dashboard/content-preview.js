import { PreviewAction } from './preview.js';

/**
 * Adds "Vorschau" to the page title, SEO and section editors. Each previews only its own unsaved
 * part over the page as the website shows it now, exactly like its "Speichern" would.
 */
export function contentPreviews(browser) {
    const page = () => ({ kind: 'page', key: browser.data.key, locale: browser.data.locale });
    const metadata = () => browser.form.payload(browser.data);
    const action = (id, save, target, payload) => new PreviewAction(browser.get(`${id}-preview`),
        browser.get(`${id}-preview-status`), { api: browser.api, target, payload }, browser.get(save));
    return [
        action('title', 'save', page, metadata),
        action('seo', 'seo-save', page, metadata),
        action('element', 'element-save', () => ({ ...page(), kind: 'section', section: browser.data.sectionKey }),
            () => browser.elements.payload(browser.data)),
    ];
}

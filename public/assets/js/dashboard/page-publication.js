import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

/** Publishes saved page snapshots without replacing drafts or losing unsaved forms. */
export class PagePublication {
    constructor(browser) {
        this.browser = browser;
        for (const action of ['publish', 'unpublish']) browser.get(action).addEventListener('click', () => this.change(action));
    }
    render(data, busy = false) {
        const browser = this.browser, visible = !!data?.canEdit && !data.sectionKey && !data.blogView;
        browser.get('publication').hidden = !visible;
        if (!visible) return;
        const published = data.status === 'published';
        browser.get('publication-status').textContent = published
            ? data.hasUnpublishedChanges ? 'Veröffentlicht · Es gibt neuere Entwurfsänderungen.' : 'Veröffentlicht · Dieser Stand ist für die Website freigegeben.'
            : 'Entwurf · Diese Seite ist noch nicht veröffentlicht.';
        browser.get('publish').hidden = published && !data.hasUnpublishedChanges;
        browser.get('unpublish').hidden = !published;
        browser.get('publish').disabled = busy;
        browser.get('unpublish').disabled = busy;
    }
    async change(action) {
        const browser = this.browser, page = browser.data;
        if (browser.saving || !page?.canEdit || page.sectionKey || page.blogView) return;
        if (browser.dirty) { browser.error(Object.assign(new Error('Bitte die Änderungen vor der Veröffentlichung oder dem Zurückziehen speichern.'), { status: 422 })); return; }
        const generation = browser.generation, publish = action === 'publish';
        if (!await dialogs.confirm(publish ? 'Die gesamte gespeicherte Seite in dieser Sprache veröffentlichen?' : 'Diese Seite zurückziehen? Der Entwurf bleibt erhalten.') || generation !== browser.generation || browser.saving) return;
        browser.saving = true; browser.begin(true); this.render(page, true);
        browser.get('loading').textContent = publish ? 'Seite wird veröffentlicht …' : 'Seite wird zurückgezogen …';
        browser.retry = () => this.change(action);
        try {
            const data = await browser.api.request(`/api/v1/admin/content/${page.key}/${action}?locale=${encodeURIComponent(page.locale)}`, { version: page.values.version, schemaHash: page.schemaHash });
            if (generation !== browser.generation) return;
            browser.data = data; browser.loaded = false; browser.form.render(data); browser.view.detail(data);
            const message = publish ? 'Seite veröffentlicht.' : 'Seite zurückgezogen. Der Entwurf bleibt gespeichert.';
            browser.get('success').textContent = message; browser.get('success').hidden = false; snackbar.show(message, browser.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
            if (generation === browser.generation) browser.error(error);
        } finally { browser.saving = false; if (generation === browser.generation) browser.finish(); }
    }
    errors(fields = {}) {
        const browser = this.browser;
        for (const [path, message] of Object.entries(fields)) {
            const match = /^sections\.([a-z][a-z0-9_]*)\./.exec(path); if (!match) continue;
            const section = browser.data?.sections.find(item => item.key === match[1]);
            const row = document.createElement('li'), link = document.createElement('a');
            link.href = `#content/${browser.data.key}/sections/${match[1]}`; link.dataset.contentPage = browser.data.key;
            link.textContent = `${section?.label || 'Abschnitt'}: ${message}`; row.append(link); browser.get('error-fields').append(row);
        }
    }
}

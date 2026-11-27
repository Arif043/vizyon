import { SettingsSection } from './settings-section.js';

const reasons = {
    origin: 'Keine Sitemap: WEBSITE_ORIGIN ist nicht gesetzt. Ohne öffentliche Adresse gibt es keine absoluten URLs.',
    noindex: 'Keine Sitemap: Unter „Allgemeines SEO“ steht „Suchmaschinen“ auf „Nicht indexieren“.',
    empty: 'Keine Sitemap: Es gibt keine indexierbaren Seiten mit Website-Adresse.',
};

/** Describes the automatic sitemap; nothing here is editable. */
export function sitemapText(sitemap) {
    if (!sitemap) return 'Die Sitemap ist in dieser Installation nicht verfügbar.';
    if (!sitemap.available) return reasons[sitemap.reason] || 'Keine Sitemap.';
    return `Aktiv · ${sitemap.count} ${sitemap.count === 1 ? 'URL' : 'URLs'} · aktualisiert sich automatisch. Die robots.txt verweist automatisch darauf, sofern du keine eigene Sitemap-Zeile einträgst.`;
}

/** Edits the public crawler policy with the shared accessible dialog lifecycle. */
export class RobotsSettings extends SettingsSection {
    constructor(root, api) {
        super(root, api, 'robots', '/api/v1/admin/settings/robots');
        this.successMessage = 'robots.txt gespeichert.';
        this.restoreDefault = false;
        this.get('default').addEventListener('click', () => {
            if (!this.admin || this.busy || !this.loaded) return;
            this.get('content').value = this.defaultContent;
            this.restoreDefault = true;
            this.changed();
            this.get('content').focus();
        });
        this.get('content').addEventListener('input', () => {
            this.restoreDefault = false;
            this.changed();
        });
    }

    async read() { return this.api.request(this.route); }

    render(data) {
        this.get('content').value = data.content;
        this.defaultContent = data.defaultContent;
        this.restoreDefault = false;
        this.get('public').href = data.url;
        this.get('sitemap-status').textContent = sitemapText(data.sitemap);
        this.get('sitemap-link').hidden = !data.sitemap?.available;
        this.get('empty').textContent = data.usingDefault
            ? 'Die Standardvorlage ist aktiv. Du kannst die Regeln hier anpassen.'
            : data.content === '' ? 'Keine Einschränkungen gespeichert. Crawling ist erlaubt.' : 'Gespeicherte Regeln sind öffentlich aktiv.';
    }

    changed() {
        this.clearErrors();
        this.get('success').hidden = true;
        this.get('empty').textContent = 'Ungespeicherte Änderungen. Erst Speichern aktualisiert die öffentliche Datei.';
    }

    payload() { return { content: this.restoreDefault ? null : this.get('content').value }; }
}

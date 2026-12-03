import { ElementForm } from './element-form.js';
import { dialogs } from './action-dialog.js';
import { previewBody } from './preview.js';
import { VisualFrame } from './visual-frame.js';
import { fieldBlock, fieldDefinitions, fieldLabels, findControl, isolateField, revealControl, showAllFields } from './visual-fields.js';

const REFRESH_DELAY = 600;

/**
 * "Visuell bearbeiten": the page as the website shows it, with every editable value outlined on hover.
 * A click opens that value's section form beside the page; typing updates the page as a private preview.
 * "Abschnitt speichern" takes one section live, exactly like the section editor.
 */
export class VisualEditor {
    constructor(browser) {
        this.browser = browser; this.api = browser.api; this.dialog = browser.root.querySelector?.('#visual-editor');
        if (typeof this.dialog?.showModal !== 'function' || typeof this.dialog.querySelector !== 'function') return;
        this.form = new ElementForm(this.dialog, () => this.changed(), 'visual-element'); this.form.basePath = this.api.basePath;
        this.form.drawn = () => this.focusField(); this.focusPath = '';
        this.frame = new VisualFrame(this.get('frames'), `${browser.root.dataset.assetsPath}/css/visual-frame.css`, {
            loaded: count => this.loaded(count), failed: message => this.failed(message),
            pick: fields => this.openSection(fields[0].section, fields[0].path), label: fields => this.label(fields[0]),
            blocked: () => this.frameStatus('Links sind beim visuellen Bearbeiten deaktiviert. Wechsle Seiten in der Verwaltung.'),
        });
        this.dirty = false; this.saving = false; this.saved = false; this.generation = 0; this.sectionKey = '';
        browser.get('visual-open')?.addEventListener('click', () => this.open());
        this.get('close').addEventListener('click', () => this.close());
        this.get('small-close').addEventListener('click', () => this.close());
        this.dialog.addEventListener('cancel', event => { event.preventDefault(); this.close(); });
        this.get('back').addEventListener('click', () => this.overview());
        this.get('retry').addEventListener('click', () => this.reload());
        this.get('section').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        for (const radio of this.dialog.querySelectorAll('input[name="visual-device"]')) radio.addEventListener('change', () => { this.get('stage').dataset.device = radio.value; });
    }
    get(id) { return this.dialog.querySelector(`#visual-${id}`); }
    savedUrl() { return `${this.api.basePath}/admin/visual/${this.page.key}?locale=${encodeURIComponent(this.page.locale)}`; }
    open() {
        const data = this.browser.data;
        if (!data?.canEdit || !data.path || this.dialog.open) return;
        this.page = data; this.dirty = this.saved = false; this.sectionKey = '';
        this.get('context').textContent = `${data.label} · ${data.path} · ${data.locale}`;
        this.sections(); this.overview(); this.dialog.showModal(); this.reload();
    }
    async close() {
        if (this.saving || !await this.discard(false)) return;
        clearTimeout(this.timer); ++this.generation;
        this.dialog.close(); this.frame.clear(); this.form.clear();
        if (this.saved) this.browser.load(location.hash, true);
        this.browser.get('visual-open')?.focus();
    }
    /** Shows the saved page, or the current unsaved state again after an error. */
    reload() {
        this.get('error').hidden = true; this.get('loading').hidden = false;
        if (this.dirty) this.refresh(); else this.frame.load(this.savedUrl());
    }
    loaded(count) {
        this.get('loading').hidden = this.get('error').hidden = true;
        this.get('unmarked').hidden = count > 0;
        this.frameStatus(this.dirty ? 'Ungespeicherte Änderungen – nur du siehst sie in dieser Ansicht.' : '');
    }
    failed(message) {
        this.get('loading').hidden = true; this.frameStatus('');
        this.get('error-message').textContent = message; this.get('error').hidden = false;
    }
    frameStatus(text, failed = false) {
        const status = this.get('frame-status'); status.textContent = text;
        status.classList.toggle('field-error', failed);
    }
    sections() {
        const list = this.get('sections'); list.replaceChildren();
        for (const section of this.page.sections) {
            const item = document.createElement('li'); const button = document.createElement('button');
            button.type = 'button'; button.className = 'visual-section-link';
            const name = document.createElement('span'); name.textContent = section.label;
            const info = document.createElement('span'); info.className = 'general-hint'; info.textContent = `${section.elementCount} Elemente`;
            button.append(name, info); button.addEventListener('click', () => this.openSection(section.key, '', true));
            item.append(button); list.append(item);
        }
        this.get('sections-empty').hidden = this.page.sections.length !== 0;
    }
    async overview() {
        if (!await this.discard(true)) return;
        this.sectionKey = ''; this.focusPath = ''; this.form.clear(); this.frame.highlight({ section: '', path: '' });
        this.get('section').hidden = true; this.get('overview').hidden = false;
        if (this.dialog.open) this.get('panel-title').focus();
    }
    /** A click on the page shows only that field; the section list shows the whole section. */
    async openSection(key, path = '', fromList = false) {
        if (this.saving) return;
        const section = this.page.sections.find(item => item.key === key);
        if (!section || (key !== this.sectionKey && !await this.discard(true))) return;
        const fresh = key !== this.sectionKey;
        this.focusPath = fromList ? '' : path;
        if (fresh) {
            this.sectionKey = key; this.form.render(section.definitions || {}, this.page.canEdit, section.values, this.page.media || []);
            this.form.errors(); this.form.access(false); this.saveStatus('');
            this.get('overview').hidden = true; this.get('section').hidden = false;
        } else this.focusField();
        this.frame.highlight({ section: key, path });
        if (fromList) this.frame.reveal(key);
        const control = path ? findControl(this.form.controls, path) : null;
        if (control) revealControl(control); else this.get('section-title').focus();
    }
    /** Applies the field focus to the freshly drawn form and names it in the panel heading. */
    focusField() {
        const section = this.page.sections.find(item => item.key === this.sectionKey);
        const chain = this.focusPath ? fieldDefinitions(section?.definitions || {}, this.focusPath) : [];
        const block = chain.length ? fieldBlock(findControl(this.form.controls, this.focusPath), chain.at(-1)) : null;
        if (block) isolateField(this.get('element-fields'), block); else showAllFields(this.get('element-fields'));
        this.get('section-title').textContent = block ? chain.at(-1).label : section?.label || '';
        this.get('section-context').textContent = block ? [section.label, ...chain.slice(0, -1).map(item => item.label)].join(' · ') : 'Ganzer Abschnitt';
    }
    /** Errors outside the shown field would be invisible, so the whole section opens. */
    reveal(fields) {
        if (Object.keys(fields).some(path => !path.startsWith(this.focusPath))) { this.focusPath = ''; this.focusField(); }
        this.form.errors(fields);
    }
    label(field) {
        const section = this.page.sections.find(item => item.key === field.section);
        return section ? [section.label, ...fieldLabels(section.definitions || {}, field.path)].join(' · ') : 'Inhalt';
    }
    /** Asks before unsaved section input is lost; optionally shows the saved page again. */
    async discard(restore) {
        if (!this.dirty) return true;
        if (!await dialogs.confirm('Ungespeicherte Änderungen in diesem Abschnitt verwerfen?')) return false;
        clearTimeout(this.timer); ++this.generation; this.dirty = false;
        if (restore) { this.sectionKey = ''; this.frame.load(this.savedUrl()); }
        return true;
    }
    changed() {
        this.dirty = true; this.saveStatus('Ungespeicherte Änderungen.');
        clearTimeout(this.timer); this.timer = setTimeout(() => this.refresh(), REFRESH_DELAY);
    }
    /** Renders the unsaved section as a private preview; invalid input only reports, it never blocks typing. */
    async refresh() {
        clearTimeout(this.timer); const generation = ++this.generation;
        let body;
        try { body = previewBody({ kind: 'section', key: this.page.key, locale: this.page.locale, section: this.sectionKey }, this.form.payload(this.page)); }
        catch (error) { return this.frameStatus(`Ansicht nicht aktualisiert: ${error.message}`, true); }
        this.frameStatus('Ansicht wird aktualisiert …');
        try {
            const data = await this.api.request('/api/v1/admin/preview', body, {}, 30000);
            if (generation === this.generation) this.frame.load(`${data.url}?visual=1`);
        } catch (error) {
            if (generation === this.generation) this.frameStatus(`Ansicht nicht aktualisiert: ${[error.message, ...Object.values(error.fields || {}).slice(0, 2)].join(' ')}`, true);
        }
    }
    saveStatus(text, failed = false) {
        const status = this.get('save-status'); status.textContent = text;
        status.classList.toggle('field-error', failed);
    }
    async save() {
        if (this.saving || !this.page.canEdit || !this.sectionKey) return;
        const fields = this.form.validate();
        if (Object.keys(fields).length) { this.reveal(fields); return this.saveStatus('Bitte die markierten Felder korrigieren.', true); }
        let payload;
        try { payload = this.form.payload(this.page); } catch (error) { return this.saveStatus(error.message, true); }
        const key = this.sectionKey; clearTimeout(this.timer); ++this.generation;
        this.saving = true; this.form.access(true); this.form.errors(); this.saveStatus('Abschnitt wird gespeichert …');
        try {
            const page = await this.api.request(`/api/v1/admin/content/${this.page.key}/sections/${key}?locale=${encodeURIComponent(this.page.locale)}`, payload, {}, 300000);
            this.page = page; this.dirty = false; this.saved = true;
            const section = page.sections.find(item => item.key === key);
            this.form.render(section.definitions, page.canEdit, section.values, page.media || []);
            this.saveStatus('Gespeichert. Die Änderungen sind auf der Website sichtbar.');
            this.frame.load(this.savedUrl());
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {});
            this.reveal(error.fields || {}); this.saveStatus(error.message, true);
        } finally { this.saving = false; this.form.access(false); }
    }
}

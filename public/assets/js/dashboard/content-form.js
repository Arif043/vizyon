import { tagInfo } from './tag-info.js';

/** Fixed notes appended to a field's own help, independent of the website's content definition. */
const fieldNotes = { 'seo.robots': 'noindex wirkt nur, wenn robots.txt diese Seite nicht sperrt: Gesperrte Seiten lesen Suchmaschinen nicht.' };

/** Renders only fields explicitly editable in the current page definition. */
export class ContentForm {
    constructor(root, reveal = () => {}) { this.root = root; this.controls = new Map(); this.reveal = reveal; }
    get(id) { return this.root.querySelector(`#content-${id}`); }

    render(data) {
        this.get('form').hidden = data.restricted === true;
        this.get('section-list').hidden = this.get('draft-hint').hidden = data.restricted === true;
        this.controls.clear();
        this.clearFields('fields', 'Seitentitel'); this.clearFields('seo-fields', 'SEO-Einstellungen');
        if (data.titleDefinition) this.field('title', data.titleDefinition, data.values.title || '');
        else this.notice(`Kein editierbarer Seitentitel konfiguriert. Website-Standardtitel: ${data.defaultTitle || 'Nicht festgelegt'}`);
        if (Object.keys(data.seoFields).length) {
            for (const [key, definition] of Object.entries(data.seoFields)) this.field(`seo.${key}`, definition, data.values.seo[key] || '');
        } else this.notice('Keine editierbaren SEO-Textfelder konfiguriert.', 'seo-fields');
        if (data.additionalSeoFields) this.notice('Weitere SEO-Elementtypen benötigen den zukünftigen Elementeditor.', 'seo-fields');
        this.get('readonly').hidden = data.restricted === true || data.canEdit && data.languageAvailable !== false;
        this.get('readonly').textContent = data.languageAvailable === false
            ? 'Für diese Sprache ist die Seite nicht konfiguriert. Bitte eine andere Inhaltssprache auswählen.'
            : 'Deine Gruppe kann Inhalte ansehen, aber nicht bearbeiten.';
        this.get('save').hidden = !data.canEdit || !data.titleDefinition;
        this.get('seo-save').hidden = !data.canEdit || Object.keys(data.seoFields).length === 0;
        this.get('seo-readonly').hidden = data.canEdit;
        this.get('title-readonly').hidden = data.canEdit;
        this.row('title-open', !data.titleDefinition);
        for (const kind of ['title', 'seo']) this.get(`${kind}-open`).href = `#content/${data.key}/${kind}`;
        this.summary(data);
        this.access(data.canEdit, false);
    }

    /** Hides a settings row together with its page link when the config funnels nothing to edit. */
    row(id, hidden) {
        const link = this.get(id); link.hidden = hidden;
        if (link.parentElement) link.parentElement.hidden = hidden;
    }

    clearFields(id, label) {
        const legend = document.createElement('legend'); legend.className = 'sr-only'; legend.textContent = label;
        this.get(id).replaceChildren(legend);
    }

    summary(data) {
        this.get('title-summary').textContent = data.values.title || `Website-Standardtitel: ${data.defaultTitle || 'Nicht festgelegt'}`;
        const fields = Object.keys(data.seoFields);
        const filled = fields.filter(key => (data.values.seo[key] || '').trim() !== '').length;
        this.get('seo-summary').textContent = fields.length ? `${filled} von ${fields.length} SEO-Feldern ausgefüllt.` : 'Keine editierbaren SEO-Textfelder konfiguriert.';
        this.row('seo-open', fields.length === 0 && !data.additionalSeoFields);
    }

    notice(message, target = 'fields') {
        const hint = document.createElement('p');
        hint.className = 'general-hint'; hint.textContent = message;
        this.get(target).append(hint);
    }

    field(path, definition, value) {
        const id = `content-field-${path.replaceAll('.', '-')}`;
        const wrapper = document.createElement('div'); wrapper.className = 'general-field';
        const label = document.createElement('label'); label.htmlFor = id; label.textContent = definition.label;
        const rules = definition.validation || {};
        const field = document.createElement(rules.allowedValues ? 'select' : definition.multiline ? 'textarea' : 'input');
        field.id = id;
        if (rules.allowedValues) this.options(field, rules.allowedValues);
        else { field.maxLength = rules.maxLength ?? 10000; if (!definition.multiline) field.type = 'text'; }
        field.value = value;
        const error = document.createElement('p'); error.id = `${id}-error`; error.className = 'field-error'; error.hidden = true;
        field.setAttribute('aria-describedby', `${id}-hint ${error.id}`);
        const hint = document.createElement('p'); hint.id = `${id}-hint`; hint.className = 'general-hint';
        hint.textContent = [definition.help || (path === 'title' ? `Leer lassen, um den Website-Standardtitel zu verwenden.` : 'Änderungen gelten nach dem Speichern.'), fieldNotes[path]].filter(Boolean).join(' ');
        wrapper.append(...(tagInfo(field, label, path.replace(/^seo\./, '')) ?? [label]), field, hint, error);
        this.get(path.startsWith('seo.') ? 'seo-fields' : 'fields').append(wrapper);
        this.controls.set(path, { field, error, label: definition.label });
    }

    options(field, values) {
        for (const value of ['', ...values]) {
            const option = document.createElement('option'); option.value = value; option.textContent = value || 'Nicht festgelegt'; field.append(option);
        }
    }

    access(canEdit, busy) {
        this.get('fields').disabled = this.get('seo-fields').disabled = !canEdit || busy;
        this.get('save').disabled = this.get('seo-save').disabled = busy;
    }

    payload(data) {
        const seo = {};
        for (const [key, { field }] of this.controls) if (key.startsWith('seo.')) seo[key.slice(4)] = field.value;
        return { title: this.controls.get('title')?.field.value || '', seo, version: data.values.version, schemaHash: data.schemaHash };
    }

    errors(fields = {}) {
        const list = this.get('error-fields'); list.replaceChildren();
        for (const { field, error } of this.controls.values()) { field.removeAttribute('aria-invalid'); error.hidden = true; }
        for (const [path, message] of Object.entries(fields)) {
            const control = this.controls.get(path);
            if (!control) continue;
            control.field.setAttribute('aria-invalid', 'true'); control.error.textContent = message; control.error.hidden = false;
            const item = document.createElement('li'); const link = document.createElement('a');
            link.href = `#${control.field.id}`; link.textContent = `${control.label}: ${message}`;
            link.addEventListener('click', event => { event.preventDefault(); this.reveal(path); control.field.focus(); });
            item.append(link); list.append(item);
        }
    }
}

/** Renders only fields explicitly editable in the current page definition. */
export class ContentForm {
    constructor(root) { this.root = root; this.controls = new Map(); }
    get(id) { return this.root.querySelector(`#content-${id}`); }

    render(data) {
        this.controls.clear();
        const fieldset = this.get('fields');
        fieldset.replaceChildren();
        const legend = document.createElement('legend'); legend.className = 'sr-only';
        legend.textContent = 'Seitentitel und SEO'; fieldset.append(legend);
        if (data.titleDefinition) this.field('title', data.titleDefinition, data.values.title || '');
        else this.notice(`Kein editierbarer Seitentitel konfiguriert. Website-Standardtitel: ${data.defaultTitle || 'Nicht festgelegt'}`);
        if (Object.keys(data.seoFields).length) {
            const title = document.createElement('h3');
            title.textContent = 'Seitenspezifisches SEO';
            fieldset.append(title);
            for (const [key, definition] of Object.entries(data.seoFields)) this.field(`seo.${key}`, definition, data.values.seo[key] || '');
        } else this.notice('Keine editierbaren SEO-Textfelder konfiguriert.');
        if (data.additionalSeoFields) this.notice('Weitere SEO-Elementtypen benötigen den zukünftigen Elementeditor.');
        this.get('readonly').hidden = data.canEdit && data.languageAvailable !== false;
        this.get('readonly').textContent = data.languageAvailable === false
            ? 'Für diese Sprache ist die Seite nicht konfiguriert. Bitte eine andere Inhaltssprache auswählen.'
            : 'Deine Gruppe kann Inhalte ansehen, aber nicht bearbeiten.';
        this.get('save').hidden = !data.canEdit || data.languageAvailable === false || this.controls.size === 0;
        this.access(data.canEdit, false);
    }

    notice(message) {
        const hint = document.createElement('p');
        hint.className = 'general-hint'; hint.textContent = message;
        this.get('fields').append(hint);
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
        hint.textContent = definition.help || (path === 'title' ? `Leer lassen, um den Website-Standardtitel zu verwenden.` : 'Leere Entwurfswerte sind erlaubt.');
        wrapper.append(label, field, hint, error);
        this.get('fields').append(wrapper);
        this.controls.set(path, { field, error, label: definition.label });
    }

    options(field, values) {
        for (const value of ['', ...values]) {
            const option = document.createElement('option'); option.value = value; option.textContent = value || 'Nicht festgelegt'; field.append(option);
        }
    }

    access(canEdit, busy) { this.get('fields').disabled = !canEdit || busy; this.get('save').disabled = busy; }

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
            link.addEventListener('click', event => { event.preventDefault(); control.field.focus(); });
            item.append(link); list.append(item);
        }
    }
}

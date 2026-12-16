import { elementNode, elementError, linkError } from './element-core.js';
import { downloadChoices, fillChoices } from './download-choices.js';

/** Generates linked labels, helper text and blur-based error feedback. */
export class ElementFields {
    constructor(editor) { this.editor = editor; }
    field(host, entry, key, label, options = {}) {
        const wrapper = elementNode('div', '', 'general-field');
        const id = `element-${entry.id}-${key}`;
        const caption = elementNode('label', label); caption.htmlFor = id;
        if (options.required) caption.append(elementNode('span', ' · Pflichtfeld', 'field-required'));
        const input = this.input(entry, key, options, id);
        if (options.required) input.setAttribute('aria-required', 'true');
        const { hint, error, validate } = this.feedback(input, options);
        const path = entry.path + (key === 'value' ? entry.kind === 'link' ? '.url' : '' : key === 'file' ? '' : '.' + key);
        this.editor.controls.set(path, { input, error, validate, label });
        input.addEventListener('blur', validate);
        if (input.type !== 'file') input.addEventListener('input', () => {
            if (!this.editor.canEdit) return;
            entry[key] = input.value; this.editor.changed(); if (!error.hidden) validate();
        });
        let control = input;
        if (input.type === 'file') {
            const picker = elementNode('span', '', 'media-file-picker');
            input.className = 'media-file-input';
            picker.append(input, elementNode('span', options.fileLabel || 'Datei auswählen', 'button button-secondary'));
            control = elementNode('div', '', 'media-actions'); control.append(picker, ...(options.actions || []));
        }
        wrapper.append(caption, control, hint, error); host.append(wrapper);
        return { input, error, validate };
    }
    input(entry, key, options, id) {
        const input = elementNode(options.multiline ? 'textarea' : options.values ? 'select' : 'input');
        input.id = id; input.name = id;
        if (options.values) {
            for (const value of ['', ...options.values]) { const option = elementNode('option', value || 'Nicht festgelegt'); option.value = value; input.append(option); }
        } else if (!options.multiline) input.type = options.type || 'text';
        for (const attribute of ['min', 'max', 'step', 'maxLength', 'accept', 'multiple', 'rows']) if (options[attribute] !== undefined) input[attribute] = options[attribute];
        if (input.type !== 'file') input.value = entry[key] || '';
        return input;
    }
    feedback(input, options) {
        const id = input.id;
        const hint = elementNode('p', options.help || '', 'general-hint'); hint.id = `${id}-hint`; hint.hidden = !options.help;
        const error = elementNode('p', '', 'field-error'); error.id = `${id}-error`; error.hidden = true; error.setAttribute('aria-live', 'polite');
        input.setAttribute('aria-describedby', `${hint.id} ${error.id}`);
        const validate = () => {
            const message = options.validate?.(input.value) || (input.validity?.badInput ? 'Bitte einen gültigen Wert eingeben.' : '');
            this.error(input, error, message); return message;
        };
        return { hint, error, validate };
    }
    error(input, error, message) {
        error.textContent = message; error.hidden = !message;
        if (message) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    }
    scalar(host, definition, entry) {
        const rules = definition.validation || {};
        if (definition.type === 'text' && rules.format === 'download') return this.download(host, definition, entry);
        const type = definition.type === 'text' ? { email: 'email', phone: 'tel' }[rules.format] || 'text' : definition.type;
        this.field(host, entry, 'value', definition.label, { type, help: definition.help, required: definition.required, multiline: definition.multiline, values: rules.allowedValues,
            min: rules.minimum, max: rules.maximum, step: definition.type === 'number' ? rules.integer ? '1' : 'any' : undefined,
            maxLength: definition.type === 'text' ? rules.maxLength ?? 10000 : undefined, rows: 4,
            validate: value => this.editor.live && definition.required && !value.trim() ? 'Dieses Feld ist erforderlich.' : elementError(definition, value) });
    }
    /** A choice of the download offers; the saved value is the offer's ID. */
    download(host, definition, entry) {
        const { input } = this.field(host, entry, 'value', definition.label, { help: definition.help || 'Eine Datei aus „Downloads“.', required: definition.required, values: entry.value ? [entry.value] : [],
            validate: value => this.editor.live && definition.required && !value ? 'Dieses Feld ist erforderlich.' : elementError(definition, value) });
        input.setAttribute('aria-busy', 'true');
        downloadChoices(this.editor.basePath || '').then(offers => fillChoices(input, offers, entry.value || '')).catch(() => {
            const hint = host.querySelector(`#${input.id}-hint`); hint.hidden = false;
            hint.textContent = `${definition.help ? definition.help + ' ' : ''}Die Liste der Downloads konnte nicht geladen werden. Bitte die Seite neu laden.`;
        }).finally(() => input.removeAttribute('aria-busy'));
    }
    link(host, definition, entry) {
        this.field(host, entry, 'value', 'Link-Adresse', { help: definition.help || 'Vollständige URL oder interner Pfad ab /.', maxLength: 2048, validate: value => linkError(definition, value) });
        this.field(host, entry, 'label', 'Link-Beschriftung', { maxLength: 10000, validate: value => elementError({ type: 'text' }, value) });
    }
}

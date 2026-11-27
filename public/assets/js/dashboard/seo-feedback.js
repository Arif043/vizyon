import { fields, localized, validateSeo } from './seo-validation.js';
import { attachTagInfo } from './tag-info.js';
const controls = { ...fields, preview: 'seo-preview', logo: 'seo-logo' };
/** New image: file name until saving creates its URL; otherwise the saved image URL, unless marked for removal. */
const imageValue = (editor, slot, field) => {
    if (field.files?.[0]) return `${field.files[0].name} (URL entsteht beim Speichern)`;
    const url = editor.get(`seo-remove-${slot}`)?.checked ? '' : editor.context?.seoMedia?.[slot]?.url || '';
    return url && globalThis.location ? new URL(url, globalThis.location.origin).href : url;
};

/** Inline errors plus a keyboard-accessible summary, preserving all locale drafts. */
export class SeoFeedback {
    constructor(editor) {
        this.editor = editor;
        this.errors = {};
        this.presented = false;
        for (const [key, id] of Object.entries(controls)) {
            const field = editor.get(id);
            attachTagInfo(field, key, ['preview', 'logo'].includes(key) ? () => imageValue(editor, key, field) : undefined);
            field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), `${id}-error`].filter(Boolean).join(' '));
            field.addEventListener('blur', () => this.validateField(key));
            field.addEventListener('change', () => { if (['preview', 'logo'].includes(key)) this.validateField(key); });
            field.addEventListener('input', () => { if (this.errors[this.path(key)]) this.validateField(key); });
        }
    }

    path(key) { return this.editor.locale && localized.includes(key) ? `translations.${this.editor.locale}.${key}` : key; }

    collect() {
        const errors = validateSeo(this.editor.values());
        for (const slot of ['preview', 'logo']) {
            const file = this.editor.get(controls[slot]).files?.[0];
            if (file?.size > 20 * 1024 * 1024) errors[slot] = 'Bitte ein Bild mit maximal 20 MB auswählen.';
            else if (file?.type && !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) errors[slot] = 'Nur PNG, JPEG oder WebP, kein Video oder SVG.';
        }
        return errors;
    }

    validateField(key) {
        const path = this.path(key);
        const message = this.collect()[path];
        if (message) this.errors[path] = message;
        else delete this.errors[path];
        this.render();
    }

    validateAll() {
        this.errors = this.collect();
        this.presented = true;
        this.render();
        if (Object.keys(this.errors).length) {
            this.editor.get('seo-error').focus();
            return false;
        }
        return true;
    }

    server(errors = {}) {
        this.errors = { ...errors };
        this.presented = Object.keys(errors).length > 0;
        this.render();
    }

    clear() { this.errors = {}; this.presented = false; this.render(); }

    render() {
        for (const [key, id] of Object.entries(controls)) {
            const field = this.editor.get(id);
            const error = this.editor.get(`${id}-error`);
            const message = this.errors[this.path(key)];
            if (message) field.setAttribute('aria-invalid', 'true');
            else field.removeAttribute('aria-invalid');
            error.textContent = message || '';
            error.hidden = !message;
        }
        const list = this.editor.get('seo-error-links');
        list.replaceChildren();
        if (!this.presented) return;
        for (const [path, message] of Object.entries(this.errors)) this.item(list, path, message);
        this.editor.get('seo-error').hidden = Object.keys(this.errors).length === 0;
        this.editor.get('seo-retry').hidden = true;
        this.editor.get('seo-error-message').textContent = 'Bitte die markierten Felder korrigieren. Es wurde nichts gespeichert.';
    }

    item(list, path, message) {
        const key = path.split('.').at(-1);
        const id = controls[key];
        const item = document.createElement('li');
        const label = id ? this.editor.root.querySelector(`label[for="${id}"]`)?.textContent || key : 'Sprachvariante';
        const prefix = path.startsWith('translations.') ? ` (${path.split('.')[1]})` : '';
        const link = document.createElement('a');
        link.href = '#' + (id || 'seo-locale');
        link.textContent = `${label}${prefix}: ${message}`;
        link.addEventListener('click', event => { event.preventDefault(); this.focus(path, key, id); });
        item.append(link);
        list.append(item);
    }

    focus(path, key, id) {
        this.editor.values();
        if (id && localized.includes(key)) {
            this.editor.locale = path.startsWith('translations.') ? path.split('.')[1] : '';
            this.editor.get('seo-locale').value = this.editor.locale;
            this.editor.renderFields();
        }
        const field = this.editor.get(id || 'seo-locale');
        const details = field.closest?.('details');
        if (details) details.open = true;
        field.focus();
    }
}

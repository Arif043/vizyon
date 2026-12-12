import { SettingsSection } from './settings-section.js';

const element = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
};

/** Edits subjects and texts of the CMS e-mails per text language (German, English), with placeholders and defaults. */
export class MailTextsSettings extends SettingsSection {
    constructor(root, api) {
        super(root, api, 'mail-texts', '/api/v1/admin/settings/mail-texts');
        this.successMessage = 'E-Mail-Texte gespeichert.';
        this.drafts = {};
        this.language = null;
        this.get('language').addEventListener('change', () => {
            this.keepDraft();
            this.language = this.get('language').value;
            this.fill();
        });
        this.get('list').addEventListener('input', () => {
            this.clearErrors();
            this.get('success').hidden = true;
        });
    }

    read() { return this.api.request(this.route); }

    render(data) {
        this.data = data;
        const previous = this.saving ? this.drafts : {};
        this.drafts = structuredClone(data.texts);
        for (const [code, draft] of Object.entries(previous)) if (code !== this.language && code in this.drafts) this.drafts[code] = draft;
        const codes = data.languages.map(language => language.code);
        if (!codes.includes(this.language)) this.language = codes[0];
        const select = this.get('language');
        select.replaceChildren(...data.languages.map(language => element('option', { value: language.code, textContent: language.label })));
        select.value = this.language;
        this.get('language-field').hidden = data.languages.length < 2;
        this.get('language-hint').textContent = 'Deutsche Texte gelten für deutschsprachige Seiten, englische für alle anderen Sprachen. Speichern sichert die gewählte Sprache.';
        if (!this.built) this.build(data.mails);
        this.fill();
    }

    /** Creates one group per mail once; values are filled per language. */
    build(mails) {
        this.built = true;
        this.get('list').replaceChildren(...mails.map(mail => {
            const group = element('fieldset', { className: 'mail-text' }, element('legend', { textContent: mail.label }),
                element('p', { className: 'general-hint', textContent: mail.hint }));
            for (const field of mail.fields) {
                const id = `mail-texts-${mail.key.replace('.', '-')}-${field.name}`;
                const input = element(field.multiline ? 'textarea' : 'input', { id, maxLength: field.maxLength, autocomplete: 'off' });
                if (field.multiline) input.rows = 4; else input.type = 'text';
                input.dataset.field = `${mail.key}.${field.name}`;
                input.dataset.mail = mail.key;
                input.dataset.name = field.name;
                const placeholders = field.placeholders.map(p => `${p.token} ${p.label}`).join(', ');
                const hint = element('p', { id: `${id}-hint`, className: 'general-hint',
                    textContent: (placeholders ? `Platzhalter: ${placeholders}.` : 'Keine Platzhalter.') + (field.required.length ? ` Pflicht: ${field.required.join(', ')}.` : '') });
                const error = element('p', { id: `${id}-error`, className: 'field-error', hidden: true });
                input.setAttribute('aria-describedby', `${id}-hint ${id}-error`);
                group.append(element('div', { className: 'general-field' }, element('label', { htmlFor: id, textContent: field.label }), input, hint, error));
            }
            const reset = element('button', { type: 'button', className: 'button button-secondary', textContent: 'Standardtext einsetzen' });
            reset.addEventListener('click', () => {
                if (!this.admin || this.busy) return;
                for (const input of group.querySelectorAll('[data-field]')) input.value = this.data.defaults[this.language][input.dataset.mail][input.dataset.name];
                this.clearErrors();
                this.get('success').hidden = true;
                group.querySelector('[data-field]').focus();
            });
            group.append(element('div', { className: 'preferences-actions' }, reset));
            return group;
        }));
    }

    fill() {
        const texts = this.drafts[this.language] ?? {};
        for (const input of this.get('list').querySelectorAll('[data-field]')) input.value = texts[input.dataset.mail]?.[input.dataset.name] ?? '';
        this.clearErrors();
    }

    keepDraft() {
        if (!this.language) return;
        this.drafts[this.language] = this.values();
    }

    values() {
        const texts = {};
        for (const input of this.get('list').querySelectorAll('[data-field]')) {
            (texts[input.dataset.mail] ??= {})[input.dataset.name] = input.value;
        }
        return texts;
    }

    payload() {
        this.keepDraft();
        return { language: this.language, texts: this.values() };
    }
}

/** A new funnel: choose the kind and a name; the path then stands with default templates and addresses. */
import { CONSENT } from './funnel-form.js';

const NEWSLETTER = 'Ja, ich möchte den Newsletter. Abmelden kann ich mich jederzeit.';

/** The settings a new funnel of a kind starts with; it is a draft until the switch is flipped. */
export function newFunnel(kind, name, locale) {
    const signUp = kind === 'newsletter';
    return { version: 0, title: name, description: '', locale, requiresEmail: true, published: false,
        newsletterOnly: kind !== 'file', application: kind === 'application', sale: kind === 'sale', newsletterExchange: signUp,
        consentText: CONSENT[kind], newsletterText: signUp ? NEWSLETTER : '' };
}

export class FunnelCreate {
    constructor(owner) {
        this.owner = owner;
        this.get = owner.get;
        this.get('create').addEventListener('submit', event => { event.preventDefault(); this.submit(); });
        this.get('create').addEventListener('change', () => this.access());
    }

    get kind() {
        return ['file', 'newsletter', 'application', 'sale'].find(kind => this.get(`create-kind-${kind}`).checked) ?? 'file';
    }

    /** Empties the form and chooses a kind. */
    render(data, kind = 'file') {
        this.get('create-name').value = '';
        this.get('create-file').value = '';
        this.get(`create-kind-${kind}`).checked = true;
        this.get('create-file').setAttribute('accept', data.extensions.map(extension => `.${extension}`).join(','));
        this.errors();
        this.access();
    }

    access() {
        this.get('create-file-field').hidden = this.kind !== 'file';
    }

    errors(messages = {}) {
        for (const [key, id] of [['title', 'create-name'], ['file', 'create-file']]) {
            const error = this.get(`${id}-error`);
            error.textContent = messages[key] ?? '';
            error.hidden = !messages[key];
            if (messages[key]) this.get(id).setAttribute('aria-invalid', 'true'); else this.get(id).removeAttribute('aria-invalid');
        }
    }

    submit() {
        const { data } = this.owner;
        const name = this.get('create-name').value.trim();
        const file = this.kind === 'file' ? this.get('create-file').files?.[0] : null;
        const missing = { ...(name ? {} : { title: 'Bitte einen Namen eintragen.' }), ...(this.kind === 'file' && !file ? { file: 'Bitte eine Datei auswählen.' } : {}) };
        this.errors(missing);
        if (Object.keys(missing).length) return;
        let body = newFunnel(this.kind, name, data.defaultLocale ?? data.locales[0]);
        if (file) {
            const form = new FormData();
            form.append('payload', JSON.stringify(body));
            form.append('file', file);
            body = form;
        }
        const known = data.funnels.map(funnel => funnel.id);
        return this.owner.write('', body, 'Funnel angelegt.', { retry: () => this.submit(), fields: messages => this.errors(messages),
            next: answer => `#funnels/${answer.funnels.find(funnel => !known.includes(funnel.id)).id}` });
    }
}

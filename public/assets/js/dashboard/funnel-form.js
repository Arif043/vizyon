import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { FunnelPageForm } from './funnel-page-form.js';

const fields = ['heading', 'description', 'locale', 'consentText', 'newsletterText', 'file', 'preview', 'previewAlt'];
const languageNames = new Intl.DisplayNames(['de'], { type: 'language' });
const defaultConsent = 'Wir verwenden deine E-Mail-Adresse nur, um dir den Download-Link zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Mehr dazu in unserer Datenschutzerklärung.';
const saleConsent = 'Wir verwenden deine Angaben, um deine Bestellung abzuwickeln. Mehr dazu in unserer Datenschutzerklärung.';
const applicationConsent = 'Wir verwenden deine Angaben, um dir die Fallstudie zu schicken und deine Anfrage zu bearbeiten. Mehr dazu in unserer Datenschutzerklärung.';
// In a newsletter exchange the address also goes to the newsletter, so "only for the link" would be wrong.
const signUpConsent = 'Wir verwenden deine E-Mail-Adresse, um dir unseren Newsletter zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Vom Newsletter kannst du dich jederzeit abmelden. Mehr dazu in unserer Datenschutzerklärung.';
const exchangeConsent = 'Wir verwenden deine E-Mail-Adresse, um dir den Download-Link und unseren Newsletter zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Vom Newsletter kannst du dich jederzeit abmelden. Mehr dazu in unserer Datenschutzerklärung.';

/** Formats bytes as "1,2 MB". */
export function fileSize(bytes) {
    const [value, unit] = bytes >= 1048576 ? [bytes / 1048576, 'MB'] : [Math.max(bytes / 1024, 0.1), 'KB'];
    return `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 }).format(value)} ${unit}`;
}

const NEW_TITLES = { file: 'Neuer Funnel mit Datei', newsletter: 'Neuer Funnel: Newsletter-Anmeldung', application: 'Neuer Funnel: Bewerbung', sale: 'Neuer Funnel: Verkauf', free: 'Neuer freier Download' };
const SECTION_TITLES = { offer: 'Angebot', page: 'Formular und Seite' };

/** The one form of a funnel, in the modes "new" (minimal), "offer" and "page" (funnel settings) and "free" (download without a form). */
export class FunnelForm {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.page = new FunnelPageForm(owner.get);
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => this.changed());
        this.get('form').addEventListener('change', () => { this.changed(); this.access(); });
        this.get('file').addEventListener('change', () => this.selected());
        this.get('preview').addEventListener('change', () => { this.removePreview = false; this.previewState(); });
        this.get('preview-remove').addEventListener('click', () => { this.removePreview = true; this.get('preview').value = ''; this.changed(); this.previewState(); });
        this.get('delete').addEventListener('click', () => this.remove());
    }
    changed() { this.dirty = true; this.get('form-dirty').hidden = false; }
    /** Shows the form for {mode, funnel, signUp}; values the user typed stay while the same funnel is open. */
    render(data, { mode, funnel, signUp: fileless, application = false, sale = false }) {
        const signUp = fileless && !application && !sale;
        const same = this.dirty && this.mode === mode && this.current?.id === funnel?.id && this.signUp === signUp && this.application === application && this.sale === sale;
        this.mode = mode; this.signUp = signUp; this.application = application; this.sale = sale; this.get('form').dataset.mode = mode;
        this.get('form').dataset.kind = application || sale ? 'application' : signUp ? 'newsletter' : 'file';
        if (!same) this.fill(data, funnel);
    }
    fill(data, funnel) {
        this.current = funnel; this.dirty = false; this.get('form-dirty').hidden = true; this.errors();
        this.get('title').textContent = this.titleText(funnel);
        this.get('current').textContent = funnel?.file ? `Aktuelle Datei: ${funnel.file.name} (${fileSize(funnel.file.size)}). Eine neue Datei ersetzt sie.` : 'Noch keine Datei ausgewählt.';
        this.get('file').value = ''; this.selected();
        this.get('preview').value = ''; this.removePreview = false; this.get('previewAlt').value = funnel?.previewAlt ?? ''; this.previewState();
        this.get('file').setAttribute('accept', data.extensions.map(extension => `.${extension}`).join(','));
        this.get('file-help').textContent = `Erlaubt: ${data.extensions.join(', ')}. Höchstens ${fileSize(data.maxBytes)}.`;
        this.get('locale').replaceChildren(...data.locales.map(locale => Object.assign(elementNode('option', languageNames.of(locale)), { value: locale })));
        this.get('locale').value = funnel?.locale ?? data.defaultLocale ?? data.locales[0] ?? '';
        this.get('heading').value = funnel?.title ?? ''; this.get('description').value = funnel?.description ?? '';
        this.choices(funnel);
        this.get('published').checked = funnel?.published ?? false; this.get('delete').hidden = !funnel || this.mode === 'page';
        this.get('delete').textContent = this.signUp || this.application || this.sale ? 'Funnel löschen' : this.mode === 'free' ? 'Datei löschen' : 'Funnel und Datei löschen';
        this.get('save').textContent = this.mode === 'new' ? 'Funnel anlegen' : 'Speichern';
        this.get('embed').textContent = funnel ? this.embed(funnel) : '';
        this.page.fill(data, funnel);
        this.access();
    }
    titleText(funnel) {
        if (this.mode === 'offer' || this.mode === 'page') return SECTION_TITLES[this.mode];
        return funnel ? funnel.title : NEW_TITLES[this.mode === 'free' ? 'free' : this.application ? 'application' : this.sale ? 'sale' : this.signUp ? 'newsletter' : 'file'];
    }
    choices(funnel) {
        const free = funnel ? !funnel.requiresEmail : this.mode === 'free';
        this.get('signUpByButton').checked = funnel?.signUpByButton === true;
        const chosen = this.signUp || funnel?.newsletterExchange ? 'access-newsletter' : free ? 'access-free' : 'access-email';
        for (const name of ['access-newsletter', 'access-email', 'access-free']) this.get(name).checked = name === chosen;
        this.get('consentText').value = funnel ? funnel.consentText : this.application ? applicationConsent : this.sale ? saleConsent : this.signUp ? signUpConsent : defaultConsent; this.get('newsletterText').value = funnel?.newsletterText ?? '';
    }
    /** Where visitors find the form of this funnel. */
    embed(funnel) {
        const language = languageNames.of(funnel.locale ?? 'de-DE');
        const block = this.signUp ? 'Newsletter-Baustein' : 'Download-Baustein';
        return `Das Formular erscheint im ${block} der Website für ${language}. Nur dieses Angebot zeigen: $downloadOffer = '${funnel.id}'.${this.page.hint(funnel)}`;
    }
    access() {
        const exchange = this.signUp || this.get('access-newsletter').checked; this.get('consent-fields').hidden = !this.signUp && this.get('access-free').checked;
        this.get('button-choice').hidden = !exchange; const button = exchange && this.get('signUpByButton').checked;
        const consent = this.get('consentText'); // Swaps only an untouched default text, never one the user wrote.
        if (!this.signUp && consent.value === (exchange ? defaultConsent : exchangeConsent)) consent.value = exchange ? exchangeConsent : defaultConsent;
        this.get('newsletterText-label').textContent = exchange ? 'Newsletter-Anmeldung · Pflichtfeld' : 'Newsletter-Einwilligung (optional)';
        this.get('newsletterText-help').textContent = button
            ? 'Steht klein unter dem Button, wer absendet, meldet sich an. Nenne Newsletter, Inhalte und Abmeldung, z. B. „Du bekommst zusätzlich meinen Newsletter. Abmeldung jederzeit möglich.“'
            : this.signUp
            ? 'Das einzige Häkchen im Formular, Besucher müssen es setzen. Nenne den Newsletter, seine Inhalte und die Abmeldung.'
            : exchange
            ? 'Das einzige Häkchen im Formular, Besucher müssen es setzen. Nenne Newsletter, Inhalte, Abmeldung und die Datei als Dankeschön.'
            : 'Erscheint als eigenes, freiwilliges Häkchen. Leer lassen, wenn du keinen Newsletter anbietest. Gültig erst nach Bestätigung der Adresse.';
        this.get('consentText-help').textContent = `${button ? 'Steht klein unter dem Anmeldetext, gern kurz.' : exchange ? 'Steht als Text unter dem Häkchen.' : 'Besucher bestätigen ihn per Häkchen.'} Nenne Zweck und Speicherdauer und verweise auf die Datenschutzerklärung.`;
    }
    /** Shows the saved preview, the chosen image or that the preview goes on saving. */
    previewState() {
        const saved = this.current?.preview && !this.removePreview ? this.current.preview : null; const chosen = this.get('preview').files?.[0];
        const image = this.get('preview-image'); image.hidden = !saved || !!chosen;
        if (saved) { image.src = `${this.owner.api?.basePath ?? ''}${saved.path}`; image.width = saved.width; image.height = saved.height; }
        this.get('preview-current').textContent = this.removePreview ? 'Das Bild wird beim Speichern entfernt.' : saved ? 'Aktuelles Vorschaubild. Ein neues Bild ersetzt es.' : 'Noch kein Vorschaubild.';
        this.get('preview-selected').textContent = chosen ? `Ausgewählt: ${chosen.name} (${fileSize(chosen.size)})` : '';
        this.get('preview-label').textContent = saved || chosen ? 'Anderes Bild auswählen' : 'Bild auswählen';
        this.get('preview-remove').hidden = !saved;
    }
    selected() {
        const file = this.get('file').files?.[0];
        this.get('file-selected').textContent = file ? `Ausgewählt: ${file.name} (${fileSize(file.size)})` : '';
        this.get('current').hidden = !this.current && !!file; // "Noch keine Datei ausgewählt." would contradict the chosen file.
        this.get('file-label').textContent = this.current || file ? 'Andere Datei auswählen' : 'Datei auswählen';
    }
    payload() {
        const values = { version: this.current?.version ?? 0, title: this.get('heading').value, description: this.get('description').value,
            locale: this.get('locale').value, newsletterOnly: this.signUp || this.application || this.sale, application: this.application, sale: this.sale, requiresEmail: this.signUp || this.application || this.sale || !this.get('access-free').checked,
            newsletterExchange: !this.application && !this.sale && (this.signUp || this.get('access-newsletter').checked),
            signUpByButton: (this.signUp || this.get('access-newsletter').checked) && this.get('signUpByButton').checked,
            published: this.get('published').checked,
            consentText: this.get('consentText').value, newsletterText: this.get('newsletterText').value,
            previewAlt: this.get('previewAlt').value, removePreview: this.removePreview === true, page: this.page.payload() };
        const file = this.signUp || this.application || this.sale ? null : this.get('file').files?.[0]; const preview = this.get('preview').files?.[0];
        if (!file && !preview) return values;
        const form = new FormData(); form.append('payload', JSON.stringify(values));
        if (file) form.append('file', file);
        if (preview) form.append('preview', preview);
        return form;
    }
    errors(messages = {}) {
        for (const key of fields) {
            const message = (key === 'heading' ? messages.title : messages[key]) || ''; const error = this.get(`${key}-error`);
            error.textContent = message; error.hidden = !message;
            if (message) this.get(key).setAttribute('aria-invalid', 'true'); else this.get(key).removeAttribute('aria-invalid');
        }
        this.page.errors(messages);
    }
    save() {
        if (this.owner.saving) return;
        if (!this.signUp && !this.application && !this.sale && !this.current && !this.get('file').files?.[0]) { this.errors({ file: 'Bitte eine Datei auswählen.' }); this.get('file').focus(); return; }
        const known = this.owner.data.funnels.map(funnel => funnel.id); const editing = this.current;
        return this.owner.write(editing ? `/${editing.id}` : '', this.payload(), this.mode === 'new' ? 'Funnel angelegt.' : 'Gespeichert.', {
            retry: () => this.save(), fields: messages => this.errors(messages),
            next: data => this.next(data.funnels.find(funnel => (editing ? funnel.id === editing.id : !known.includes(funnel.id)))),
        });
    }
    /** The route after saving: a funnel, its settings or, without a form, the free download. */
    next(funnel) {
        if (!funnel) return '#funnels';
        if (!funnel.requiresEmail) return `#funnels/free/${funnel.id}`;
        return this.mode === 'offer' || this.mode === 'page' ? `#funnels/${funnel.id}/settings/${this.mode}` : `#funnels/${funnel.id}`;
    }
    async remove() {
        const funnel = this.current;
        const gone = this.signUp ? 'Die Anmeldung' : 'Die Datei';
        if (!funnel || this.owner.saving || !await dialogs.confirm(`„${funnel.title}“ löschen? ${gone} verschwindet von der Website, alte E-Mail-Links funktionieren nicht mehr. Kontakte bleiben erhalten.`)) return;
        this.dirty = false;
        await this.owner.write(`/${funnel.id}/delete`, { version: funnel.version }, 'Gelöscht.', { retry: () => this.remove(), next: () => '#funnels' });
    }
    busy(flag) { this.get('save').disabled = this.get('delete').disabled = flag; }
}

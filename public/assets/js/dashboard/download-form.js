import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { OfferPage } from './download-page-form.js';

const fields = ['heading', 'description', 'locale', 'consentText', 'newsletterText', 'reachTags', 'file', 'preview', 'previewAlt'];
const languageNames = new Intl.DisplayNames(['de'], { type: 'language' });
const tagHelp = 'Newsletter-Kontakte dieser Datei bekommen diese Tags, z. B. „Thema KI-Automatisierung“. Durch Komma getrennt, höchstens 5. Fehlende Tags legt Vizyon in Reach an.';
// Tags are created per Reach profile, so they need the token and the profile in the installation's settings.
const tagSetup = { false: ' Wirkt erst, wenn Hostinger Reach mit API-Token und Profil eingerichtet ist.', true: '' };

/** Splits "A, B" into trimmed names; empty entries are dropped. */
export function tagNames(text) { return text.split(',').map(name => name.trim()).filter(Boolean); }
const defaultConsent = 'Wir verwenden deine E-Mail-Adresse nur, um dir den Download-Link zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Mehr dazu in unserer Datenschutzerklärung.';
// In a newsletter exchange the address also goes to the newsletter, so "only for the link" would be wrong.
const signUpConsent = 'Wir verwenden deine E-Mail-Adresse, um dir unseren Newsletter zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Vom Newsletter kannst du dich jederzeit abmelden. Mehr dazu in unserer Datenschutzerklärung.';
const exchangeConsent = 'Wir verwenden deine E-Mail-Adresse, um dir den Download-Link und unseren Newsletter zu senden. Bestätigst du sie nicht, löschen wir sie nach 7 Tagen. Vom Newsletter kannst du dich jederzeit abmelden. Mehr dazu in unserer Datenschutzerklärung.';

/** Formats bytes as "1,2 MB". */
export function fileSize(bytes) {
    const [value, unit] = bytes >= 1048576 ? [bytes / 1048576, 'MB'] : [Math.max(bytes / 1024, 0.1), 'KB'];
    return `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 }).format(value)} ${unit}`;
}

/** List and form of the offered files. */
export class OfferEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.page = new OfferPage(owner.get);
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => this.changed());
        this.get('form').addEventListener('change', () => { this.changed(); this.access(); });
        this.get('file').addEventListener('change', () => this.selected());
        this.get('preview').addEventListener('change', () => { this.removePreview = false; this.previewState(); });
        this.get('preview-remove').addEventListener('click', () => { this.removePreview = true; this.get('preview').value = ''; this.changed(); this.previewState(); });
        this.get('delete').addEventListener('click', () => this.remove());
    }
    changed() { this.dirty = true; this.get('dirty').hidden = false; }
    render(data, id) {
        const offers = data.offers; this.get('split').dataset.view = id ? 'detail' : 'overview';
        const signUps = offers.filter(item => item.newsletterOnly).length; const files = offers.length - signUps;
        this.get('count').textContent = `${files} ${files === 1 ? 'Lead-Magnet' : 'Lead-Magnete'}${signUps ? ` · ${signUps} ${signUps === 1 ? 'Newsletter-Anmeldung' : 'Newsletter-Anmeldungen'}` : ''}`;
        this.get('empty').hidden = offers.length > 0;
        this.get('list').replaceChildren(...offers.map(offer => this.link(offer, id)));
        const create = id === 'new' || id === 'newsletter'; const offer = create ? null : offers.find(item => item.id === id);
        this.signUp = offer ? offer.newsletterOnly === true : id === 'newsletter'; this.get('form').dataset.kind = this.signUp ? 'newsletter' : 'file';
        this.get('form').hidden = !id || (!create && !offer);
        if (this.get('form').hidden) { this.dirty = false; return; }
        if (!(this.dirty && this.current?.id === offer?.id && this.filled === this.signUp)) this.fill(data, offer);
    }
    link(offer, active) {
        const anchor = elementNode('a', offer.title); anchor.href = `#downloads/${offer.id}`; anchor.dataset.downloadLink = '';
        const meta = elementNode('span', '', 'campaign-meta');
        const access = offer.newsletterExchange ? 'Gegen Newsletter' : offer.requiresEmail ? 'Gegen E-Mail' : 'Frei';
        const [one, many] = offer.newsletterOnly ? ['Anmeldung', 'Anmeldungen'] : ['Download', 'Downloads'];
        meta.append(this.chip(offer), elementNode('span', `${offer.newsletterOnly ? 'Newsletter-Anmeldung' : access} · ${offer.downloads} ${offer.downloads === 1 ? one : many} · ${languageNames.of(offer.locale)}`));
        anchor.append(meta); if (offer.id === active) anchor.setAttribute('aria-current', 'page');
        const item = elementNode('li'); item.append(anchor); return item;
    }
    chip(offer) {
        const chip = elementNode('span', offer.published ? 'Veröffentlicht' : 'Entwurf', 'campaign-state');
        chip.dataset.status = offer.published ? 'active' : 'draft'; return chip;
    }
    fill(data, offer) {
        this.current = offer; this.filled = this.signUp; this.dirty = false; this.get('dirty').hidden = true; this.errors();
        this.get('title').textContent = offer ? offer.title : this.signUp ? 'Neue Newsletter-Anmeldung' : 'Neuer Lead-Magnet';
        const state = this.get('state'); state.hidden = !offer;
        if (offer) { state.textContent = offer.published ? 'Veröffentlicht' : 'Entwurf'; state.dataset.status = offer.published ? 'active' : 'draft'; }
        this.get('current').textContent = offer?.file ? `Aktuelle Datei: ${offer.file.name} (${fileSize(offer.file.size)}). Eine neue Datei ersetzt sie.` : 'Noch keine Datei ausgewählt.';
        this.get('file').value = ''; this.selected();
        this.get('preview').value = ''; this.removePreview = false; this.get('previewAlt').value = offer?.previewAlt ?? ''; this.previewState();
        this.get('file').setAttribute('accept', data.extensions.map(extension => `.${extension}`).join(','));
        this.get('file-help').textContent = `Erlaubt: ${data.extensions.join(', ')}. Höchstens ${fileSize(data.maxBytes)}.`;
        this.get('locale').replaceChildren(...data.locales.map(locale => Object.assign(elementNode('option', languageNames.of(locale)), { value: locale })));
        this.get('locale').value = offer?.locale ?? data.defaultLocale ?? data.locales[0] ?? '';
        this.get('heading').value = offer?.title ?? ''; this.get('description').value = offer?.description ?? '';
        this.get('signUpByButton').checked = offer?.signUpByButton === true;
        this.get(this.signUp || offer?.newsletterExchange ? 'access-newsletter' : offer && !offer.requiresEmail ? 'access-free' : 'access-email').checked = true;
        this.get('consentText').value = offer ? offer.consentText : this.signUp ? signUpConsent : defaultConsent; this.get('newsletterText').value = offer?.newsletterText ?? '';
        this.get('reachTags').value = (offer?.reachTags ?? []).join(', ');
        this.get('reachTags-help').textContent = tagHelp + tagSetup[data.reach?.tags === true];
        this.get('published').checked = offer?.published ?? false; this.get('delete').hidden = !offer;
        this.get('delete').textContent = this.signUp ? 'Anmeldung löschen' : 'Datei löschen';
        const embed = this.signUp ? `Erscheint im Newsletter-Baustein der Website für ${languageNames.of(offer?.locale ?? 'de-DE')}. Nur diese Anmeldung zeigen: $downloadOffer = '${offer?.id}'.` : `Erscheint im Download-Baustein der Website für ${languageNames.of(offer?.locale ?? 'de-DE')}. Nur diese Datei zeigen: $downloadOffer = '${offer?.id}'.`;
        this.get('embed').textContent = offer ? embed + this.page.hint(offer) : '';
        this.page.fill(data, offer);
        this.access();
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
            locale: this.get('locale').value, newsletterOnly: this.signUp, requiresEmail: this.signUp || !this.get('access-free').checked,
            newsletterExchange: this.signUp || this.get('access-newsletter').checked,
            signUpByButton: (this.signUp || this.get('access-newsletter').checked) && this.get('signUpByButton').checked,
            published: this.get('published').checked,
            consentText: this.get('consentText').value, newsletterText: this.get('newsletterText').value, reachTags: tagNames(this.get('reachTags').value),
            previewAlt: this.get('previewAlt').value, removePreview: this.removePreview === true, page: this.page.payload(), ...this.funnelParts() };
        const file = this.signUp ? null : this.get('file').files?.[0]; const preview = this.get('preview').files?.[0];
        if (!file && !preview) return values;
        const form = new FormData(); form.append('payload', JSON.stringify(values));
        if (file) form.append('file', file);
        if (preview) form.append('preview', preview);
        return form;
    }
    /** Next step and follow-up e-mails belong to the funnel diagram; the form hands them back unchanged. */
    funnelParts() {
        const step = this.current?.nextStep ?? { enabled: false, heading: '', text: '', label: '', url: '' };
        return { nextStep: step, series: this.current?.series ?? { enabled: false, stopOnBooking: true, mails: [] } };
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
        if (!this.signUp && !this.current && !this.get('file').files?.[0]) { this.errors({ file: 'Bitte eine Datei auswählen.' }); this.get('file').focus(); return; }
        const known = this.owner.data.offers.map(offer => offer.id); const editing = this.current;
        return this.owner.write(editing ? `/${editing.id}` : '', this.payload(), this.signUp ? 'Newsletter-Anmeldung gespeichert.' : 'Datei gespeichert.', {
            retry: () => this.save(), fields: messages => this.errors(messages),
            next: data => `#downloads/${editing?.id ?? data.offers.find(offer => !known.includes(offer.id))?.id ?? ''}`,
        });
    }
    async remove() {
        const offer = this.current;
        const gone = this.signUp ? 'Die Anmeldung' : 'Die Datei';
        if (!offer || this.owner.saving || !await dialogs.confirm(`„${offer.title}“ löschen? ${gone} verschwindet von der Website, alte E-Mail-Links funktionieren nicht mehr. Kontakte bleiben erhalten.`)) return;
        this.dirty = false;
        await this.owner.write(`/${offer.id}/delete`, { version: offer.version }, this.signUp ? 'Newsletter-Anmeldung gelöscht.' : 'Datei gelöscht.', { retry: () => this.remove(), next: () => '#downloads/files' });
    }
    busy(flag) { this.get('save').disabled = this.get('delete').disabled = flag; }
}

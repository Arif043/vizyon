import { nextStepBlock } from './funnel.js';
import { node, requestId } from './view.js';

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/**
 * The request form of one funnel: address, privacy notice, optional newsletter; the file arrives through an e-mail link.
 * For a newsletter exchange the sign-up is the one required checkbox and the privacy notice is plain text. With
 * `signUpByButton` the form is only the address and the button; sign-up text and privacy notice stand small under it.
 * `origin` returns where the visitor came from (funnel.js); it travels with the request. A newsletter sign-up without
 * a file (`newsletterOnly`) speaks of no download. After sending, the offer of the funnel appears under the notice;
 * `clicked` counts the first click on it.
 */
export class FunnelForm {
    constructor(funnel, api, privacyUrl = '', origin = () => ({}), clicked = () => {}) {
        this.funnel = funnel; this.api = api; this.origin = origin; this.clicked = clicked; this.signUp = funnel.newsletterOnly === true; this.prefix = `download-${funnel.id}`; this.requestId = null; this.sending = false;
        this.root = node('div', '', 'download-offer-request');
        this.form = document.createElement('form'); this.form.noValidate = true;
        this.form.addEventListener('submit', event => { event.preventDefault(); this.submit(); });
        this.form.addEventListener('change', event => this.clear(event.target));
        this.byButton = funnel.newsletterExchange && funnel.signUpByButton === true;
        if (this.byButton) this.form.classList.add('download-offer-inline');
        this.form.append(...this.fields(privacyUrl), this.actions(), ...(this.byButton ? [this.terms(privacyUrl)] : []));
        this.root.append(this.form, this.failure(), this.success());
    }
    fields(privacyUrl) {
        const email = this.field('email', 'E-Mail-Adresse', 'input');
        Object.assign(this.email = email.input, { type: 'email', autocomplete: 'email', required: true, maxLength: 254 });
        const trap = node('div', '', 'download-offer-trap'); trap.setAttribute('aria-hidden', 'true');
        const label = node('label', 'Website'); this.trap = document.createElement('input');
        Object.assign(this.trap, { id: `${this.prefix}-website`, tabIndex: -1, autocomplete: 'off' }); label.htmlFor = this.trap.id; trap.append(label, this.trap);
        if (this.byButton) { this.email.placeholder = 'E-Mail-Adresse'; return [email.wrapper, trap]; }
        if (this.funnel.newsletterExchange) {
            const newsletter = this.check('newsletter', this.funnel.newsletterText); this.newsletter = newsletter.input; this.newsletter.required = true;
            return [email.wrapper, trap, newsletter.wrapper, this.notice(privacyUrl)];
        }
        const consent = this.check('consent', this.funnel.consentText, privacyUrl); this.consent = consent.input; this.consent.required = true;
        const parts = [email.wrapper, trap, consent.wrapper];
        if (this.funnel.newsletterText) { const newsletter = this.check('newsletter', this.funnel.newsletterText); this.newsletter = newsletter.input; parts.push(newsletter.wrapper); }
        return parts;
    }
    /** Sign-up by button: what submitting agrees to, in one small paragraph with the privacy link. */
    terms(privacyUrl) {
        const terms = node('p', `${this.funnel.newsletterText} ${this.funnel.consentText}`.trim() + ' ', 'download-offer-hint download-offer-terms');
        if (privacyUrl) { const link = node('a', 'Datenschutzerklärung', 'download-offer-privacy'); link.href = privacyUrl; terms.append(link); }
        return terms;
    }
    notice(privacyUrl) {
        const notice = node('div', '', 'download-offer-field'); notice.append(node('p', this.funnel.consentText, 'download-offer-hint'));
        if (privacyUrl) { const link = node('a', 'Datenschutzerklärung', 'download-offer-privacy'); link.href = privacyUrl; notice.append(link); }
        return notice;
    }
    field(key, text, tag) {
        const wrapper = node('div', '', 'download-offer-field'); const input = document.createElement(tag); input.id = `${this.prefix}-${key}`;
        const label = node('label', text); label.htmlFor = input.id;
        const error = this.error(key); input.setAttribute('aria-describedby', error.id); wrapper.append(label, input, error);
        return { wrapper, input };
    }
    check(key, text, privacyUrl = '') {
        const wrapper = node('div', '', 'download-offer-field'); const label = node('label', '', 'download-offer-consent');
        const input = document.createElement('input'); input.type = 'checkbox'; input.id = `${this.prefix}-${key}`; label.htmlFor = input.id;
        label.append(input, node('span', text));
        const error = this.error(key); input.setAttribute('aria-describedby', error.id); wrapper.append(label, error);
        if (privacyUrl) { const link = node('a', 'Datenschutzerklärung', 'download-offer-privacy'); link.href = privacyUrl; wrapper.append(link); }
        return { wrapper, input };
    }
    error(key) {
        const error = node('p', '', 'download-offers-error'); error.id = `${this.prefix}-${key}-error`; error.hidden = true;
        (this.errors ??= {})[key] = error; return error;
    }
    actions() {
        const actions = node('div', '', 'download-offer-actions');
        this.button = node('button', this.buttonText(), 'button button-primary'); this.button.type = 'submit';
        this.status = node('p', '', 'download-offer-hint'); this.status.setAttribute('role', 'status');
        actions.append(this.button, this.status);
        const notice = this.funnel.application ? 'Bitte bestätige deine E-Mail-Adresse.' : this.signUp ? 'Erst damit ist deine Anmeldung bestätigt.' : 'Erst damit startet der Download.';
        if (!this.byButton) actions.append(node('p', `Du bekommst eine E-Mail mit einem Link. ${notice}`, 'download-offer-hint'));
        return actions;
    }
    buttonText() {
        if (this.funnel.application) return 'Eintragen';
        if (this.signUp) return this.byButton ? 'Kostenlos anmelden' : 'Zum Newsletter anmelden';
        return this.byButton ? 'Kostenlos anfordern' : this.funnel.newsletterExchange ? 'Anmelden und Link anfordern' : 'Link per E-Mail anfordern';
    }
    failure() {
        this.problem = node('div', '', 'download-offers-error'); this.problem.setAttribute('role', 'alert'); this.problem.tabIndex = -1; this.problem.hidden = true;
        this.problemText = node('p'); const retry = node('button', 'Erneut versuchen', 'button button-secondary'); retry.type = 'button';
        retry.addEventListener('click', () => this.submit()); this.problem.append(this.problemText, retry); return this.problem;
    }
    success() {
        this.done = node('div', '', 'download-offer-success'); this.done.hidden = true; this.done.tabIndex = -1;
        this.doneText = node('p'); const again = node('button', 'Andere Adresse verwenden', 'button button-secondary'); again.type = 'button';
        again.addEventListener('click', () => { this.done.hidden = true; this.form.hidden = false; this.email.focus(); });
        this.welcome = node('div'); this.welcome.hidden = true;
        this.done.append(node('h4', 'Fast geschafft: Bitte bestätige deine E-Mail-Adresse'), this.doneText, this.welcome, again); return this.done;
    }
    validate() {
        const value = this.email.value.trim(); const fields = {};
        if (!EMAIL.test(value)) fields.email = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        if (this.consent && !this.consent.checked) fields.consent = 'Bitte den Hinweis zur Datenverarbeitung bestätigen.';
        if (this.funnel.newsletterExchange && !this.byButton && !this.newsletter.checked) fields.newsletter = this.signUp ? 'Bitte die Newsletter-Anmeldung bestätigen.' : 'Bitte die Newsletter-Anmeldung bestätigen. Die Datei ist das Dankeschön dafür.';
        this.show(fields); return Object.keys(fields).length === 0;
    }
    show(fields) {
        for (const [key, error] of Object.entries(this.errors)) {
            const input = key === 'email' ? this.email : key === 'consent' ? this.consent : this.newsletter;
            error.textContent = fields[key] || ''; error.hidden = !fields[key]; input?.setAttribute('aria-invalid', String(!!fields[key]));
        }
        const first = fields.email ? this.email : fields.consent ? this.consent : fields.newsletter ? this.newsletter : null; first?.focus();
    }
    /** A corrected field loses its error message right away. */
    clear(input) {
        const key = Object.keys(this.errors).find(name => `${this.prefix}-${name}` === input?.id);
        if (key) { this.errors[key].hidden = true; input.removeAttribute('aria-invalid'); }
    }
    async submit() {
        if (this.sending || !this.validate()) return;
        this.busy(true); this.requestId ??= requestId();
        const payload = { email: this.email.value.trim(), consent: true, newsletter: this.byButton || !!this.newsletter?.checked, requestId: this.requestId, website: this.trap.value, origin: this.origin() };
        try {
            const answer = await this.api.request(`/api/v1/funnels/${this.funnel.id}/requests`, payload);
            this.requestId = null;
            if (answer?.redirect) { location.assign(answer.redirect); return; }
            this.thank(answer?.welcome); this.form.hidden = true; this.done.hidden = false; this.done.focus();
            this.doneText.textContent = `Wir haben einen Link an ${payload.email} geschickt. Öffne die E-Mail und tippe auf den Link, dann ${this.funnel.application ? 'ist deine Adresse bestätigt' : this.signUp ? 'bist du angemeldet' : 'startet der Download'}. Keine E-Mail da? Bitte auch im Spam-Ordner nachsehen.`;
        } catch (error) { this.fail(error); }
        finally { this.busy(false); }
    }
    /** Shows the funnel's offer under the notice; only the first click of this form is counted. */
    thank(welcome) {
        this.welcome.hidden = !welcome; let counted = false;
        const click = () => { if (!counted) this.clicked(); counted = true; };
        this.welcome.replaceChildren(...(welcome ? [nextStepBlock(welcome, click, 'h4', this.api.basePath)] : []));
    }
    fail(error) {
        if (error.status === 422 && Object.keys(error.fields || {}).length) { this.show(error.fields); return; }
        if (error.status && error.status < 500 && error.status !== 429) this.requestId = null;
        this.problemText.textContent = error.message; this.problem.hidden = false; this.problem.focus();
    }
    busy(flag) {
        this.sending = flag; this.button.disabled = flag; this.status.textContent = flag ? 'Wird gesendet …' : '';
        if (flag) this.problem.hidden = true;
    }
}

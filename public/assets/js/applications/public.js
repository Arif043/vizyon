/** Application form of an application funnel: loading, error with retry, empty, form and what comes next. */
import { AuthApi } from '../auth/api.js';
import { node } from '../downloads/view.js';
import { origin, sendSignal } from '../downloads/funnel.js';
import { field, question } from './fields.js';

export class ApplicationForm {
    constructor(root, api = new AuthApi(root.dataset.basePath || ''), place = globalThis.location, signal = sendSignal) {
        this.root = root; this.api = api; this.place = place; this.signal = signal; this.requestId = crypto.randomUUID().replaceAll('-', ''); this.busy = false;
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.submit(); });
    }
    get(name) { return this.root.querySelector(`[data-application-part="${name}"]`); }
    path() { return `/api/v1/applications/${this.root.dataset.offer}`; }
    async load() {
        this.retry = () => this.load();
        this.get('loading').hidden = false; this.get('error').hidden = true;
        try {
            const data = await this.api.request(this.path());
            this.get('empty').hidden = data.questions.length > 0;
            if (data.questions.length) this.build(data);
        } catch (error) {
            if (error.status === 404) this.get('empty').hidden = false; else this.fail(error);
        } finally { this.get('loading').hidden = true; }
    }
    build(data) {
        this.controls = {
            name: field('application-name', 'Name', 'input', { autocomplete: 'name', maxLength: 100, required: true }),
            email: field('application-email', 'E-Mail-Adresse', 'input', { type: 'email', autocomplete: 'email', maxLength: 254, required: true }),
            phone: field('application-phone', 'Telefon (optional)', 'input', { type: 'tel', autocomplete: 'tel', maxLength: 40 }),
        };
        this.questions = data.questions.map(item => [item.id, question(item)]);
        this.questions.forEach(([id, control]) => { this.controls[`answers.${id}`] = control; });
        const trap = node('div', '', 'download-offer-trap'); trap.setAttribute('aria-hidden', 'true');
        this.trap = Object.assign(document.createElement('input'), { id: 'application-website', tabIndex: -1, autocomplete: 'off' });
        this.trap.setAttribute('aria-label', 'Website'); trap.append(this.trap);
        this.send = Object.assign(node('button', 'Bewerbung absenden', 'button button-primary'), { type: 'submit' });
        this.get('form').replaceChildren(...Object.values(this.controls).map(control => control.wrapper), trap, ...this.consent(data.consentText), this.send);
        this.get('form').hidden = false;
    }
    consent(text) {
        const wrapper = node('div', '', 'download-offer-field'); const label = node('label', '', 'download-offer-consent');
        const input = Object.assign(document.createElement('input'), { type: 'checkbox', id: 'application-consent' });
        const error = node('p', '', 'download-offers-error'); error.id = 'application-consent-error'; error.hidden = true;
        input.setAttribute('aria-describedby', error.id); label.htmlFor = input.id; label.append(input, node('span', text));
        wrapper.append(label, error); this.controls.consent = { wrapper, input, error };
        const privacy = this.root.dataset.privacyUrl;
        if (privacy) { const link = node('a', 'Datenschutzerklärung', 'download-offer-privacy'); link.href = privacy; wrapper.append(link); }
        return [wrapper];
    }
    payload() {
        const value = key => this.controls[key].input.value.trim();
        const query = new URLSearchParams(this.place?.search || '');
        return { name: value('name'), email: value('email'), phone: value('phone'), consent: this.controls.consent.input.checked === true,
            answers: Object.fromEntries(this.questions.map(([id]) => [id, value(`answers.${id}`)])),
            website: this.trap.value, requestId: this.requestId, origin: origin(query.get('h') || '', this.place) };
    }
    async submit() {
        if (this.busy) return;
        this.busy = true; this.send.disabled = true; this.send.textContent = 'Wird gesendet …';
        this.get('error').hidden = true; this.mark({});
        const payload = this.payload(); this.retry = () => this.submit();
        try { this.done(await this.api.request(this.path(), payload, {}, 30000), payload); }
        catch (error) { this.mark(error.fields || {}); this.fail(error); }
        finally { this.busy = false; this.send.disabled = false; this.send.textContent = 'Bewerbung absenden'; }
    }
    mark(fields) {
        for (const [key, control] of Object.entries(this.controls)) {
            control.error.textContent = fields[key] || ''; control.error.hidden = !fields[key];
            if (fields[key]) control.input.setAttribute('aria-invalid', 'true'); else control.input.removeAttribute('aria-invalid');
        }
    }
    done(answer, payload) {
        if (answer.redirect) return this.place.assign(answer.redirect);
        this.get('form').hidden = true;
        const result = this.get('result');
        result.replaceChildren(node('h3', answer.heading || 'Danke für deine Bewerbung'), node('p', answer.text || '', 'application-text'));
        result.hidden = false; result.focus?.();
        if (answer.outcome === 'prepare') this.signal(`${this.api.basePath || ''}/api/v1/downloads/${this.root.dataset.offer}/views`, { ...origin(), step: 'prepare' });
        if (answer.outcome === 'prepare' && answer.booking) this.book(payload, answer.service);
    }
    /** Shows the booking widget of the page with the applicant's data filled in. */
    book(payload, service) {
        const booking = this.root.parentElement?.querySelector('[data-application-booking]');
        if (!booking) return;
        for (const key of ['name', 'email', 'phone']) {
            const input = booking.querySelector(`[data-appointment="${key}"]`);
            if (input) input.value = payload[key];
        }
        if (service) booking.querySelector(`input[name="appointment-service"][value="${service}"]`)?.click();
        booking.hidden = false;
    }
    fail(error) {
        this.get('error-message').textContent = error.message || 'Die Verbindung ist fehlgeschlagen. Bitte erneut versuchen.';
        this.get('retry').hidden = error.fields !== undefined || (error.status !== undefined && error.status < 500 && error.status !== 429);
        this.get('error').hidden = false; this.get('error').focus?.();
    }
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    for (const root of document.querySelectorAll('[data-application]')) {
        sendSignal(`${root.dataset.basePath || ''}/api/v1/downloads/${root.dataset.offer}/views`, { ...origin(), step: 'apply' });
        new ApplicationForm(root).load();
    }
}

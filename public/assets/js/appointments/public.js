import { AuthApi } from '../auth/api.js';
import { node, addDays, today, formatDate, choice, dayGroup } from './view.js';

const fields = ['name', 'email', 'phone', 'message', 'privacy'];
const span = 7;

/** Visitor booking without an account: type, day and time, contact data; the server decides who serves the slot. */
export class PublicBooking {
    constructor(root, api = new AuthApi(root.dataset.basePath || '')) {
        this.root = root; this.api = api; this.locale = root.dataset.locale || 'de-DE'; this.service = null; this.start = null;
        this.timezone = ''; this.from = today(''); this.requestId = this.identity(); this.busy = false;
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.submit(); });
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('previous').addEventListener('click', () => this.shift(-span));
        this.get('next').addEventListener('click', () => this.shift(span));
        this.get('again').addEventListener('click', () => this.again());
    }
    get(name) { return this.root.querySelector(`[data-appointment="${name}"]`); }
    identity() { return crypto.randomUUID().replaceAll('-', ''); }
    path(path) { return `/api/v1/appointments${path}`; }
    async load() {
        this.begin('Termine werden geladen …'); this.retry = () => this.load();
        try {
            const data = await this.api.request(this.path(`/services?locale=${encodeURIComponent(this.locale)}`));
            this.services = data.services; this.timezone = data.timezone; this.from = today(this.timezone);
            this.get('unavailable').hidden = this.services.length > 0; this.get('form').hidden = this.services.length === 0;
            this.renderServices(); this.finish();
            const preset = this.services.find(item => String(item.id) === this.root.dataset.service) || (this.services.length === 1 ? this.services[0] : null);
            if (preset) await this.choose(preset.id);
        } catch (error) { this.finish(); this.error(error); }
    }
    renderServices() {
        this.get('service-list').replaceChildren(...this.services.map(service => {
            const detail = [`${service.duration} Min.`, service.location, service.description].filter(Boolean).join(' · ');
            const item = choice('appointment-service', service.id, service.name, detail, id => this.choose(id));
            item.input.checked = service.id === this.service; return item.wrapper;
        }));
        this.get('times').hidden = this.get('contact').hidden = this.service === null;
    }
    async choose(id) {
        this.service = id; this.start = null; this.renderServices(); this.summary();
        await this.loadSlots();
    }
    shift(days) {
        const next = addDays(this.from, days); const first = today(this.timezone);
        this.from = next < first ? first : next; return this.loadSlots();
    }
    async loadSlots() {
        if (this.service === null) return;
        this.begin('Freie Termine werden geladen …'); this.retry = () => this.loadSlots();
        try {
            const to = addDays(this.from, span - 1);
            const data = await this.api.request(this.path(`/slots?service=${this.service}&from=${this.from}&to=${to}`));
            this.renderDays(data, to); this.finish();
        } catch (error) { this.finish(); this.error(error); }
    }
    renderDays(data, to) {
        this.get('range').textContent = `${formatDate(this.from, this.locale, false)} bis ${formatDate(to, this.locale, false)}`;
        const own = Intl.DateTimeFormat().resolvedOptions().timeZone;
        this.get('zone').textContent = `Alle Zeiten in Ortszeit ${data.timezone}.`; this.get('zone').hidden = own === data.timezone;
        this.get('empty').hidden = data.days.length > 0;
        this.get('days').replaceChildren(...data.days.map(day => dayGroup(day, this.locale, start => this.pick(start))));
        this.access();
    }
    /** Choosing a time clears only its own error; the error box closes once nothing is left to fix. */
    pick(start) {
        this.start = start; const { start: fixed, ...rest } = this.fields ?? {}; this.summary();
        if (fixed === undefined) return;
        this.fieldErrors(rest); if (!Object.keys(rest).length) this.get('error').hidden = true;
    }
    summary() {
        const service = this.services?.find(item => item.id === this.service);
        this.get('summary').textContent = service && this.start ? `${service.name} am ${formatDate(this.start.slice(0, 10), this.locale)} um ${this.start.slice(11)} Uhr.` : '';
    }
    payload() {
        const value = key => this.get(key).value.trim();
        return { service: this.service, start: this.start || '', name: value('name'), email: value('email'), phone: value('phone'), message: value('message'),
            privacy: this.get('privacy').checked === true, website: this.get('website').value, locale: this.locale, requestId: this.requestId };
    }
    check(payload) {
        const errors = {};
        if (!payload.start) errors.start = 'Bitte einen Tag und eine Uhrzeit auswählen.';
        if ([...payload.name].length < 2 || [...payload.name].length > 100) errors.name = 'Bitte deinen Namen eingeben (2 bis 100 Zeichen).';
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) errors.email = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        if (!payload.privacy) errors.privacy = 'Bitte die Einwilligung bestätigen.';
        return errors;
    }
    async submit() {
        if (this.busy || this.service === null) return;
        const payload = this.payload(); const errors = this.check(payload);
        if (Object.keys(errors).length) return this.error(Object.assign(new Error('Bitte die markierten Angaben prüfen.'), { fields: errors }));
        this.begin('Termin wird gebucht …'); this.retry = () => this.submit();
        try {
            const receipt = await this.api.request(this.path('/bookings'), payload, {}, 30000);
            this.finish(); this.succeed(receipt.booking, payload.email);
        } catch (error) {
            this.finish(); this.error(error);
            if (error.status === 409) { this.start = null; this.summary(); await this.loadSlots(); this.get('error').hidden = false; }
        }
    }
    succeed(booking, email) {
        this.requestId = this.identity(); this.get('form').hidden = true;
        const when = booking ? ` am ${formatDate(booking.start.slice(0, 10), this.locale)} um ${booking.start.slice(11)} Uhr` : '';
        this.get('success-text').textContent = `Danke! Dein Termin${when} ist gebucht. Die Bestätigung geht an ${email}.`;
        this.get('success').hidden = false; this.get('success').focus();
    }
    again() {
        for (const key of ['message', 'privacy']) { const input = this.get(key); if (key === 'privacy') input.checked = false; else input.value = ''; }
        this.get('success').hidden = true; this.get('form').hidden = false; this.start = null; this.summary(); return this.loadSlots();
    }
    begin(message) {
        this.busy = true; this.get('loading').textContent = message; this.get('loading').hidden = false;
        this.get('error').hidden = true; this.root.setAttribute('aria-busy', 'true'); this.access();
    }
    finish() { this.busy = false; this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.access(); }
    access() {
        for (const key of ['services', 'times', 'contact']) this.get(key).disabled = this.busy;
        this.get('previous').disabled = this.busy || this.from <= today(this.timezone);
    }
    fieldErrors(errors) {
        this.fields = errors; this.get('errors').replaceChildren();
        for (const name of ['start', ...fields]) {
            const message = errors[name]; const error = this.get(`${name}-error`); error.textContent = message || ''; error.hidden = !message;
            if (name !== 'start') { if (message) this.get(name).setAttribute('aria-invalid', 'true'); else this.get(name).removeAttribute('aria-invalid'); }
            // The summary links every error, the missing time to step 2.
            if (message) { const item = node('li'); const link = node('a', message); link.href = `#public-appointment-${name === 'start' ? 'times' : name}`; item.append(link); this.get('errors').append(item); }
        }
    }
    error(error) {
        this.get('error-message').textContent = error.message; this.fieldErrors(error.fields || {});
        this.get('retry').hidden = error.fields !== undefined || error.status !== undefined && error.status < 500; this.get('error').hidden = false; this.get('error').focus();
    }
}

if (typeof document !== 'undefined' && document.querySelectorAll) {
    for (const root of document.querySelectorAll('[data-public-appointments]')) new PublicBooking(root).load();
}

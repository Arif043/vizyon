import { AuthApi } from '../auth/api.js';
import { node, formatDate } from './view.js';

const states = { cancelled_by_customer: 'Dieser Termin ist abgesagt.', cancelled_by_staff: 'Dieser Termin wurde von uns abgesagt.', no_show: 'Dieser Termin liegt zurück.' };

/** Shows one booking for the token in the URL fragment; only the explicit button cancels it. */
export class BookingCancel {
    constructor(root, token, api = new AuthApi(root.dataset.basePath || '')) {
        this.root = root; this.token = token; this.api = api; this.locale = document.documentElement?.lang || 'de-DE';
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('cancel').addEventListener('click', () => this.cancel());
    }
    get(name) { return this.root.querySelector(`[data-appointment="${name}"]`); }
    path() { return `/api/v1/appointments/bookings/cancel/${this.token}`; }
    async load() {
        if (!/^[A-Za-z0-9_-]{43}$/.test(this.token)) return this.error(Object.assign(new Error('Der Link ist unvollständig. Bitte den Link aus der E-Mail vollständig öffnen.'), { status: 404 }));
        return this.run('Termin wird geladen …', () => this.api.request(this.path()), () => this.load());
    }
    cancel() { return this.run('Termin wird abgesagt …', () => this.api.request(this.path(), {}), () => this.cancel(), true); }
    async run(message, request, retry, cancelling = false) {
        this.get('loading').textContent = message; this.get('loading').hidden = false; this.get('error').hidden = true;
        this.get('cancel').disabled = true; this.retry = retry; this.root.setAttribute('aria-busy', 'true');
        try { this.render(await request(), cancelling); }
        catch (error) { this.error(error); }
        finally { this.get('loading').hidden = true; this.get('cancel').disabled = false; this.root.setAttribute('aria-busy', 'false'); }
    }
    render({ booking, cancellable, deadline, contact }, cancelling) {
        const facts = [['Termin', booking.service], ['Wann', `${formatDate(booking.start.slice(0, 10), this.locale)}, ${booking.start.slice(11)} bis ${booking.end.slice(11)} Uhr`], ['Ort', booking.location]];
        this.get('facts').replaceChildren(...facts.filter(([, value]) => value).flatMap(([label, value]) => [node('dt', label), node('dd', value)]));
        const open = booking.status === 'confirmed';
        this.get('state').textContent = cancellable ? `Du kannst diesen Termin bis ${formatDate(deadline.slice(0, 10), this.locale)}, ${deadline.slice(11)} Uhr online absagen.`
            : cancelling || booking.status === 'cancelled_by_customer' ? 'Dein Termin ist abgesagt. Du erhältst eine Bestätigung per E-Mail.'
            : open ? 'Die Frist für eine Online-Absage ist vorbei.' : states[booking.status];
        this.get('cancel').hidden = !cancellable;
        const reach = contact ? `Bitte wende dich direkt an ${contact.name ? contact.name + ' ' : ''}(${contact.email}).` : 'Bitte nimm direkt Kontakt auf.';
        this.get('contact').textContent = reach; this.get('contact').hidden = !(open && !cancellable);
        this.get('details').hidden = false; if (cancelling) this.get('state').focus?.();
    }
    error(error) {
        this.get('error-message').textContent = error.message; this.get('retry').hidden = error.status !== undefined && error.status < 500;
        this.get('error').hidden = false; this.get('error').focus();
    }
}

if (typeof document !== 'undefined' && document.querySelector) {
    const root = document.querySelector('[data-appointment-cancel]');
    if (root) new BookingCancel(root, location.hash.slice(1)).load();
}

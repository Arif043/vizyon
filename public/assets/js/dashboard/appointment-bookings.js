import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { formatDay, formatMoment, addDays, fieldErrors } from './appointment-fields.js';
import { calendarRange, shiftAnchor, rangeLabel, weekView, monthView } from './appointment-calendar.js';

const statusLabels = { confirmed: 'Bestätigt', cancelled_by_customer: 'Vom Besucher abgesagt', cancelled_by_staff: 'Von uns abgesagt', no_show: 'Nicht erschienen' };
const statusStates = { confirmed: 'active', cancelled_by_customer: 'draft', cancelled_by_staff: 'draft', no_show: 'ended' };

/** Returns today's date (YYYY-MM-DD) in the website time zone. */
export function todayIn(timezone, now = new Date()) {
    return new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/** Bookings as a day list, week or month with filters, and the detail with cancel (with reason), no-show, note and reassignment. */
export class BookingEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.list = null; this.detail = null; this.generation = 0; this.view = 'list'; this.anchor = null;
        for (const view of ['list', 'week', 'month']) this.get(`view-${view}`).addEventListener('click', () => this.setView(view));
        this.get('booking-previous').addEventListener('click', () => this.shift(-1));
        this.get('booking-next').addEventListener('click', () => this.shift(1));
        this.get('booking-today').addEventListener('click', () => this.shift(0));
        this.get('booking-cancel-form').addEventListener('submit', event => { event.preventDefault(); this.cancel(); });
        this.get('booking-cancel-close').addEventListener('click', () => this.toggleCancel(false));
        this.get('booking-filters').addEventListener('submit', event => { event.preventDefault(); this.loadList(); });
        this.get('booking-note-form').addEventListener('submit', event => { event.preventDefault(); this.saveNote(); });
        this.get('booking-note').addEventListener('input', () => { this.dirty = true; this.get('booking-dirty').hidden = false; });
        this.get('booking-assign-form').addEventListener('submit', event => { event.preventDefault(); this.assign(); });
        this.get('booking-cancel').addEventListener('click', () => this.toggleCancel(true));
        this.get('booking-noShow').addEventListener('click', () => this.send('no-show', {}, 'Als nicht erschienen markiert.'));
        this.get('booking-confirm').addEventListener('click', () => this.send('confirm', {}, 'Buchung wieder bestätigt.'));
    }
    /** Shows the tab; a newly loaded overview (load or reload) fetches the bookings again. */
    render(data, id) {
        this.id = id; this.layout();
        if (!this.get('booking-from').value) { const today = todayIn(data.timezone); this.get('booking-from').value = today; this.get('booking-to').value = addDays(today, 13); }
        if (data !== this.overview || !this.list) { this.overview = data; this.list = null; this.detail = null; return this.loadList(); }
        this.renderList(); return this.showDetail();
    }
    query() {
        const values = { from: this.get('booking-from').value, to: this.get('booking-to').value, staff: this.get('booking-staff').value, type: this.get('booking-type').value, status: this.get('booking-status').value };
        return Object.entries(values).filter(([, value]) => value).map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&');
    }
    async loadList() {
        if (this.owner.saving) return;
        const generation = ++this.generation; this.owner.retry = () => this.loadList(); this.owner.begin('Buchungen werden geladen …', true);
        try {
            const list = await this.owner.api.request(`/api/v1/admin/appointments/bookings?${this.query()}`);
            if (generation !== this.generation) return;
            this.list = list; this.owner.finish(); this.renderList(); await this.showDetail();
        } catch (error) { if (generation === this.generation) { this.owner.finish(); this.owner.error(error); } }
    }
    /** Switches between list, week and month; calendars load the period around today (or the last shown one). */
    setView(view) {
        if (this.owner.saving || this.view === view) return;
        this.view = view; if (view !== 'list') this.anchor ??= todayIn(this.overview.timezone);
        return this.shift(null);
    }
    /** Moves a calendar one period back or forward; 0 returns to today, null keeps the anchor. */
    shift(step) {
        if (this.view !== 'list') {
            this.anchor = step === 0 ? todayIn(this.overview.timezone) : step === null ? this.anchor : shiftAnchor(this.view, this.anchor, step);
            const range = calendarRange(this.view, this.anchor); this.get('booking-from').value = range.from; this.get('booking-to').value = range.to;
        }
        this.layout(); return this.loadList();
    }
    /** Opens one day of the month as a list. */
    openDay(day) { this.view = 'list'; this.get('booking-from').value = this.get('booking-to').value = day; this.layout(); return this.loadList(); }
    layout() {
        const calendar = this.view !== 'list';
        this.get('booking-split').dataset.view = this.id ? 'detail' : calendar ? 'calendar' : 'overview';
        for (const view of ['list', 'week', 'month']) this.get(`view-${view}`).setAttribute('aria-pressed', String(view === this.view));
        this.get('booking-nav').hidden = !calendar; this.get('booking-from-field').hidden = this.get('booking-to-field').hidden = calendar;
        this.get('booking-previous').setAttribute('aria-label', this.view === 'month' ? 'Vorheriger Monat' : 'Vorherige Woche');
        this.get('booking-next').setAttribute('aria-label', this.view === 'month' ? 'Nächster Monat' : 'Nächste Woche');
    }
    renderList() {
        const { bookings, mail } = this.list; this.options('booking-staff', 'Alle Mitarbeiter', this.list.staff); this.options('booking-type', 'Alle Terminarten', this.list.types);
        const warnings = [...(mail.configured ? [] : ['E-Mails gehen nicht hinaus: SMTP ist nicht eingerichtet (MAIL_SMTP_HOST in der .env). Bestätigungen warten in der Ausgangsliste.']),
            ...(mail.cancelLinks ? [] : ['Bestätigungen enthalten keinen Absagelink: WEBSITE_ORIGIN ist nicht gesetzt.'])];
        this.get('mail-warning').textContent = warnings.join(' '); this.get('mail-warning').hidden = warnings.length === 0;
        this.get('booking-count').textContent = `${bookings.length} ${bookings.length === 1 ? 'Buchung' : 'Buchungen'} vom ${formatDay(this.list.from)} bis ${formatDay(this.list.to)}`;
        const calendar = this.view !== 'list' && !this.id; this.get('booking-days').hidden = calendar; this.get('booking-calendar').hidden = !calendar;
        this.get('bookings-empty').hidden = bookings.length > 0 || calendar;
        if (calendar) return this.renderCalendar();
        const days = [...new Set(bookings.map(booking => booking.start.slice(0, 10)))];
        this.get('booking-days').replaceChildren(...days.map(day => this.day(day, bookings.filter(booking => booking.start.startsWith(day)))));
    }
    renderCalendar() {
        const range = { from: this.list.from, to: this.list.to }; const today = todayIn(this.list.timezone);
        this.get('booking-range').textContent = rangeLabel(this.view, range);
        this.get('booking-calendar').replaceChildren(this.view === 'week' ? weekView(range, this.list.bookings, today, statusLabels)
            : monthView(range, this.list.bookings, today, statusLabels, day => this.openDay(day)));
    }
    options(key, all, items) {
        const select = this.get(key); const value = select.value;
        select.replaceChildren(...[{ id: '', name: all }, ...items].map(item => { const option = elementNode('option', item.name); option.value = String(item.id); return option; }));
        select.value = value;
    }
    day(day, bookings) {
        const section = elementNode('section', '', 'appointment-day-group'); const list = elementNode('ul', '', 'campaign-list');
        list.setAttribute('aria-label', `Buchungen am ${formatDay(day)}`);
        list.append(...bookings.map(booking => this.link(booking)));
        section.append(elementNode('h3', formatDay(day)), list); return section;
    }
    link(booking) {
        const anchor = elementNode('a', `${booking.start.slice(11)}–${booking.end.slice(11)} · ${booking.anonymized ? 'Anonymisiert' : booking.name}`); anchor.href = `#appointments/bookings/${booking.id}`;
        anchor.dataset.appointmentLink = ''; if (booking.id === this.id) anchor.setAttribute('aria-current', 'page');
        const meta = elementNode('span', '', 'campaign-meta'); const state = elementNode('span', statusLabels[booking.status], 'campaign-state');
        state.dataset.status = statusStates[booking.status];
        meta.append(state, elementNode('span', `${booking.type.name} · ${booking.staff.name}`)); anchor.append(meta);
        const item = elementNode('li'); item.append(anchor); return item;
    }
    async showDetail() {
        this.get('booking-detail').hidden = !this.id;
        if (!this.id) { this.dirty = false; return; }
        if (this.detail?.booking.id !== this.id) {
            this.owner.begin('Buchung wird geladen …', true); this.owner.retry = () => this.showDetail();
            try { this.detail = await this.owner.api.request(`/api/v1/admin/appointments/bookings/${this.id}`); this.owner.finish(); }
            catch (error) { this.owner.finish(); this.get('booking-detail').hidden = true; return this.owner.error(error); }
            this.dirty = false;
        }
        this.fill(this.detail);
    }
    fill({ booking, candidates, cancelHours }) {
        const status = booking.status; const started = Date.now() >= Date.parse(booking.startsAt);
        this.get('booking-title').textContent = `${booking.anonymized ? 'Anonymisierte Buchung' : booking.name} · ${formatMoment(booking.start)}`;
        this.get('booking-state').textContent = statusLabels[status]; this.get('booking-state').dataset.status = statusStates[status];
        const facts = [['Terminart', booking.type.name], ['Wann', `${formatMoment(booking.start)} bis ${booking.end.slice(11)} Uhr`], ['Mitarbeiter', booking.staff.name],
            ['Ort', booking.location], ['E-Mail', booking.email], ['Telefon', booking.phone], ['Nachricht', booking.message], ['Sprache', booking.locale],
            ['Absagegrund', booking.cancelReason], ['Erinnerung', booking.remindedAt ? 'Verschickt oder nicht nötig' : ''], ['Datenschutz', booking.anonymized ? 'Kontaktdaten nach Ablauf der Speicherdauer entfernt' : '']];
        this.get('booking-facts').replaceChildren(...facts.filter(([, value]) => value).flatMap(([label, value]) => [elementNode('dt', label), elementNode('dd', value)]));
        this.get('booking-cancel').hidden = status !== 'confirmed'; this.toggleCancel(false); this.get('booking-noShow').hidden = status !== 'confirmed' || !started;
        this.get('booking-confirm').hidden = status !== 'no_show';
        this.get('booking-actions-hint').textContent = status === 'confirmed' ? `Besucher können online bis ${cancelHours} Stunden vorher selbst absagen. „Nicht erschienen“ gibt es ab Terminbeginn.` : 'Abgesagte Buchungen lassen sich nicht wiederherstellen.';
        this.get('booking-assign-form').hidden = status !== 'confirmed'; this.get('booking-assign-empty').hidden = candidates.length > 0;
        this.get('booking-assign-fields').hidden = candidates.length === 0;
        this.get('booking-assignee').replaceChildren(...candidates.map(member => { const option = elementNode('option', member.name); option.value = String(member.id); return option; }));
        if (!this.dirty) { this.get('booking-note').value = booking.note; this.get('booking-dirty').hidden = true; }
    }
    toggleCancel(open) {
        this.get('booking-cancel-form').hidden = !open; this.get('booking-cancel').setAttribute('aria-expanded', String(open));
        if (open) this.get('booking-reason').focus(); else { this.get('booking-reason').value = ''; fieldErrors(this.get, 'booking', ['reason']); }
    }
    async cancel() {
        const booking = this.detail?.booking; const reason = this.get('booking-reason').value.trim();
        if (!booking || this.owner.saving || !await dialogs.confirm(`Termin von ${booking.name} am ${formatMoment(booking.start)} absagen? ${booking.name} erhält eine E-Mail${reason ? ' mit der Begründung' : ''}.`)) return;
        await this.send('cancel', { reason }, 'Termin abgesagt.', () => this.toggleCancel(false), ['reason']);
    }
    assign() { return this.send('assign', { staffId: Number(this.get('booking-assignee').value) }, 'Buchung zugewiesen.'); }
    saveNote() { return this.send('note', { note: this.get('booking-note').value }, 'Notiz gespeichert.', () => { this.dirty = false; }); }
    /** Sends one versioned action; the answer replaces the detail and its row in the list. */
    async send(action, payload, message, done = () => {}, keys = ['note']) {
        const booking = this.detail?.booking; if (!booking || this.owner.saving) return;
        this.owner.saving = true; this.owner.retry = () => this.send(action, payload, message, done, keys); this.owner.begin('Wird gespeichert …', true);
        try {
            const detail = await this.owner.api.request(`/api/v1/admin/appointments/bookings/${booking.id}/${action}`, { version: booking.version, ...payload }, {}, 30000);
            done(); fieldErrors(this.get, 'booking', keys); this.detail = detail;
            this.list.bookings = this.list.bookings.map(item => item.id === detail.booking.id ? detail.booking : item);
            this.owner.finish(); this.renderList(); this.fill(detail);
            this.get('success').textContent = message; this.get('success').hidden = false; snackbar.show(message, this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.owner.api.session().catch(() => {});
            this.owner.finish(); fieldErrors(this.get, 'booking', keys, error.fields || {}); this.owner.error(error);
        } finally { this.owner.saving = false; }
    }
    busy(flag) {
        for (const key of ['booking-filter-fields', 'booking-cancel', 'booking-cancel-send', 'booking-noShow', 'booking-confirm', 'booking-assign', 'booking-note-save',
            'view-list', 'view-week', 'view-month', 'booking-previous', 'booking-today', 'booking-next']) this.get(key).disabled = flag;
    }
}

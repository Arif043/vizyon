import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { weekdays, formatDay, fieldErrors, labelled, quietButton } from './appointment-fields.js';

const exceptionKeys = ['date', 'kind', 'start', 'end', 'note'];
const kindLabels = { day: 'Geschlossen (ganztägig)', closed: 'Geschlossen', open: 'Zusätzlich geöffnet' };

/** Weekly opening hours and dated exceptions; both apply to every staff member. */
export class HoursEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.rows = {}; this.sequence = 0;
        this.get('hours-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('hours-form').addEventListener('input', () => this.changed());
        this.get('exception-form').addEventListener('submit', event => { event.preventDefault(); this.addException(); });
        this.get('exception-kind').addEventListener('change', () => this.toggleTimes());
        this.toggleTimes();
    }
    changed() { this.dirty = true; this.get('hours-dirty').hidden = false; }
    render(data) {
        this.get('timezone').textContent = `Alle Zeiten gelten in der Zeitzone ${data.timezone}. Du änderst sie unter „Allgemein“ bei „Sprache und Darstellung“.`;
        if (!this.dirty) { this.revision = data.hours.revision; this.renderWeek(data.hours.intervals); }
        this.renderExceptions(data.exceptions);
    }
    renderWeek(intervals) {
        this.get('hours-dirty').hidden = true;
        const days = weekdays.map((label, index) => {
            const day = index + 1; const group = elementNode('fieldset', '', 'appointment-day'); group.append(elementNode('legend', label));
            const list = elementNode('div', '', 'appointment-periods'); const closed = elementNode('p', 'Geschlossen', 'general-hint');
            const add = quietButton('Zeitraum hinzufügen', `Zeitraum am ${label} hinzufügen`);
            const body = elementNode('div', '', 'appointment-day-body'); const actions = elementNode('div', '', 'appointment-day-actions');
            this.rows[day] = { list, closed, items: [] };
            add.addEventListener('click', () => { this.period(day, '09:00', '17:00', true); this.changed(); });
            actions.append(closed, add); body.append(list, actions); group.append(body);
            return group;
        });
        this.get('week').replaceChildren(...days);
        for (const { weekday, start, end } of intervals) this.period(weekday, start, end === '24:00' ? '00:00' : end);
        for (const day of Object.keys(this.rows)) this.sync(Number(day));
    }
    period(day, start, end, focus = false) {
        const id = `appointment-period-${++this.sequence}`; const row = elementNode('div', '', 'appointment-period');
        const from = labelled(`${id}-start`, 'Von', 'time', start); const until = labelled(`${id}-end`, 'Bis', 'time', end);
        from.input.step = until.input.step = 300; from.input.required = until.input.required = true;
        const remove = quietButton('Entfernen', `Zeitraum ${start} bis ${end} am ${weekdays[day - 1]} entfernen`);
        const item = { row, start: from.input, end: until.input };
        remove.addEventListener('click', () => { this.rows[day].items = this.rows[day].items.filter(entry => entry !== item); this.sync(day); this.changed(); });
        row.append(from.wrapper, until.wrapper, remove);
        this.rows[day].items.push(item); this.sync(day);
        if (focus) from.input.focus();
    }
    sync(day) {
        const { list, closed, items } = this.rows[day];
        list.replaceChildren(...items.map(item => item.row)); closed.hidden = items.length > 0;
    }
    payload() {
        const intervals = [];
        for (const [day, { items }] of Object.entries(this.rows)) {
            for (const { start, end } of items) intervals.push({ weekday: Number(day), start: start.value, end: end.value === '00:00' ? '24:00' : end.value });
        }
        return { revision: this.revision, intervals };
    }
    save() {
        if (this.owner.saving) return;
        const payload = this.payload();
        if (payload.intervals.some(item => !item.start || !item.end)) return this.owner.error(Object.assign(new Error('Bitte bei jedem Zeitraum Beginn und Ende angeben.'), { status: 422 }));
        return this.owner.write('/hours', payload, 'Öffnungszeiten gespeichert.', { retry: () => this.save(), done: () => { this.dirty = false; }, describe: key => this.describe(key, payload) });
    }
    /** Turns server keys like weekday.1 or intervals.3 into readable labels for the error list. */
    describe(key, payload) {
        const [kind, index] = key.split('.');
        if (kind === 'weekday') return weekdays[Number(index) - 1];
        if (kind === 'intervals') { const item = payload.intervals[Number(index)]; return item ? `${weekdays[item.weekday - 1]} ${item.start}–${item.end}` : ''; }
        return '';
    }
    toggleTimes() {
        const whole = this.get('exception-kind').value === 'day';
        for (const part of ['times-start', 'times-end']) this.get(`exception-${part}`).hidden = whole;
        this.get('exception-start').required = this.get('exception-end').required = !whole;
    }
    renderExceptions(items) {
        this.get('exceptions-empty').hidden = items.length > 0;
        this.get('exceptions').replaceChildren(...items.map(item => {
            const kind = item.kind === 'closed' && item.start === null ? 'day' : item.kind;
            const times = item.start === null ? '' : ` · ${item.start}–${item.end}`;
            const entry = elementNode('li', '', 'appointment-entry');
            const text = elementNode('span', `${formatDay(item.date)} · ${kindLabels[kind]}${times}${item.note ? ' · ' + item.note : ''}`);
            const remove = quietButton('Löschen', `Ausnahme am ${formatDay(item.date)} löschen`);
            remove.addEventListener('click', () => this.deleteException(item));
            entry.append(text, remove);
            return entry;
        }));
    }
    async deleteException(item) {
        if (this.owner.saving || !await dialogs.confirm(`Ausnahme am ${formatDay(item.date)} löschen?`)) return;
        await this.owner.write(`/exceptions/${item.id}/delete`, {}, 'Ausnahme gelöscht.', { retry: () => this.deleteException(item) });
    }
    exceptionPayload() {
        const kind = this.get('exception-kind').value; const whole = kind === 'day'; const end = this.get('exception-end').value;
        return { date: this.get('exception-date').value, kind: whole ? 'closed' : kind, start: whole ? null : this.get('exception-start').value,
            end: whole ? null : (end === '00:00' ? '24:00' : end), note: this.get('exception-note').value };
    }
    async addException() {
        if (this.owner.saving) return;
        const reset = () => { for (const key of ['date', 'start', 'end', 'note']) this.get(`exception-${key}`).value = ''; fieldErrors(this.get, 'exception', exceptionKeys); };
        await this.owner.write('/exceptions', this.exceptionPayload(), 'Ausnahme hinzugefügt.',
            { retry: () => this.addException(), done: reset, fields: fields => fieldErrors(this.get, 'exception', exceptionKeys, fields) });
    }
    busy(flag) { this.get('week-fields').disabled = this.get('exception-fields').disabled = this.get('hours-save').disabled = flag; }
}

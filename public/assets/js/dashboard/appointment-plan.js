import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { weekdays, formatDay, fieldErrors, quietButton } from './appointment-fields.js';
import { weekday } from './appointment-calendar.js';

const slotKeys = ['weekday', 'start', 'typeId'];
const closureKeys = ['date', 'slotId', 'note'];
const labels = { weekday: 'Wochentag', start: 'Beginn', typeId: 'Terminart', date: 'Datum', slotId: 'Gesperrt', note: 'Notiz' };

/** Adds a duration in minutes to "HH:MM"; slots never cross midnight. */
export function slotEnd(start, duration) {
    const total = Number(start.slice(0, 2)) * 60 + Number(start.slice(3, 5)) + duration;
    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

function option(text, value) { const item = elementNode('option', text); item.value = String(value); return item; }

/** The weekly plan: fixed slots per weekday, each date of a slot takes one booking, and blocked dates. */
export class PlanEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.data = null;
        this.get('slot-weekday').append(...weekdays.map((label, index) => option(label, index + 1)));
        this.get('slot-form').addEventListener('submit', event => { event.preventDefault(); this.addSlot(); });
        this.get('closure-form').addEventListener('submit', event => { event.preventDefault(); this.addClosure(); });
        this.get('closure-date').addEventListener('change', () => this.closureSlots());
    }
    render(data) {
        this.data = data;
        this.get('timezone').textContent = `Alle Zeiten gelten in der Zeitzone ${data.timezone}. Jeder Slot ist pro Datum einmal buchbar.`;
        this.renderWeek(); this.typeOptions(); this.closureSlots(); this.renderClosures();
        this.get('slot-add').disabled = !data.types.length;
    }
    type(id) { return this.data.types.find(type => type.id === id); }
    typeName(type) { return type.texts[this.data.defaultLocale]?.name || Object.values(type.texts)[0]?.name || `Terminart ${type.id}`; }
    /** Describes a slot as "09:00–09:30 · Beratung", with a note when its type is inactive. */
    describe(slot) {
        const type = this.type(slot.typeId);
        return `${slot.start}–${slotEnd(slot.start, type.duration)} · ${this.typeName(type)}${type.active ? '' : ' (inaktiv, nicht buchbar)'}`;
    }
    renderWeek() {
        const days = weekdays.map((label, index) => {
            const slots = this.data.slots.filter(slot => slot.weekday === index + 1);
            const day = elementNode('section', '', 'appointment-day'); const heading = elementNode('h4', label); heading.id = `appointment-plan-day-${index + 1}`;
            day.setAttribute('aria-labelledby', heading.id);
            const list = elementNode('ul', '', 'appointment-entries');
            list.append(...slots.map(slot => {
                const entry = elementNode('li', '', 'appointment-entry'); const remove = quietButton('Löschen', `Slot am ${label} um ${slot.start} löschen`);
                remove.addEventListener('click', () => this.deleteSlot(slot, label));
                entry.append(elementNode('span', this.describe(slot)), remove); return entry;
            }));
            day.append(heading, slots.length ? list : elementNode('p', 'Keine Slots', 'general-hint')); return day;
        });
        this.get('week').replaceChildren(...days);
    }
    typeOptions() {
        const select = this.get('slot-typeId'); const previous = select.value; const types = this.data.types;
        select.replaceChildren(...types.map(type => option(`${this.typeName(type)} · ${type.duration} Min.${type.active ? '' : ' · inaktiv'}`, type.id)));
        if (types.some(type => String(type.id) === previous)) select.value = previous;
        this.get('slot-types').hidden = types.length > 0;
    }
    /** Offers the whole day and the slots of the chosen date's weekday. */
    closureSlots() {
        const select = this.get('closure-slotId'); const previous = select.value; const date = this.get('closure-date').value;
        const slots = date ? this.data.slots.filter(slot => slot.weekday === weekday(date) + 1) : [];
        select.replaceChildren(option('Ganzer Tag', ''), ...slots.map(slot => option(`Nur ${this.describe(slot)}`, slot.id)));
        if (slots.some(slot => String(slot.id) === previous)) select.value = previous;
    }
    renderClosures() {
        const items = this.data.closures; this.get('closures-empty').hidden = items.length > 0;
        this.get('closures').replaceChildren(...items.map(item => {
            const slot = this.data.slots.find(entry => entry.id === item.slotId);
            const text = `${formatDay(item.date)} · ${slot ? this.describe(slot) : 'Ganzer Tag'}${item.note ? ' · ' + item.note : ''}`;
            const entry = elementNode('li', '', 'appointment-entry'); const remove = quietButton('Freigeben', `Sperre am ${formatDay(item.date)} aufheben`);
            remove.addEventListener('click', () => this.deleteClosure(item));
            entry.append(elementNode('span', text), remove); return entry;
        }));
    }
    async addSlot() {
        if (this.owner.saving) return;
        const payload = { weekday: Number(this.get('slot-weekday').value), start: this.get('slot-start').value, typeId: Number(this.get('slot-typeId').value) || null };
        await this.owner.write('/slots', payload, 'Slot hinzugefügt.', { retry: () => this.addSlot(), describe: key => labels[key] || '',
            done: () => { this.get('slot-start').value = ''; }, fields: fields => fieldErrors(this.get, 'slot', slotKeys, fields) });
    }
    async deleteSlot(slot, day) {
        if (this.owner.saving || !await dialogs.confirm(`Slot am ${day} um ${slot.start} löschen? Bereits gebuchte Termine bleiben bestehen.`)) return;
        await this.owner.write(`/slots/${slot.id}/delete`, {}, 'Slot gelöscht.', { retry: () => this.deleteSlot(slot, day) });
    }
    async addClosure() {
        if (this.owner.saving) return;
        const slot = this.get('closure-slotId').value;
        const payload = { date: this.get('closure-date').value, slotId: slot ? Number(slot) : null, note: this.get('closure-note').value };
        const reset = () => { for (const key of ['date', 'note']) this.get(`closure-${key}`).value = ''; this.closureSlots(); };
        await this.owner.write('/closures', payload, payload.slotId ? 'Slot gesperrt.' : 'Tag gesperrt.', { retry: () => this.addClosure(), describe: key => labels[key] || '',
            done: reset, fields: fields => fieldErrors(this.get, 'closure', closureKeys, fields) });
    }
    async deleteClosure(item) {
        if (this.owner.saving || !await dialogs.confirm(`Sperre am ${formatDay(item.date)} aufheben?`)) return;
        await this.owner.write(`/closures/${item.id}/delete`, {}, 'Sperre aufgehoben.', { retry: () => this.deleteClosure(item) });
    }
    busy(flag) {
        const empty = !this.data?.types.length;
        this.get('slot-fields').disabled = flag; this.get('slot-add').disabled = flag || empty; this.get('closure-fields').disabled = flag;
        for (const button of this.get('week').querySelectorAll('button')) button.disabled = flag;
    }
}

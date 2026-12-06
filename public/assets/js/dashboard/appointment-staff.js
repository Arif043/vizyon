import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { FeedPanel } from './appointment-feed.js';
import { fieldErrors, numberValue, formatDay, formatMoment, addDays, quietButton } from './appointment-fields.js';

const keys = ['name', 'email', 'dailyLimit', 'userId', 'typeIds'];
const labels = { name: 'Name', email: 'E-Mail', dailyLimit: 'Buchungen pro Tag', userId: 'Benutzerkonto', typeIds: 'Bietet an', active: 'Aktiv' };
const defaults = { name: '', email: '', active: true, dailyLimit: null, user: null, typeIds: [], absences: [] };

/** List and form of staff members, their offered types and absences. */
export class StaffEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.checks = []; this.feed = new FeedPanel(owner);
        this.get('staff-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('staff-form').addEventListener('input', () => this.changed());
        this.get('staff-delete').addEventListener('click', () => this.remove());
        this.get('absence-form').addEventListener('submit', event => { event.preventDefault(); this.addAbsence(); });
        this.get('absence-allDay').addEventListener('change', () => this.toggleAllDay());
    }
    changed() { this.dirty = true; this.get('staff-dirty').hidden = false; }
    render(data, id) {
        const staff = data.staff; this.get('staff-split').dataset.view = id ? 'detail' : 'overview';
        this.get('staff-count').textContent = `${staff.length} Mitarbeiter`;
        this.get('staff-empty').hidden = staff.length > 0;
        this.get('staff-list').replaceChildren(...staff.map(member => this.link(member, id)));
        const member = id === 'new' ? null : staff.find(item => item.id === id);
        this.get('staff-form').hidden = !id || (id !== 'new' && !member);
        this.get('absence-form').hidden = !member;
        this.feed.render(data, member || null);
        if (this.get('staff-form').hidden) { this.dirty = false; return; }
        if (!(this.dirty && this.current?.id === member?.id)) this.fill(data, member);
        if (member) this.renderAbsences(member);
    }
    link(member, active) {
        const anchor = elementNode('a', member.name); anchor.href = `#appointments/staff/${member.id}`; anchor.dataset.appointmentLink = '';
        const meta = elementNode('span', '', 'campaign-meta'); const state = elementNode('span', member.active ? 'Aktiv' : 'Inaktiv', 'campaign-state');
        state.dataset.status = member.active ? 'active' : 'draft';
        const away = member.absences.length ? ` · ${member.absences.length} ${member.absences.length === 1 ? 'Abwesenheit' : 'Abwesenheiten'}` : '';
        meta.append(state, elementNode('span', `${member.typeIds.length} ${member.typeIds.length === 1 ? 'Terminart' : 'Terminarten'}${away}`));
        anchor.append(meta); if (member.id === active) anchor.setAttribute('aria-current', 'page');
        const item = elementNode('li'); item.append(anchor); return item;
    }
    fill(data, member) {
        this.current = member; this.dirty = false; this.get('staff-dirty').hidden = true; this.errors();
        const values = member || defaults;
        this.get('staff-title').textContent = member ? member.name : 'Neuer Mitarbeiter';
        this.get('staff-name').value = values.name; this.get('staff-email').value = values.email;
        this.get('staff-dailyLimit').value = values.dailyLimit === null ? '' : String(values.dailyLimit);
        this.get('staff-active').checked = values.active; this.get('staff-delete').hidden = !member;
        this.renderUsers(data, values.user); this.renderTypes(data, values.typeIds);
    }
    renderUsers(data, user) {
        const select = this.get('staff-userId'); const options = [{ id: '', label: 'Kein Konto' }, ...data.users];
        if (user && !data.users.some(item => item.id === user.id)) options.push(user);
        select.replaceChildren(...options.map(item => { const option = elementNode('option', item.label); option.value = String(item.id); return option; }));
        select.value = user ? String(user.id) : ''; select.disabled = !data.linkUsers;
        this.get('staff-userId-help').textContent = data.linkUsers ? 'Später sieht der Benutzer hier seine eigenen Buchungen.' : 'Nur Administratoren können ein Benutzerkonto verknüpfen.';
    }
    renderTypes(data, selected) {
        this.checks = data.types.map(type => {
            const label = elementNode('label', '', 'campaign-choice'); const input = document.createElement('input');
            input.type = 'checkbox'; input.value = String(type.id); input.checked = selected.includes(type.id);
            const name = type.texts[data.defaultLocale]?.name || Object.values(type.texts)[0]?.name || `Terminart ${type.id}`;
            label.append(input, elementNode('span', type.active ? name : `${name} (inaktiv)`)); return { label, input, id: type.id };
        });
        this.get('staff-types').replaceChildren(...this.checks.map(check => check.label));
        this.get('staff-types-empty').hidden = data.types.length > 0;
    }
    renderAbsences(member) {
        this.get('absences-empty').hidden = member.absences.length > 0;
        this.get('absences').replaceChildren(...member.absences.map(absence => {
            const entry = elementNode('li', '', 'appointment-entry');
            const text = `${this.period(absence)}${absence.note ? ' · ' + absence.note : ''}`;
            const remove = quietButton('Löschen', `Abwesenheit ${this.period(absence)} löschen`);
            remove.addEventListener('click', () => this.deleteAbsence(absence));
            entry.append(elementNode('span', text), remove); return entry;
        }));
    }
    period(absence) {
        const whole = absence.start.endsWith('T00:00') && absence.end.endsWith('T00:00');
        if (!whole) return `${formatMoment(absence.start)} bis ${formatMoment(absence.end)}`;
        const last = addDays(absence.end.slice(0, 10), -1); const first = absence.start.slice(0, 10);
        return first === last ? `${formatDay(first)}, ganztägig` : `${formatDay(first)} bis ${formatDay(last)}, ganztägig`;
    }
    payload() {
        const user = this.get('staff-userId').value;
        return { version: this.current?.version ?? 0, name: this.get('staff-name').value, email: this.get('staff-email').value,
            active: this.get('staff-active').checked, dailyLimit: numberValue(this.get('staff-dailyLimit')),
            typeIds: this.checks.filter(check => check.input.checked).map(check => check.id), userId: user === '' ? null : Number(user) };
    }
    errors(fields = {}) { fieldErrors(this.get, 'staff', keys, fields); }
    save() {
        if (this.owner.saving) return;
        const known = this.owner.data.staff.map(member => member.id); const editing = this.current;
        return this.owner.write(editing ? `/staff/${editing.id}` : '/staff', this.payload(), 'Mitarbeiter gespeichert.', {
            retry: () => this.save(), done: () => { this.dirty = false; }, fields: fields => this.errors(fields), describe: key => labels[key] || '',
            next: data => `#appointments/staff/${editing?.id ?? data.staff.find(member => !known.includes(member.id))?.id ?? ''}`,
        });
    }
    async remove() {
        const member = this.current;
        if (!member || this.owner.saving || !await dialogs.confirm(`Mitarbeiter „${member.name}“ mit allen Abwesenheiten löschen?`)) return;
        this.dirty = false;
        await this.owner.write(`/staff/${member.id}/delete`, { version: member.version }, 'Mitarbeiter gelöscht.', { retry: () => this.remove(), next: () => '#appointments/staff' });
    }
    toggleAllDay() {
        const whole = this.get('absence-allDay').checked;
        for (const key of ['start', 'end']) { const input = this.get(`absence-${key}`); input.value = ''; input.type = whole ? 'date' : 'datetime-local'; }
        this.get('absence-end-label').textContent = whole ? 'Bis einschließlich' : 'Bis';
    }
    absencePayload() {
        const start = this.get('absence-start').value; const end = this.get('absence-end').value; const note = this.get('absence-note').value;
        if (!this.get('absence-allDay').checked) return { start, end, note };
        return { start: start ? `${start}T00:00` : '', end: end ? `${addDays(end, 1)}T00:00` : '', note };
    }
    async addAbsence() {
        const member = this.current; if (!member || this.owner.saving) return;
        const reset = () => { for (const key of ['start', 'end', 'note']) this.get(`absence-${key}`).value = ''; fieldErrors(this.get, 'absence', ['start', 'end', 'note']); };
        await this.owner.write(`/staff/${member.id}/absences`, this.absencePayload(), 'Abwesenheit hinzugefügt.', {
            retry: () => this.addAbsence(), done: reset, fields: fields => fieldErrors(this.get, 'absence', ['start', 'end', 'note'], fields) });
    }
    async deleteAbsence(absence) {
        if (this.owner.saving || !await dialogs.confirm(`Abwesenheit ${this.period(absence)} löschen?`)) return;
        await this.owner.write(`/absences/${absence.id}/delete`, {}, 'Abwesenheit gelöscht.', { retry: () => this.deleteAbsence(absence) });
    }
    busy(flag) {
        for (const key of ['staff-contact', 'staff-typeIds', 'absence-fields']) this.get(key).disabled = flag;
        this.get('staff-save').disabled = this.get('staff-delete').disabled = flag;
        this.feed.busy(flag);
    }
}

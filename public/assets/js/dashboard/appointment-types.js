import { elementNode } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { fieldErrors, numberValue } from './appointment-fields.js';

const numbers = ['duration', 'slotInterval', 'bufferBefore', 'bufferAfter', 'leadMinutes', 'windowDays', 'position'];
const labels = { duration: 'Dauer', slotInterval: 'Raster', bufferBefore: 'Puffer davor', bufferAfter: 'Puffer danach', leadMinutes: 'Vorlaufzeit', windowDays: 'Buchbar im Voraus', position: 'Reihenfolge', location: 'Ort', texts: 'Sprachen' };
const languageNames = new Intl.DisplayNames(['de'], { type: 'language' });
const defaults = { duration: 30, slotInterval: 15, bufferBefore: 0, bufferAfter: 0, leadMinutes: 240, windowDays: 60, position: 0, location: '', active: true, texts: {} };

/** List and form of appointment types (Terminarten) with names per website language. */
export class TypeEditor {
    constructor(owner) {
        this.owner = owner; this.get = owner.get; this.dirty = false; this.texts = {};
        this.get('type-form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('type-form').addEventListener('input', () => this.changed());
        this.get('type-delete').addEventListener('click', () => this.remove());
    }
    changed() { this.dirty = true; this.get('type-dirty').hidden = false; }
    name(type, locale) { return type.texts[locale]?.name || Object.values(type.texts)[0]?.name || `Terminart ${type.id}`; }
    render(data, id) {
        const types = data.types; this.get('type-split').dataset.view = id ? 'detail' : 'overview';
        this.get('type-count').textContent = `${types.length} ${types.length === 1 ? 'Terminart' : 'Terminarten'}`;
        this.get('type-empty').hidden = types.length > 0;
        this.get('type-list').replaceChildren(...types.map(type => this.link(type, data, id)));
        const type = id === 'new' ? null : types.find(item => item.id === id);
        this.get('type-form').hidden = !id || (id !== 'new' && !type);
        if (this.get('type-form').hidden) { this.dirty = false; return; }
        if (!(this.dirty && this.current?.id === type?.id)) this.fill(data, type);
    }
    link(type, data, active) {
        const anchor = elementNode('a', this.name(type, data.defaultLocale)); anchor.href = `#appointments/types/${type.id}`; anchor.dataset.appointmentLink = '';
        const meta = elementNode('span', '', 'campaign-meta'); const state = elementNode('span', type.active ? 'Aktiv' : 'Inaktiv', 'campaign-state');
        state.dataset.status = type.active ? 'active' : 'draft';
        meta.append(state, elementNode('span', `${type.duration} Min. · ${type.staffIds.length} ${type.staffIds.length === 1 ? 'Mitarbeiter' : 'Mitarbeiter'}`));
        anchor.append(meta); if (type.id === active) anchor.setAttribute('aria-current', 'page');
        const item = elementNode('li'); item.append(anchor); return item;
    }
    fill(data, type) {
        this.current = type; this.dirty = false; this.get('type-dirty').hidden = true; this.errors();
        const values = type || defaults; this.locales = data.locales; this.defaultLocale = data.defaultLocale;
        this.get('type-title').textContent = type ? this.name(type, data.defaultLocale) : 'Neue Terminart';
        for (const key of numbers) this.get(`type-${key}`).value = String(values[key]);
        this.get('type-location').value = values.location; this.get('type-active').checked = values.active;
        this.get('type-delete').hidden = !type;
        const staff = type ? data.staff.filter(member => type.staffIds.includes(member.id)).map(member => member.name) : [];
        this.get('type-staff').textContent = type ? (staff.length ? `Angeboten von: ${staff.join(', ')}.` : 'Noch kein Mitarbeiter bietet diese Terminart an. Ordne sie unter „Mitarbeiter“ zu.') : '';
        this.renderTexts(values.texts);
    }
    renderTexts(texts) {
        this.texts = {};
        const groups = this.locales.map(locale => {
            const group = elementNode('fieldset', '', 'appointment-language'); const main = locale === this.defaultLocale;
            group.append(elementNode('legend', `${languageNames.of(locale)}${main ? ' · Standardsprache' : ''}`));
            const name = this.input(`type-name-${locale}`, main ? 'Name · Pflichtfeld' : 'Name', 'input', texts[locale]?.name || '');
            const description = this.input(`type-description-${locale}`, 'Beschreibung (optional)', 'textarea', texts[locale]?.description || '');
            name.input.maxLength = 120; name.input.required = main; if (main) name.input.setAttribute('aria-required', 'true');
            description.input.maxLength = 1000; description.input.rows = 3;
            this.texts[locale] = { name: name.input, description: description.input };
            group.append(name.wrapper, description.wrapper); return group;
        });
        this.get('type-languages').replaceChildren(...groups);
    }
    input(key, label, tag, value) {
        const id = `appointment-${key}`; const wrapper = elementNode('div', '', 'campaign-field');
        const caption = elementNode('label', label); caption.htmlFor = id;
        const input = document.createElement(tag); input.id = id; input.value = value;
        const error = elementNode('p', '', 'field-error'); error.id = `${id}-error`; error.hidden = true; input.setAttribute('aria-describedby', error.id);
        wrapper.append(caption, input, error); return { wrapper, input };
    }
    payload() {
        const texts = {};
        for (const [locale, fields] of Object.entries(this.texts)) texts[locale] = { name: fields.name.value, description: fields.description.value };
        const values = { version: this.current?.version ?? 0, texts, location: this.get('type-location').value, active: this.get('type-active').checked };
        for (const key of numbers) values[key] = numberValue(this.get(`type-${key}`));
        return values;
    }
    errors(fields = {}) {
        fieldErrors(this.get, 'type', [...numbers, 'location'], fields);
        for (const locale of Object.keys(this.texts)) fieldErrors(this.get, 'type', [`name-${locale}`, `description-${locale}`],
            { [`name-${locale}`]: fields[`texts.${locale}.name`], [`description-${locale}`]: fields[`texts.${locale}.description`] });
    }
    describe(key) {
        const [field, locale, part] = key.split('.');
        return field === 'texts' && locale ? `${part === 'description' ? 'Beschreibung' : 'Name'} (${languageNames.of(locale)})` : labels[field] || '';
    }
    save() {
        if (this.owner.saving) return;
        const known = this.owner.data.types.map(type => type.id); const editing = this.current;
        return this.owner.write(editing ? `/types/${editing.id}` : '/types', this.payload(), 'Terminart gespeichert.', {
            retry: () => this.save(), done: () => { this.dirty = false; }, fields: fields => this.errors(fields), describe: key => this.describe(key),
            next: data => `#appointments/types/${editing?.id ?? data.types.find(type => !known.includes(type.id))?.id ?? ''}`,
        });
    }
    async remove() {
        const type = this.current;
        if (!type || this.owner.saving || !await dialogs.confirm(`Terminart „${this.get('type-title').textContent}“ löschen? Mitarbeiter bieten sie danach nicht mehr an.`)) return;
        this.dirty = false;
        await this.owner.write(`/types/${type.id}/delete`, { version: type.version }, 'Terminart gelöscht.', { retry: () => this.remove(), next: () => '#appointments/types' });
    }
    busy(flag) { for (const key of ['texts', 'settings']) this.get(`type-${key}`).disabled = flag; this.get('type-save').disabled = this.get('type-delete').disabled = flag; }
}

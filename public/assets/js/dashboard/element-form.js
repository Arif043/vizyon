import { elementNode, elementState, stateSize } from './element-core.js';
import { ElementFields } from './element-fields.js';
import { ElementMedia } from './element-media.js';
import { ElementSorting } from './element-sorting.js';
import { dialogs } from './action-dialog.js';
import { hydrateElements, sectionPayload } from './element-values.js';

/** Names a repeatable entry in its collapsed row by its first filled text field. */
function instanceTitle(definition, instance) {
    for (const [key, child] of Object.entries(definition.elements)) {
        const value = child.type === 'text' ? instance.fields[key]?.value?.trim() : '';
        if (value) return value.length > 80 ? `${value.slice(0, 79)}…` : value;
    }
    return 'Noch ohne Inhalt';
}

/** Renders config-defined local form drafts without conflating them with persisted section content. */
export class ElementForm {
    constructor(root, changed, prefix = 'content-element') {
        this.root = root; this.changed = changed; this.fields = new ElementFields(this); this.media = new ElementMedia(this);
        this.controls = new Map(); this.expanded = new Set();
        this.sorting = new ElementSorting(this); this.busy = false;
        this.live = true;
        this.prefix = prefix;
    }
    get(name) { return this.root.querySelector(`#${this.prefix}-${name}`); }
    render(definitions, canEdit, values, media = []) {
        this.definitions = definitions; this.canEdit = canEdit; this.expanded.clear(); this.state = values ? hydrateElements(definitions, values, media) : elementState(definitions);
        this.get('status').textContent = '';
        this.redraw();
        this.get('readonly').hidden = canEdit;
    }
    redraw(focusId) {
        this.media.dispose();
        this.sorting.cancel();
        this.controls.clear();
        const host = this.get('fields'); host.replaceChildren(); host.disabled = this.busy || !this.canEdit;
        host.append(elementNode('legend', 'Konfigurierte Elemente', 'sr-only'));
        this.map(host, this.definitions, this.state);
        this.drawn?.(); // lets a host (visual editor) adjust the fresh controls
        if (focusId) {
            const target = this.root.querySelector(`#${focusId}`);
            if (target && !target.disabled) target.focus(); else { host.tabIndex = -1; host.focus(); }
        }
    }
    clear() {
        this.media.dispose();
        this.sorting.cancel();
        this.controls.clear();
        this.state = null; this.definitions = null;
        this.get('fields').replaceChildren();
    }
    map(host, definitions, state, path = 'elements') {
        for (const [key, definition] of Object.entries(definitions)) {
            const entry = state[key];
            entry.path = `${path}.${key}`;
            entry.kind = definition.type;
            if (['text', 'number', 'date'].includes(definition.type)) this.fields.scalar(host, definition, entry);
            else {
                const group = elementNode('fieldset', '', 'element-group');
                group.append(elementNode('legend', definition.label)); host.append(group);
                if (definition.type === 'container') this.container(group, definition, entry);
                else if (definition.type === 'link') this.fields.link(group, definition, entry);
                else this.media.render(group, definition, entry);
            }
        }
    }
    container(host, definition, entry) {
        if (definition.help) host.append(elementNode('p', definition.help, 'general-hint'));
        const minimum = Math.max(definition.minInstances || 0, definition.required ? 1 : 0);
        if (definition.repeatable) host.append(elementNode('p', `${entry.instances.length} von maximal ${definition.maxInstances ?? 100}${minimum ? ` · mindestens ${minimum}` : ''}`, 'general-hint'));
        if (!entry.instances.length) host.append(elementNode('p', definition.allowAdd ? 'Noch keine Instanzen. Füge den ersten Eintrag hinzu.' : 'Keine Instanzen konfiguriert. Weitere Einträge sind nicht freigegeben.', 'general-hint'));
        entry.instances.forEach((instance, index) => this.instance(host, definition, entry.instances, instance, index, entry.path));
        if (definition.repeatable && definition.allowAdd) {
            const add = this.button(`${definition.instanceLabel || 'Eintrag'} hinzufügen`, () => this.add(entry, definition));
            add.id = `element-${entry.id}-add`; add.disabled = !this.canEdit || entry.instances.length >= (definition.maxInstances ?? 100);
            host.append(add);
        }
    }
    /**
     * Repeatable entries collapse to a summary row (label + first text). Order and remove actions stay
     * outside the disclosure, so collapsed entries can still be sorted. Single entries start open.
     */
    instance(host, definition, instances, instance, index, path) {
        if (!definition.repeatable) { this.map(host, definition.elements, instance.fields, `${path}.${instance.id}.elements`); return; }
        const label = `${definition.instanceLabel || definition.label} ${index + 1}`;
        const row = elementNode('div', '', 'element-instance'); const details = elementNode('details', '', 'element-instance-details');
        details.open = instances.length === 1 || this.expanded.has(instance.id);
        details.addEventListener('toggle', () => { if (details.open) this.expanded.add(instance.id); else this.expanded.delete(instance.id); });
        const preview = elementNode('span', instanceTitle(definition, instance), 'element-instance-preview');
        const summary = elementNode('summary', '', 'element-instance-summary');
        summary.append(elementNode('span', label, 'element-instance-label'), preview);
        details.addEventListener('input', () => { preview.textContent = instanceTitle(definition, instance); });
        const body = elementNode('fieldset', '', 'element-instance-body');
        body.append(elementNode('legend', label, 'sr-only'));
        this.map(body, definition.elements, instance.fields, `${path}.${instance.id}.elements`);
        details.append(summary, body);
        row.append(details, this.actions(instances, instance, definition, row)); host.append(row);
    }
    add(entry, definition) {
        try {
            const fields = elementState(definition.elements, { count: stateSize(this.state) + 1 });
            const id = crypto.randomUUID(); this.expanded.add(id);
            entry.instances.push({ id, fields }); this.changed(); this.redraw(`element-${entry.id}-add`);
        } catch (error) {
            const status = this.get('status'); status.textContent = error.message;
        }
    }
    button(label, action, disabled = false) {
        const button = elementNode('button', label, 'button button-secondary'); button.type = 'button'; button.disabled = !this.canEdit || disabled;
        button.addEventListener('click', () => { if (this.canEdit && !this.busy && !button.disabled) action(); }); return button;
    }
    actions(list, item, definition, row) {
        const host = elementNode('div', '', 'preferences-actions');
        const index = list.indexOf(item);
        if (definition.sortable) {
            const label = `${definition.instanceLabel || definition.label || 'Bild'} ${index + 1}`;
            if (row) host.append(this.sorting.handle(row, list, item, label));
            for (const offset of [-1, 1]) host.append(this.sorting.arrow(list, item, offset, label));
        }
        if (definition.allowDelete) host.append(this.button('Entfernen', async () => {
            const state = this.state;
            if (!await dialogs.confirm('Diesen Eintrag mit allen Eingaben entfernen? Die Änderung wird beim Speichern übernommen.') || !this.canEdit || this.busy || state !== this.state) return;
            const current = list.indexOf(item); if (current < 0) return;
            list.splice(current, 1); this.changed(); this.redraw(`${this.prefix}-fields`);
        }));
        return host;
    }
    payload(page) { return sectionPayload(this.definitions, this.state, page); }
    access(busy) {
        this.busy = busy;
        if (busy) this.sorting.cancel();
        this.get('fields').disabled = busy || !this.canEdit;
        const save = this.get('save'); if (save) { save.hidden = !this.canEdit; save.disabled = busy; }
    }
    validate() {
        const errors = {};
        for (const [path, control] of this.controls) { const message = control.validate(); if (message) errors[path] = message; }
        return errors;
    }
    errors(fields = {}) {
        const list = this.get('errors'); list.replaceChildren();
        for (const control of this.controls.values()) this.fields.error(control.input, control.error, '');
        for (const [path, message] of Object.entries(fields)) {
            const control = this.controls.get(path) || this.controls.get(path + '.url');
            if (!control) { list.append(elementNode('li', message)); continue; }
            for (let details = control.input.closest?.('details'); details; details = details.parentElement?.closest?.('details')) details.open = true;
            this.fields.error(control.input, control.error, message);
            const row = elementNode('li'); const link = elementNode('a', `${control.label}: ${message}`); link.href = `#${control.input.id}`;
            link.addEventListener('click', event => { event.preventDefault(); control.input.focus(); }); row.append(link); list.append(row);
        }
    }
}

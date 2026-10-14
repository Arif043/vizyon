import { elementNode, elementState, stateSize } from './element-core.js';
import { ElementFields } from './element-fields.js';
import { ElementMedia } from './element-media.js';
import { hydrateElements, sectionPayload } from './element-values.js';

/** Renders config-defined local form drafts without conflating them with persisted section content. */
export class ElementForm {
    constructor(root, changed) {
        this.root = root; this.changed = changed; this.fields = new ElementFields(this); this.media = new ElementMedia(this);
        this.controls = new Map();
    }
    render(definitions, canEdit, values, media = []) {
        this.definitions = definitions; this.canEdit = canEdit; this.state = values ? hydrateElements(definitions, values, media) : elementState(definitions);
        this.root.querySelector('#content-element-status').textContent = '';
        this.redraw();
        this.root.querySelector('#content-element-readonly').hidden = canEdit;
    }
    redraw(focusId) {
        this.controls.clear();
        const host = this.root.querySelector('#content-element-fields'); host.replaceChildren(); host.disabled = !this.canEdit;
        host.append(elementNode('legend', 'Lokale Eingaben für diesen Abschnitt', 'sr-only'));
        this.map(host, this.definitions, this.state);
        if (focusId) {
            const target = this.root.querySelector(`#${focusId}`);
            if (target && !target.disabled) target.focus(); else { host.tabIndex = -1; host.focus(); }
        }
    }
    clear() {
        this.controls.clear();
        this.state = null; this.definitions = null;
        this.root.querySelector('#content-element-fields').replaceChildren();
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
        if (definition.repeatable) host.append(elementNode('p', `${entry.instances.length} Instanzen · maximal ${definition.maxInstances ?? 100} · mindestens ${Math.max(definition.minInstances || 0, definition.required ? 1 : 0)} bei Veröffentlichung`, 'general-hint'));
        if (!entry.instances.length) host.append(elementNode('p', definition.allowAdd ? 'Noch keine Instanzen. Füge den ersten Eintrag hinzu.' : 'Keine Instanzen konfiguriert. Weitere Einträge sind nicht freigegeben.', 'general-hint'));
        entry.instances.forEach((instance, index) => this.instance(host, definition, entry.instances, instance, index, entry.path));
        if (definition.repeatable && definition.allowAdd) {
            const add = this.button(`${definition.instanceLabel || 'Eintrag'} hinzufügen`, () => this.add(entry, definition));
            add.id = `element-${entry.id}-add`; add.disabled = !this.canEdit || entry.instances.length >= (definition.maxInstances ?? 100);
            host.append(add);
        }
    }
    instance(host, definition, instances, instance, index, path) {
        const row = elementNode('fieldset', '', 'element-instance');
        row.append(elementNode('legend', `${definition.instanceLabel || definition.label}${definition.repeatable ? ' ' + (index + 1) : ''}`));
        this.map(row, definition.elements, instance.fields, `${path}.${instance.id}.elements`);
        if (definition.repeatable) row.append(this.actions(instances, instance, definition));
        host.append(row);
    }
    add(entry, definition) {
        try {
            const fields = elementState(definition.elements, { count: stateSize(this.state) + 1 });
            entry.instances.push({ id: crypto.randomUUID(), fields }); this.changed(); this.redraw(`element-${entry.id}-add`);
        } catch (error) {
            const status = this.root.querySelector('#content-element-status'); status.textContent = error.message;
        }
    }
    button(label, action, disabled = false) {
        const button = elementNode('button', label, 'button button-secondary'); button.type = 'button'; button.disabled = !this.canEdit || disabled;
        button.addEventListener('click', () => { if (this.canEdit && !button.disabled) action(); }); return button;
    }
    actions(list, item, definition) {
        const host = elementNode('div', '', 'preferences-actions');
        const index = list.indexOf(item);
        if (definition.sortable) {
            for (const [label, offset] of [['Nach oben', -1], ['Nach unten', 1]]) {
                const id = `element-${item.id}-${offset === -1 ? 'up' : 'down'}`;
                const button = this.button(label, () => {
                    [list[index], list[index + offset]] = [list[index + offset], list[index]]; this.changed(); this.redraw(id);
                }, index + offset < 0 || index + offset >= list.length);
                button.id = id; host.append(button);
            }
        }
        if (definition.allowDelete) host.append(this.button('Entfernen', () => {
            if (!window.confirm('Diesen Eintrag mit allen Eingaben entfernen? Die Änderung wird beim Speichern übernommen.')) return;
            list.splice(index, 1); this.changed(); this.redraw('content-element-fields');
        }));
        return host;
    }
    payload(page) { return sectionPayload(this.definitions, this.state, page); }
    access(busy) {
        this.root.querySelector('#content-element-fields').disabled = busy || !this.canEdit;
        const save = this.root.querySelector('#content-element-save'); save.hidden = !this.canEdit; save.disabled = busy;
    }
    validate() {
        const errors = {};
        for (const [path, control] of this.controls) { const message = control.validate(); if (message) errors[path] = message; }
        return errors;
    }
    errors(fields = {}) {
        const list = this.root.querySelector('#content-element-errors'); list.replaceChildren();
        for (const control of this.controls.values()) this.fields.error(control.input, control.error, '');
        for (const [path, message] of Object.entries(fields)) {
            const control = this.controls.get(path) || this.controls.get(path + '.url');
            if (!control) { list.append(elementNode('li', message)); continue; }
            this.fields.error(control.input, control.error, message);
            const row = elementNode('li'); const link = elementNode('a', `${control.label}: ${message}`); link.href = `#${control.input.id}`;
            link.addEventListener('click', event => { event.preventDefault(); control.input.focus(); }); row.append(link); list.append(row);
        }
    }
}

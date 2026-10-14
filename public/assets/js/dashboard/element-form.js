import { elementNode, elementState, stateSize } from './element-core.js';
import { ElementFields } from './element-fields.js';
import { ElementMedia } from './element-media.js';

/** Renders config-defined local form drafts without conflating them with persisted section content. */
export class ElementForm {
    constructor(root, changed) {
        this.root = root; this.changed = changed; this.fields = new ElementFields(this); this.media = new ElementMedia(this);
        root.querySelector('#content-section-form').addEventListener('submit', event => event.preventDefault());
    }
    render(definitions, canEdit) {
        this.definitions = definitions; this.canEdit = canEdit; this.state = elementState(definitions);
        this.root.querySelector('#content-element-status').textContent = '';
        this.redraw();
        this.root.querySelector('#content-element-readonly').hidden = canEdit;
    }
    redraw(focusId) {
        const host = this.root.querySelector('#content-element-fields'); host.replaceChildren(); host.disabled = !this.canEdit;
        host.append(elementNode('legend', 'Lokale Eingaben für diesen Abschnitt', 'sr-only'));
        this.map(host, this.definitions, this.state);
        if (focusId) {
            const target = this.root.querySelector(`#${focusId}`);
            if (target && !target.disabled) target.focus(); else { host.tabIndex = -1; host.focus(); }
        }
    }
    clear() {
        this.state = null; this.definitions = null;
        this.root.querySelector('#content-element-fields').replaceChildren();
    }
    map(host, definitions, state) {
        for (const [key, definition] of Object.entries(definitions)) {
            const entry = state[key];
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
        entry.instances.forEach((instance, index) => this.instance(host, definition, entry.instances, instance, index));
        if (definition.repeatable && definition.allowAdd) {
            const add = this.button(`${definition.instanceLabel || 'Eintrag'} hinzufügen`, () => this.add(entry, definition));
            add.id = `element-${entry.id}-add`; add.disabled = !this.canEdit || entry.instances.length >= (definition.maxInstances ?? 100);
            host.append(add);
        }
    }
    instance(host, definition, instances, instance, index) {
        const row = elementNode('fieldset', '', 'element-instance');
        row.append(elementNode('legend', `${definition.instanceLabel || definition.label}${definition.repeatable ? ' ' + (index + 1) : ''}`));
        this.map(row, definition.elements, instance.fields);
        if (definition.repeatable) row.append(this.actions(instances, instance, definition));
        host.append(row);
    }
    add(entry, definition) {
        try {
            const fields = elementState(definition.elements, { count: stateSize(this.state) });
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
            if (!window.confirm('Diesen lokalen Eintrag mit allen Eingaben entfernen?')) return;
            list.splice(index, 1); this.changed(); this.redraw('content-element-fields');
        }));
        return host;
    }
}

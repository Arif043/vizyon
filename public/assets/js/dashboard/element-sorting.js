import { elementNode } from './element-core.js';

/** Shared, list-scoped ordering for nested containers and image series. */
export class ElementSorting {
    constructor(editor) { this.editor = editor; this.active = null; this.target = null; }
    allowed() { return this.editor.canEdit && !this.editor.busy; }
    desktop() { return Boolean(window.matchMedia?.('(any-hover: hover) and (any-pointer: fine)').matches); }
    icon(kind) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        for (const [key, value] of Object.entries({ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.75', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', focusable: 'false' })) svg.setAttribute(key, value);
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', { up: 'M12 19V5m-6 6 6-6 6 6', down: 'M12 5v14m-6-6 6 6 6-6', grip: 'M8 5h.01M16 5h.01M8 12h.01M16 12h.01M8 19h.01M16 19h.01' }[kind]);
        svg.append(path); return svg;
    }
    arrow(list, item, offset, label) {
        const index = list.indexOf(item); const direction = offset < 0 ? 'up' : 'down';
        const button = this.editor.button('', () => this.move(list, item, index + offset, label, `element-${item.id}-${direction}`), index + offset < 0 || index + offset >= list.length);
        button.className += ' element-order-button'; button.id = `element-${item.id}-${direction}`;
        const name = `${label} nach ${offset < 0 ? 'oben' : 'unten'} verschieben`;
        button.setAttribute('aria-label', name); button.title = name; button.append(this.icon(direction)); return button;
    }
    handle(row, list, item, label) {
        const button = this.editor.button('', () => {}); button.draggable = true;
        button.className += ' element-order-button element-drag-handle'; button.id = `element-${item.id}-drag`;
        button.setAttribute('aria-label', `${label} verschieben: ziehen oder Pfeiltasten verwenden`);
        button.title = 'Ziehen zum Verschieben · alternativ Pfeiltasten'; button.append(this.icon('grip'));
        button.addEventListener('keydown', event => {
            if (!['ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault(); event.stopPropagation();
            this.move(list, item, list.indexOf(item) + (event.key === 'ArrowUp' ? -1 : 1), label, button.id);
        });
        button.addEventListener('dragstart', event => this.start(event, row, list, item, label, button));
        button.addEventListener('dragend', event => { event.stopPropagation(); this.cancel(); });
        row.addEventListener('dragover', event => this.over(event, row, list, item));
        row.addEventListener('dragleave', event => { if (!row.contains(event.relatedTarget)) this.unmark(row); });
        row.addEventListener('drop', event => this.drop(event, row, list, item));
        return button;
    }
    start(event, row, list, item, label, handle) {
        event.stopPropagation();
        if (!this.allowed() || !this.desktop() || list.length < 2) { event.preventDefault(); return; }
        this.cancel(); this.active = { row, list, item, label, handle };
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('application/x-vizyon-order', item.id);
        event.dataTransfer.setDragImage(row, 0, 0); row.dataset.dragging = 'true';
    }
    accepts(list, item) { return this.allowed() && this.active?.list === list && this.active.item !== item; }
    over(event, row, list, item) {
        event.stopPropagation();
        if (!this.accepts(list, item)) return;
        event.preventDefault(); event.dataTransfer.dropEffect = 'move';
        if (this.target && this.target !== row) this.unmark(this.target);
        this.target = row; row.dataset.dropPosition = this.position(event, row);
    }
    position(event, row) {
        const bounds = row.getBoundingClientRect();
        return event.clientY < bounds.top + bounds.height / 2 ? 'before' : 'after';
    }
    drop(event, row, list, item) {
        event.stopPropagation();
        if (!this.accepts(list, item)) return;
        event.preventDefault();
        const active = this.active; const from = list.indexOf(active.item);
        let destination = list.indexOf(item) + (this.position(event, row) === 'after' ? 1 : 0);
        if (from < destination) destination--;
        this.cancel(); this.move(list, active.item, destination, active.label, active.handle.id);
    }
    move(list, item, destination, label, focusId) {
        const from = list.indexOf(item);
        if (!this.allowed() || from < 0 || destination < 0 || destination >= list.length || from === destination) return;
        list.splice(from, 1); list.splice(destination, 0, item);
        if (focusId.endsWith('-up') && destination === 0) focusId = `element-${item.id}-down`;
        if (focusId.endsWith('-down') && destination === list.length - 1) focusId = `element-${item.id}-up`;
        this.editor.changed(); this.editor.redraw(focusId);
        const status = this.editor.get('status'); status.setAttribute('role', 'status');
        status.textContent = `${label}: Position ${destination + 1} von ${list.length}. Übernahme erst beim Speichern.`;
    }
    unmark(row) { delete row.dataset.dropPosition; if (this.target === row) this.target = null; }
    cancel() {
        if (this.active) delete this.active.row.dataset.dragging;
        if (this.target) this.unmark(this.target);
        this.active = null;
    }
}

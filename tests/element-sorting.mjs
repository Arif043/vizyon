import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, ElementForm } from './Feature/Content/ui-fixture.mjs';

const descendants = node => [node, ...node.children.flatMap(descendants)];
function setup(canEdit = true, sortable = true) {
    const { root, nodes } = fixture(async () => {}); let changes = 0;
    window.matchMedia = () => ({ matches: true });
    const definition = { type: 'container', label: 'Einträge', instanceLabel: 'Eintrag', repeatable: true,
        sortable, initialInstances: ['a', 'b', 'c'], elements: { title: { type: 'text', label: 'Titel' },
            nested: { type: 'container', label: 'Unterliste', repeatable: true, sortable: true, initialInstances: ['a', 'b'], elements: {} } } };
    const editor = new ElementForm(root, () => changes++);
    editor.render({ cards: definition, gallery: { type: 'image_series', label: 'Galerie' } }, canEdit);
    const rows = () => descendants(nodes['content-element-fields']).filter(node => node.className === 'element-instance');
    return { editor, nodes, rows, changes: () => changes };
}
function event(clientY = 25) {
    return { clientY, prevented: false, stopped: false,
        preventDefault() { this.prevented = true; }, stopPropagation() { this.stopped = true; },
        dataTransfer: { setData(type, value) { this.type = type; this.value = value; }, setDragImage() {} } };
}
function start(editor, nodes, item) {
    const handle = nodes[`element-${item.id}-drag`]; const drag = event(); handle.events.dragstart(drag);
    return { drag, handle, row: editor.sorting.active?.row };
}

test('order buttons show SVG arrows with contextual accessible names and stable boundary focus', () => {
    const { editor, nodes, changes } = setup(); const list = editor.state.cards.instances; const item = list[0];
    const up = nodes[`element-${item.id}-up`]; const down = nodes[`element-${item.id}-down`];
    assert.equal(up.textContent, ''); assert.equal(up.disabled, true);
    assert.match(down.attributes['aria-label'], /Eintrag 1 nach unten/);
    assert.equal(down.children[0].tagName, 'SVG'); assert.equal(down.children[0].attributes['aria-hidden'], 'true');
    list[0].fields.title.value = 'Bleibt erhalten'; down.events.click();
    nodes[`element-${item.id}-down`].events.click();
    assert.equal(list[2], item); assert.equal(item.fields.title.value, 'Bleibt erhalten'); assert.equal(changes(), 2);
    assert.equal(nodes[`element-${item.id}-up`].focused, true);
    assert.match(nodes['content-element-status'].textContent, /Position 3 von 3/);
});

test('desktop dragging inserts before/after siblings without losing IDs, inputs or staged media', () => {
    const { editor, nodes, changes } = setup(); const list = editor.state.cards.instances;
    const original = [...list]; const file = { name: 'lokal.png' }; original[0].fields.title.file = file;
    start(editor, nodes, original[0]); const targetHandle = nodes[`element-${original[2].id}-drag`];
    const rows = descendants(nodes['content-element-fields']).filter(row => row.events.drop);
    const row = rows.find(row => row.children.some(child => child.children?.includes(targetHandle)));
    assert.ok(row); row.getBoundingClientRect = () => ({ top: 0, height: 100 });
    const over = event(80); row.events.dragover(over);
    assert.equal(over.prevented, true); assert.equal(row.dataset.dropPosition, 'after');
    row.events.drop(event(80));
    assert.deepEqual(list.map(item => item.id), [original[1].id, original[2].id, original[0].id]);
    assert.equal(list[2].fields.title.file, file); assert.equal(changes(), 1);
    assert.equal(editor.sorting.active, null); assert.equal(row.dataset.dropPosition, undefined);
    assert.equal(nodes[`element-${original[0].id}-drag`].focused, true);
    start(editor, nodes, original[0]);
    const firstHandle = nodes[`element-${original[1].id}-drag`];
    const firstRow = descendants(nodes['content-element-fields']).find(row => row.events.drop && row.children.some(child => child.children?.includes(firstHandle)));
    firstRow.getBoundingClientRect = () => ({ top: 0, height: 100 }); firstRow.events.drop(event(10));
    assert.deepEqual(list, original);
});

test('nested and unrelated lists reject cross-list drops and external data', () => {
    const { editor, nodes, changes } = setup(); const list = editor.state.cards.instances; const nested = list[1].fields.nested.instances;
    start(editor, nodes, list[0]);
    const nestedHandle = nodes[`element-${nested[0].id}-drag`];
    const row = descendants(nodes['content-element-fields']).find(row => row.events.drop && row.children.some(child => child.children?.includes(nestedHandle)));
    const drop = event(); row.events.dragover(drop); row.events.drop(drop);
    assert.equal(drop.prevented, false); assert.equal(changes(), 0); assert.equal(list.length, 3); assert.equal(nested.length, 2);
    editor.sorting.cancel(); row.events.drop(event()); assert.equal(changes(), 0);
});

test('readonly, saving and touch-only modes reject dragging; cancelling never changes order', () => {
    const { editor, nodes, changes } = setup(); const list = editor.state.cards.instances;
    const original = [...list]; const { handle } = start(editor, nodes, list[0]);
    handle.events.dragend(event()); assert.equal(editor.sorting.active, null); assert.deepEqual(list, original);
    window.matchMedia = () => ({ matches: false }); assert.equal(start(editor, nodes, list[0]).drag.prevented, true);
    window.matchMedia = () => ({ matches: true }); start(editor, nodes, list[0]);
    editor.access(true); assert.equal(editor.sorting.active, null);
    assert.equal(start(editor, nodes, list[0]).drag.prevented, true);
    editor.sorting.move(list, list[0], 1, 'Eintrag', handle.id); assert.equal(changes(), 0);
    editor.access(false); assert.equal(start(editor, nodes, list[0]).drag.prevented, false);
    editor.clear(); assert.equal(editor.sorting.active, null);
    const readonly = setup(false); assert.equal(start(readonly.editor, readonly.nodes, readonly.editor.state.cards.instances[0]).drag.prevented, true);
});

test('grip arrow keys reorder, non-sortable containers have no grip and galleries share ordering', () => {
    const { editor, nodes } = setup(); const list = editor.state.cards.instances; const item = list[0];
    const key = { ...event(), key: 'ArrowDown' }; nodes[`element-${item.id}-drag`].events.keydown(key);
    assert.equal(list[1], item); assert.equal(key.prevented, true);
    const gallery = editor.state.gallery; gallery.items.push({ id: 'g1', alt: 'A' }, { id: 'g2', alt: 'B' }); editor.redraw();
    assert.ok(nodes['element-g1-drag']); nodes['element-g1-down'].events.click();
    assert.deepEqual(gallery.items.map(item => item.id), ['g2', 'g1']);
    const fixed = setup(true, false);
    assert.equal(fixed.nodes[`element-${fixed.editor.state.cards.instances[0].id}-drag`], undefined);
});

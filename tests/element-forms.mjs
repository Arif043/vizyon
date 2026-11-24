import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, ElementForm, elementError, linkError, elementState } from './Feature/Content/ui-fixture.mjs';
import { dialogs } from '../public/assets/js/dashboard/action-dialog.js';

const definitions = () => ({
    title: { type: 'text', label: 'Überschrift', order: 0, required: true, validation: { maxLength: 10 } },
    intro: { type: 'text', label: 'Einleitung', order: 1, multiline: true },
    choice: { type: 'text', label: 'Auswahl', order: 2, validation: { allowedValues: ['A', 'B'] } },
    number: { type: 'number', label: 'Anzahl', order: 3, validation: { integer: true, minimum: 0, maximum: 5 } },
    date: { type: 'date', label: 'Datum', order: 4 },
    image: { type: 'image', label: 'Bild', order: 5 },
    video: { type: 'video', label: 'Film', order: 6 },
    gallery: { type: 'image_series', label: 'Galerie', order: 7, validation: { maxItems: 2 } },
    link: { type: 'link', label: 'Kontakt', order: 8 },
    cards: { type: 'container', label: 'Leistungen', instanceLabel: 'Leistung', order: 9,
        repeatable: true, allowAdd: true, allowDelete: true, sortable: true, maxInstances: 2, initialInstances: ['first'],
        elements: { text: { type: 'text', label: 'Leistungsname', order: 0 },
            details: { type: 'container', label: 'Details', order: 1, elements: { text: { type: 'text', label: 'Hinweis', order: 0 } } } } },
});

function setup(canEdit = true) {
    const { root, nodes } = fixture(async () => {}); let changes = 0;
    const editor = new ElementForm(root, () => { changes++; }); editor.render(definitions(), canEdit);
    return { root, nodes, editor, changes: () => changes };
}
const descendants = node => [node, ...node.children.flatMap(descendants)];
const control = (nodes, entry, key = 'value') => nodes[`element-${entry.id}-${key}`];

test('media picker has an explicit add action instead of an empty native filename status', () => {
    const { editor, nodes } = setup();
    const picker = descendants(nodes['content-element-fields']).find(node => node.className === 'media-file-picker' && node.children.includes(control(nodes, editor.state.gallery, 'file')));
    assert.equal(picker.children[1].textContent, 'Bilder hinzufügen');
    assert.equal(picker.children[0].className, 'media-file-input');
    assert.equal(picker.children[0].multiple, true);
});

test('saved and staged gallery images have previews, retry feedback and bounded object URL lifetimes', () => {
    const { editor, nodes } = setup();
    editor.state.gallery.items = [{ id: 'photo', mediaId: 'saved', media: { url: '/media/saved/file' }, alt: 'Garten' }];
    editor.basePath = '/cms'; editor.redraw();
    let preview = descendants(nodes['content-element-fields']).find(node => node.className === 'element-media-preview');
    const [image, status, retry] = preview.children;
    assert.equal(image.src, '/cms/media/saved/file'); assert.equal(image.alt, 'Garten'); assert.equal(image.loading, 'lazy');
    image.events.error(); assert.equal(retry.hidden, false); assert.match(status.textContent, /nicht geladen/);
    retry.events.click(); image.events.load(); assert.equal(image.hidden, false); assert.equal(status.hidden, true);
    const originalCreate = URL.createObjectURL, originalRevoke = URL.revokeObjectURL; const revoked = [];
    URL.createObjectURL = () => 'blob:local-preview'; URL.revokeObjectURL = url => revoked.push(url);
    try {
        editor.state.gallery.items[0].file = new Blob(['new'], { type: 'image/png' }); editor.redraw();
        preview = descendants(nodes['content-element-fields']).find(node => node.className === 'element-media-preview');
        assert.equal(preview.children[0].src, 'blob:local-preview');
        editor.redraw(); assert.deepEqual(revoked, ['blob:local-preview']);
        editor.clear(); assert.equal(revoked.length, 2);
    } finally { URL.createObjectURL = originalCreate; URL.revokeObjectURL = originalRevoke; }
});

test('all element types generate native labeled controls and nested containers', () => {
    const { editor, nodes } = setup(); const state = editor.state;
    assert.equal(control(nodes, state.title).tagName, 'INPUT');
    assert.equal(control(nodes, state.intro).tagName, 'TEXTAREA');
    assert.equal(control(nodes, state.choice).tagName, 'SELECT');
    assert.equal(control(nodes, state.choice).children[1].value, 'A');
    assert.equal(control(nodes, state.number).type, 'number'); assert.equal(control(nodes, state.number).step, '1');
    assert.equal(control(nodes, state.date).type, 'date');
    assert.equal(control(nodes, state.image, 'file').type, 'file');
    assert.match(control(nodes, state.video, 'file').accept, /video\/mp4/);
    assert.equal(control(nodes, state.gallery, 'file').multiple, true);
    assert.ok(control(nodes, state.link, 'label'));
    const nested = state.cards.instances[0].fields.details.instances[0].fields.text;
    assert.ok(control(nodes, nested));
    assert.match(control(nodes, state.title).attributes['aria-describedby'], /hint.*error/);
    assert.ok(descendants(nodes['content-element-fields']).some(node => node.tagName === 'LABEL' && node.htmlFor === control(nodes, state.title).id));
});

test('single containers render one labeled group while preserving nested values and field paths', () => {
    const { editor, nodes } = setup();
    const details = editor.state.cards.instances[0].fields.details;
    const instance = details.instances[0]; const input = control(nodes, instance.fields.text);
    input.value = 'Hinweis bleibt erhalten'; input.events.input();
    editor.redraw();
    const groups = descendants(nodes['content-element-fields']).filter(node => node.tagName === 'LEGEND' && node.textContent === 'Details');
    assert.equal(groups.length, 1, 'A non-repeatable container must have only one heading.');
    const group = descendants(nodes['content-element-fields']).find(node => node.children.includes(groups[0]));
    assert.equal(group.children.some(node => node.className === 'element-instance'), false);
    assert.equal(control(nodes, instance.fields.text).value, 'Hinweis bleibt erhalten');
    assert.equal(instance.fields.text.path, `${details.path}.${instance.id}.elements.text`);
    assert.ok(descendants(nodes['content-element-fields']).some(node => node.tagName === 'LEGEND' && node.textContent === 'Leistung 1'),
        'Repeatable containers must retain their named instance groups.');
});

test('blur validation retains local drafts, reports exact errors and clears after correction', () => {
    const { editor, nodes, changes } = setup(); const input = control(nodes, editor.state.title);
    input.value = 'Viel zu langer Text'; input.events.input(); input.events.blur();
    assert.equal(input.attributes['aria-invalid'], 'true');
    assert.match(nodes[`${input.id}-error`].textContent, /Maximal 10/);
    input.value = 'Kurz'; input.events.input(); assert.equal(input.attributes['aria-invalid'], undefined);
    assert.equal(editor.state.title.value, 'Kurz'); assert.equal(changes(), 2);
    assert.equal(elementError(definitions().number, '0'), '');
    assert.match(elementError(definitions().number, '1.2'), /ganze/);
    assert.match(elementError({ type: 'date' }, '2026-02-30'), /gültiges Datum/);
    assert.equal(elementError({ type: 'date' }, '2028-02-29'), '');
    for (const url of ['javascript:alert(1)', '//evil.test', '/a/../b', '/%2e%2e/private']) assert.notEqual(linkError({ type: 'link' }, url), '');
    assert.equal(linkError({ type: 'link' }, '/kontakt'), '');
});

test('container actions preserve stable IDs and values and obey configured permissions', () => {
    const { editor, nodes } = setup(); const cards = editor.state.cards;
    const firstId = cards.instances[0].id; cards.instances[0].fields.text.value = 'Baumpflege';
    nodes[`element-${cards.id}-add`].events.click();
    assert.equal(cards.instances.length, 2); assert.equal(nodes[`element-${cards.id}-add`].disabled, true);
    nodes[`element-${firstId}-down`].events.click();
    assert.equal(cards.instances[1].id, firstId); assert.equal(cards.instances[1].fields.text.value, 'Baumpflege');
    editor.definitions.cards.allowDelete = false; editor.definitions.cards.sortable = false; editor.redraw();
    const buttons = descendants(nodes['content-element-fields']).filter(node => node.tagName === 'BUTTON');
    assert.equal(buttons.some(button => button.textContent === 'Entfernen' || button.textContent === 'Nach oben'), false);
});

test('removing an instance waits for the custom dialog and cancellation preserves its inputs', async () => {
    const { editor, nodes, changes } = setup(); const cards = editor.state.cards;
    const item = cards.instances[0]; item.fields.text.value = 'Nicht verlieren';
    const remove = descendants(nodes['content-element-fields']).find(node => node.tagName === 'BUTTON' && node.textContent === 'Entfernen');
    let answer; dialogs.confirm = () => new Promise(resolve => { answer = resolve; });
    remove.events.click(); assert.equal(cards.instances.length, 1);
    answer(false); await Promise.resolve(); assert.equal(cards.instances[0], item); assert.equal(changes(), 0);
    remove.events.click(); answer(true); await Promise.resolve();
    assert.equal(cards.instances.length, 0); assert.equal(changes(), 1);
});

test('media selection stays local, retains files through redraw and enforces limits', () => {
    const { editor, nodes } = setup(); const image = editor.state.image;
    let input = control(nodes, image, 'file');
    const file = { name: 'bild.png', type: 'image/png', size: 123 };
    input.files = [file]; input.events.change(); assert.equal(image.file, file);
    editor.redraw(); assert.equal(image.file, file);
    input = control(nodes, image, 'file'); input.files = [{ ...file, type: 'image/svg+xml' }]; input.events.change();
    assert.equal(image.file, file); assert.equal(input.attributes['aria-invalid'], 'true');
    const gallery = control(nodes, editor.state.gallery, 'file'); gallery.files = [file, file, file]; gallery.events.change();
    assert.equal(editor.state.gallery.items.length, 0); assert.match(nodes[`${gallery.id}-error`].textContent, /Maximal 2/);
});

test('readonly masks cannot change state and excessive recursive defaults are bounded', () => {
    const { editor, nodes, changes } = setup(false);
    const input = control(nodes, editor.state.title); input.value = 'Verboten'; input.events.input();
    assert.equal(editor.state.title.value, ''); assert.equal(changes(), 0);
    assert.equal(nodes['content-element-fields'].disabled, true);
    assert.equal(nodes['content-element-readonly'].hidden, false);
    const many = Object.fromEntries(Array.from({ length: 501 }, (_, i) => ['x' + i, { type: 'text' }]));
    assert.throws(() => elementState(many), /500/);
    editor.clear(); assert.equal(editor.state, null); assert.equal(nodes['content-element-fields'].children.length, 0);
});

test('single media pickers name what they hold: Bild or Video, never a generic Datei', () => {
    const { editor, nodes } = setup();
    const label = entry => descendants(nodes['content-element-fields']).find(node => node.className === 'media-file-picker'
        && node.children.includes(control(nodes, entry, 'file'))).children[1].textContent;
    assert.equal(label(editor.state.image), 'Bild auswählen');
    assert.equal(label(editor.state.video), 'Video auswählen');
    const texts = descendants(nodes['content-element-fields']).map(node => node.textContent).filter(Boolean);
    assert.ok(texts.includes('Noch kein Bild ausgewählt.'));
    assert.ok(texts.includes('Noch kein Video ausgewählt.'));
    assert.equal(texts.some(text => /Datei (auswählen|ersetzen|entfernen)|keine Datei/.test(text)), false);
});

test('repeatable entries collapse to a named summary and open when single or added', () => {
    const { editor, nodes } = setup();
    const rows = () => descendants(nodes['content-element-fields']).filter(node => node.className === 'element-instance-details');
    assert.equal(rows().length, 1); assert.equal(rows()[0].open, true, 'a single entry starts open');
    const entry = editor.state.cards.instances[0]; const input = control(nodes, entry.fields.text);
    input.value = 'Baumpflege'; input.events.input();
    editor.redraw();
    nodes[`element-${editor.state.cards.id}-add`].events.click();
    const [first, added] = rows();
    assert.equal(first.open, false, 'with two entries the untouched one collapses');
    assert.equal(added.open, true, 'a new entry opens for input');
    const summary = first.children.find(node => node.className === 'element-instance-summary');
    assert.deepEqual(summary.children.map(node => node.textContent), ['Leistung 1', 'Baumpflege']);
    const row = descendants(nodes['content-element-fields']).find(node => node.className === 'element-instance' && node.children[0] === first);
    assert.ok(row.children[1].children.includes(nodes[`element-${entry.id}-drag`]), 'sort actions sit beside the disclosure, reachable while collapsed');
});

test('required fields are marked at the label instead of a repeated hint', () => {
    const { editor, nodes } = setup();
    const input = control(nodes, editor.state.title);
    const label = descendants(nodes['content-element-fields']).find(node => node.tagName === 'LABEL' && node.htmlFor === input.id);
    assert.equal(label.textContent + label.children.map(node => node.textContent).join(''), 'Überschrift · Pflichtfeld');
    assert.equal(input.attributes['aria-required'], 'true');
    assert.equal(descendants(nodes['content-element-fields']).some(node => /Pflichtfeld beim Speichern/.test(node.textContent ?? '')), false);
});

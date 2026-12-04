import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { parseField, fieldsOf, fieldLabels, findControl } from '../public/assets/js/dashboard/visual-fields.js';
import { fieldOwner } from '../public/assets/js/dashboard/visual-frame.js';

const definitions = { headline: { type: 'text', label: 'Überschrift' }, cta: { type: 'link', label: 'Button' },
    items: { type: 'container', label: 'Leistungen', elements: { name: { type: 'text', label: 'Name' } } } };

test('field names split into section and editor path; anything else is ignored', () => {
    assert.deepEqual(parseField('hero:elements.items.a1.elements.name'), { section: 'hero', path: 'elements.items.a1.elements.name' });
    for (const bad of ['', 'hero', 'Hero:elements.x', 'hero:items.x', 'hero:elements.<x>']) assert.equal(parseField(bad), null);
    const element = { getAttribute: () => 'hero:elements.cta  bad hero:elements.headline' };
    assert.deepEqual(fieldsOf(element).map(field => field.path), ['elements.cta', 'elements.headline']);
    assert.deepEqual(fieldsOf(null), []);
});

test('labels follow containers across instance IDs', () => {
    assert.deepEqual(fieldLabels(definitions, 'elements.headline'), ['Überschrift']);
    assert.deepEqual(fieldLabels(definitions, 'elements.items.a1.elements.name'), ['Leistungen', 'Name']);
    assert.deepEqual(fieldLabels(definitions, 'elements.unknown'), []);
});

test('a picked field finds its control: exact, link URL, or the first one inside', () => {
    const controls = new Map([['elements.headline', 'h'], ['elements.cta.url', 'c'], ['elements.gallery.0.alt', 'g']]);
    assert.equal(findControl(controls, 'elements.headline'), 'h');
    assert.equal(findControl(controls, 'elements.cta'), 'c');
    assert.equal(findControl(controls, 'elements.gallery'), 'g');
    assert.equal(findControl(controls, 'elements.none'), null);
});

test('pictures and videos may name their field on a source element', () => {
    const source = { tag: 'source' };
    const image = { closest: selector => selector === 'picture, video' ? { querySelector: () => source } : null };
    assert.equal(fieldOwner(image), source);
    const marked = { closest: selector => selector === '[data-vizyon-fields]' ? 'owner' : null };
    assert.equal(fieldOwner(marked), 'owner');
    assert.equal(fieldOwner({ closest: () => null }), null);
});

test('the editor is desktop-only and its dialog exposes every state', async () => {
    const css = await readFile(new URL('../resources/css/visual-editor.css', import.meta.url), 'utf8');
    assert.match(css, /\.content-visual-open \{ display: none; \}/);
    assert.match(css, /@media \(min-width: 64rem\) \{[^}]*\.content-visual-open:not\(\[hidden\]\)/);
    const html = await readFile(new URL('../templates/dashboard/visual-editor.php', import.meta.url), 'utf8');
    for (const id of ['visual-loading', 'visual-error', 'visual-retry', 'visual-unmarked', 'visual-sections-empty', 'visual-element-save', 'visual-element-fields'])
        assert.match(html, new RegExp(`id="${id}"`));
});

test('a picked field hides every other block but keeps its containers', async () => {
    const { isolateField, showAllFields, fieldBlock, fieldDefinitions } = await import('../public/assets/js/dashboard/visual-fields.js');
    const element = (tagName, children = []) => {
        const node = { tagName, children, parentElement: null, attributes: {}, open: false,
            setAttribute(name) { this.attributes[name] = ''; }, removeAttribute(name) { delete this.attributes[name]; } };
        for (const child of children) child.parentElement = node;
        return node;
    };
    const target = element('DIV'); const sibling = element('DIV'); const legend = element('LEGEND');
    const details = element('DETAILS', [element('SUMMARY'), target, sibling]);
    const other = element('FIELDSET'); const group = element('FIELDSET', [legend, details]);
    const host = element('FIELDSET', [group, other]);
    host.querySelectorAll = () => [sibling, other, details.children[0]].filter(node => 'data-visual-hidden' in node.attributes);
    isolateField(host, target);
    assert.ok('data-visual-hidden' in sibling.attributes && 'data-visual-hidden' in other.attributes && 'data-visual-hidden' in details.children[0].attributes);
    assert.ok(!('data-visual-hidden' in legend.attributes) && !('data-visual-hidden' in target.attributes) && details.open);
    showAllFields(host);
    assert.ok(!('data-visual-hidden' in other.attributes));
    assert.equal(fieldBlock({ input: { closest: selector => selector } }, { type: 'link' }), '.element-group');
    assert.equal(fieldBlock({ input: { closest: selector => selector } }, { type: 'number' }), '.general-field');
    assert.deepEqual(fieldDefinitions(definitions, 'elements.items.a1.elements.name').map(item => item.type), ['container', 'text']);
});

test('the mobile frame width stays between 320 px and the stage width', async () => {
    const { clampWidth } = await import('../public/assets/js/dashboard/visual-viewport.js');
    assert.equal(clampWidth(100, 1000), 320);
    assert.equal(clampWidth(768, 1000), 768);
    assert.equal(clampWidth(Infinity, 1000), 1000);
    assert.equal(clampWidth('abc', 1000), 390);
    assert.equal(clampWidth(500, 200), 320);
});

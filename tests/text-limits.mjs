import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fixture, detail, definition, ElementForm, elementError } from './Feature/Content/ui-fixture.mjs';

test('configured long text works in element forms and page metadata without relaxing smaller defaults', async () => {
    const long = { ...definition, multiline: true, validation: { maxLength: 500000 } };
    const text = 'a'.repeat(500000);
    assert.equal(elementError(long, text), '');
    assert.match(elementError(long, text + 'a'), /500000/);
    assert.equal(elementError(long, '😀'.repeat(500000)), '');
    assert.match(elementError(definition, 'a'.repeat(10001)), /10000/);
    assert.match(elementError({ ...long, validation: { maxLength: 20 } }, 'a'.repeat(21)), /20/);
    const { root, nodes, browser } = fixture(async () => ({ ...detail(), titleDefinition: long, seoFields: { description: long } }));
    const editor = new ElementForm(root, () => {}); editor.render({ long }, true);
    assert.equal(nodes[`element-${editor.state.long.id}-value`].maxLength, 500000);
    await browser.load('#content/home');
    assert.equal(nodes['content-field-title'].maxLength, 500000);
    assert.equal(nodes['content-field-seo-description'].maxLength, 500000);
});

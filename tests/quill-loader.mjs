import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../public/assets/js/dashboard/quill-loader.js', import.meta.url), 'utf8');
const { loadQuill } = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

test('local Quill loading shares pending work, reports failures and supports an explicit retry', async () => {
    delete globalThis.Quill;
    const scripts = [];
    globalThis.document = { createElement: () => ({ remove() { this.removed = true; } }), head: { append(script) { scripts.push(script); } } };
    const first = loadQuill('/site/assets/vizyon');
    assert.equal(loadQuill('/site/assets/vizyon'), first);
    assert.equal(scripts[0].src, '/site/assets/vizyon/vendor/quill/quill.js');
    scripts[0].onerror();
    await assert.rejects(first, /Texteditor.*erneut versuchen/);
    assert.equal(scripts[0].removed, true);
    const retry = loadQuill('/site/assets/vizyon');
    assert.equal(scripts.length, 2);
    globalThis.Quill = class {};
    scripts[1].onload();
    assert.equal(await retry, globalThis.Quill);
    assert.equal(await loadQuill('/site/assets/vizyon'), globalThis.Quill);
    assert.equal(scripts.length, 2);
});

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ImageEditor } from '../public/assets/js/images/editor.js';
import { readFile } from 'node:fs/promises';

test('preview loading announcement is screen-reader-only and never adds a visible label', async () => {
    const template = await readFile(new URL('../templates/dashboard/image-editor.php', import.meta.url), 'utf8');
    assert.match(template, /<p id="image-editor-loading" class="sr-only" role="status" hidden>/);
});

function fixture() {
    const events = {}; const nodes = {};
    const node = () => ({ hidden: true, checked: true, value: '', events: {}, setAttribute() {}, removeAttribute() {}, addEventListener(name, action) { this.events[name] = action; }, focus() { this.focused = true; }, getContext() { return { drawImage() {}, clearRect() {} }; } });
    const root = { open: false, addEventListener(name, action) { events[name] = action; }, closest() {}, querySelectorAll() { return []; }, querySelector(selector) { return nodes[selector.slice(14)] ??= node(); },
        setAttribute() {}, showModal() { this.open = true; }, close() { this.open = false; } };
    const worker = { worker: {}, stop() { this.stopped = true; }, async request(type) { return type === 'export' ? { blob: new Blob(['PNG']) } : { width: 8, height: 4, preview: { width: 8, height: 4, close() {} } }; } };
    globalThis.document = { activeElement: { isConnected: true, focus() {} }, createElement: node };
    globalThis.window = { addEventListener() {}, removeEventListener() {} };
    return { editor: new ImageEditor(root, worker), nodes, events, root, worker };
}
async function settle(editor) { while (editor.busy) await new Promise(resolve => setImmediate(resolve)); }

test('image dialog exposes loading, success, recoverable error and empty states', async () => {
    const { editor, nodes, worker } = fixture(); const result = editor.open(new File(['PNG'], 'test.png')); assert.equal(nodes.loading.hidden, false);
    await settle(editor); assert.equal(nodes.preview.hidden, false); assert.equal(nodes.controls.disabled, false);
    worker.request = async () => { throw new Error('Ungültige Größe'); };
    await editor.action({ type: 'resize' }); assert.equal(nodes.error.hidden, false); assert.equal(nodes.error.focused, true); assert.equal(editor.ready, true);
    editor.cancel(); assert.equal(await result, null); assert.ok(worker.stopped);
    worker.request = async () => { throw new Error('Ungültiges Bild'); }; const invalid = editor.open(new Blob(['invalid'])); await settle(editor);
    assert.equal(nodes.empty.hidden, false); assert.equal(nodes.apply.disabled, true); editor.cancel(); await invalid;
});
test('a queued native close event cannot cancel a newly reopened dialog', async () => {
    const { editor, events, root } = fixture(); const first = editor.open(new Blob(['first'])); editor.cancel(); await first;
    const second = editor.open(new Blob(['second'])); events.close(); assert.equal(root.open, true); assert.ok(editor.resolve);
    await settle(editor); editor.cancel(); assert.equal(await second, null);
});
test('export failures retry the entire export and return a staged PNG File', async () => {
    const { editor, worker } = fixture(); const result = editor.open(new File(['PNG'], 'original.jpg')); await settle(editor);
    let attempts = 0; worker.request = async () => { if (!attempts++) throw new Error('Export fehlgeschlagen'); return { blob: new Blob(['PNG']) }; };
    await editor.export(); assert.ok(editor.resolve); await editor.retry(); const file = await result;
    assert.equal(file.name, 'original-bearbeitet.png'); assert.equal(file.type, 'image/png'); assert.equal(attempts, 2);
});
test('late fetch results cannot start workers after cancellation or overwrite a new source', async () => {
    const { editor, worker } = fixture(); let complete; let calls = 0;
    const request = worker.request; worker.request = async (...args) => { calls++; return request(...args); };
    editor.sourceFile = () => new Promise(resolve => { complete = resolve; }); const result = editor.open('saved-image'); editor.cancel(); await result;
    complete(new Blob(['old'])); await new Promise(resolve => setImmediate(resolve)); assert.equal(calls, 0); assert.equal(editor.file, null);
});
test('slider updates coalesce during processing and cannot export an older setting', async () => {
    const { editor, worker, nodes } = fixture(); const result = editor.open(new Blob(['PNG'])); await settle(editor);
    let complete; const received = []; const preview = { width: 8, height: 4, close() {} };
    worker.request = async (type, values) => {
        received.push(values.look.brightness);
        if (received.length === 1) await new Promise(resolve => { complete = resolve; });
        return { width: 8, height: 4, preview, look: values.look, compare: false };
    };
    editor.tools.pending = { ...editor.tools.look, brightness: 10 }; const first = editor.tools.flush();
    assert.equal(nodes.controls.disabled, false); assert.equal(nodes.apply.disabled, true);
    editor.tools.look.brightness = 30; editor.tools.pending = { ...editor.tools.look }; await editor.tools.flush();
    complete(); await first; await settle(editor);
    assert.deepEqual(received, [10, 30]); assert.equal(editor.tools.look.brightness, 30); assert.equal(nodes.apply.disabled, false);
    editor.cancel(); await result;
});

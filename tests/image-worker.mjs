import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ImageWorker } from '../public/assets/js/images/worker-client.js';

function fixture() {
    const events = {}; const worker = { addEventListener(name, callback) { events[name] = callback; }, postMessage(data) { this.message = data; }, terminate() { this.stopped = true; } };
    return { client: new ImageWorker(() => worker), worker, events };
}
test('worker client lazily loads, correlates requests and rejects duplicate edits', async () => {
    const { client, worker, events } = fixture(); assert.equal(client.worker, undefined);
    const request = client.request('load', { file: 'test' }); assert.equal(worker.message.type, 'load');
    await assert.rejects(client.request('edit'), /abwarten/);
    let closed = false; events.message({ data: { id: 0, preview: { close() { closed = true; } } } }); assert.ok(closed);
    let presetClosed = false; events.message({ data: { id: 0, presets: [{ preview: { close() { presetClosed = true; } } }] } }); assert.ok(presetClosed);
    events.message({ data: { id: worker.message.id, width: 4 } }); assert.equal((await request).width, 4); client.stop();
});
test('worker validation errors allow retry and cancellation immediately rejects pending work', async () => {
    const { client, worker, events } = fixture(); const request = client.request('load');
    events.message({ data: { id: worker.message.id, error: 'Ungültiges Bild' } }); await assert.rejects(request, /Ungültiges/);
    const retry = client.request('load'); client.stop(); await assert.rejects(retry, /abgebrochen/); assert.ok(worker.stopped);
});
test('worker crashes and synchronous clone errors terminate resources and provide recoverable failures', async () => {
    const { client, worker, events } = fixture(); const request = client.request('load');
    events.error({ preventDefault() {} }); await assert.rejects(request, /erneut laden/); assert.equal(client.worker, null);
    worker.postMessage = () => { throw new Error('DataCloneError'); };
    await assert.rejects(client.request('load'), /übergeben/); assert.equal(client.pending, null);
});
test('unsupported browsers receive an actionable fallback without affecting normal uploads', async () => {
    const client = new ImageWorker(() => { throw new Error('Worker unavailable'); });
    await assert.rejects(client.request('load'), /unverändert hochgeladen/); assert.equal(client.pending, undefined);
});

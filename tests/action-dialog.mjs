import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import { ActionDialog } from '../public/assets/js/dashboard/action-dialog.js';

function fixture() {
    const nodes = {}; const scope = { addEventListener(name, handler) { this[name] = handler; } };
    const root = { open: false, events: {},
        querySelector(selector) { return nodes[selector] ??= { value: '', focus() { this.focused = true; }, addEventListener(name, handler) { this[name] = handler; } }; },
        closest() { return scope; }, addEventListener(name, handler) { this.events[name] = handler; },
        showModal() { this.open = true; }, close() { this.open = false; },
    };
    const trigger = { isConnected: true, focus() { this.focused = true; } };
    globalThis.document = { activeElement: trigger };
    return { dialog: new ActionDialog(root), root, scope, trigger };
}
test('confirmation waits for explicit acceptance and returns focus without rendering HTML', async () => {
    const { dialog, root, trigger } = fixture(); const pending = dialog.request('<b>Wirklich löschen?</b>');
    assert.equal(root.open, true); assert.equal(dialog.get('message').textContent, '<b>Wirklich löschen?</b>');
    assert.equal(dialog.get('cancel').focused, true); assert.equal(dialog.get('input').disabled, true);
    let resolved = false; pending.then(() => { resolved = true; }); await Promise.resolve(); assert.equal(resolved, false);
    dialog.get('form').submit({ preventDefault() {} });
    assert.equal(await pending, true); assert.equal(root.open, false); assert.equal(trigger.focused, true);
});
test('cancel, Escape, page leave and duplicate requests fail closed', async () => {
    const { dialog, root, scope } = fixture(); let pending = dialog.request('Löschen?');
    assert.equal(await dialog.request('Doppelter Klick?'), false);
    dialog.get('cancel').click(); assert.equal(await pending, false);
    pending = dialog.request('Verwerfen?'); root.events.cancel({ preventDefault() {} }); assert.equal(await pending, false);
    pending = dialog.request('Beenden?'); scope.pageleave(); assert.equal(await pending, false);
});
test('link input is cleared after submission and an old close event cannot cancel the next dialog', async () => {
    const { dialog, root } = fixture(); let pending = dialog.request('Link', true, 'https://');
    assert.equal(dialog.get('input').focused, true); dialog.get('input').value = '/kontakt'; dialog.finish('/kontakt');
    assert.equal(await pending, '/kontakt'); assert.equal(dialog.get('input').value, '');
    pending = dialog.request('Nächste Entscheidung'); root.events.close(); assert.equal(root.open, true);
    dialog.finish(true); assert.equal(await pending, true);
    pending = dialog.request('Link', true); dialog.finish(null); assert.equal(await pending, null);
});
test('dashboard code has no native browser alert, confirm or prompt calls', async () => {
    const folder = new URL('../public/assets/js/dashboard/', import.meta.url);
    for (const file of await readdir(folder)) if (file.endsWith('.js')) {
        const source = await readFile(new URL(file, folder), 'utf8');
        assert.doesNotMatch(source, /(?:window\.(?:alert|confirm|prompt)|(?<![\w.])(?:alert|confirm|prompt))\s*\(/, file);
    }
    const styles = await readFile(new URL('../public/assets/css/dashboard.css', import.meta.url), 'utf8');
    assert.match(styles, /data-area="content"/); assert.match(styles, /--cms-gutter/);
});

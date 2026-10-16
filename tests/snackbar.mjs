import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { Snackbars, snackbar } from '../public/assets/js/dashboard/snackbar.js';
import { fixture as contentFixture, detail } from './Feature/Content/ui-fixture.mjs';

function fixture() {
    const node = () => ({ events: {}, isConnected: true, addEventListener(name, callback) { this.events[name] = callback; },
        append(child) { child.parentElement = this; }, focus() { document.activeElement = this; this.focused = true; } });
    const home = node(); const root = node(); const button = node(); const message = node(); const trigger = node();
    const document = node(); document.activeElement = trigger; document.hidden = false; document.dialogs = [];
    document.defaultView = { MutationObserver: class {
        constructor(callback) { document.dialogChanges = callback; }
        observe() {} disconnect() { document.observerDisconnected = true; }
    } };
    document.querySelectorAll = () => document.dialogs; document.querySelector = () => trigger;
    root.parentElement = home; root.ownerDocument = document; root.hidden = true;
    root.querySelector = selector => selector === 'button' ? button : message;
    root.contains = item => item === root || item === button;
    root.showPopover = () => { root.open = true; }; root.hidePopover = () => { root.open = false; };
    let time = 0; let sequence = 0; const timers = new Map();
    const clock = { now: () => time, setTimeout(callback, delay) { const id = ++sequence; timers.set(id, { callback, due: time + delay }); return id; }, clearTimeout(id) { timers.delete(id); } };
    const advance = ms => { time += ms; for (const [id, timer] of [...timers]) if (timer.due <= time && timers.delete(id)) timer.callback(); };
    return { root, button, message, trigger, document, home, node, timers, clock, advance };
}

test('snackbars safely render action feedback without focus changes and dismiss after five seconds', () => {
    const f = fixture(); const ui = new Snackbars(f.root, f.clock);
    ui.show('Before login'); assert.equal(f.root.hidden, true);
    ui.enable(true); ui.show('<b>Saved</b>');
    assert.equal(f.message.textContent, '<b>Saved</b>'); assert.equal(f.root.open, true);
    assert.equal(f.document.activeElement, f.trigger);
    f.advance(4999); assert.equal(f.root.hidden, false);
    f.advance(1); assert.equal(f.root.hidden, true); assert.equal(f.message.textContent, ''); ui.destroy();
});

test('hover, focus and background tabs pause the remaining time without hiding keyboard focus', async () => {
    const f = fixture(); const ui = new Snackbars(f.root, f.clock); ui.enable(true); ui.show('Saved');
    f.advance(2000); f.root.events.pointerenter(); f.advance(10000); assert.equal(f.root.hidden, false);
    f.document.activeElement = f.button; f.root.events.focusin(); f.root.events.pointerleave();
    assert.equal(f.timers.size, 0);
    f.document.activeElement = f.trigger; f.root.events.focusout({ relatedTarget: f.trigger }); await Promise.resolve();
    f.advance(1000); f.document.hidden = true; f.document.events.visibilitychange(); f.advance(10000);
    assert.equal(f.root.hidden, false); f.document.hidden = false; f.document.events.visibilitychange();
    f.advance(1999); assert.equal(f.root.hidden, false); f.advance(1); assert.equal(f.root.hidden, true); ui.destroy();
});

test('messages queue with a bound, deduplicate, retain focus return and clear on logout', () => {
    const f = fixture(); const ui = new Snackbars(f.root, f.clock); ui.enable(true);
    ui.show('One'); ui.show('One'); ui.show('Two'); ui.show('Two'); assert.equal(ui.queue.length, 1);
    f.document.activeElement = f.button; f.button.events.click(); assert.equal(f.message.textContent, 'Two');
    f.button.events.click(); assert.equal(f.trigger.focused, true);
    ui.show('Active'); for (let i = 0; i < 10; i++) ui.show(`Waiting ${i}`);
    assert.equal(ui.queue.length, 3); ui.enable(false);
    assert.equal(f.root.hidden, true); assert.equal(ui.queue.length, 0); assert.equal(f.timers.size, 0);
    ui.show('Late result'); assert.equal(f.root.hidden, true); ui.destroy();
});

test('snackbars remain usable in open dialogs and return to the dashboard when they close', () => {
    const f = fixture(); const ui = new Snackbars(f.root, f.clock); const dialog = f.node();
    ui.enable(true); ui.show('Saved'); assert.equal(f.root.parentElement, f.home);
    dialog.tagName = 'DIALOG'; f.document.dialogs = [dialog]; f.document.dialogChanges([{ target: dialog }]);
    assert.equal(f.root.parentElement, dialog);
    f.document.dialogs = []; f.document.events.close(); assert.equal(f.root.parentElement, f.home);
    assert.equal(f.root.open, true); ui.destroy(); assert.equal(f.root.hidden, true);
    assert.equal(f.document.observerDisconnected, true);
});

test('blog publication and withdrawal notify only after success, never after failure', async () => {
    const { browser, api, nodes } = contentFixture(); const messages = []; const original = snackbar.show;
    snackbar.show = message => messages.push(message);
    const page = { ...detail('journal'), blog: { topic: 'journal', label: 'Blog', elements: {} } };
    const post = { id: 'a'.repeat(32), version: 1, body: 'Text', status: 'draft', elements: {} };
    api.request = async url => url.includes('/blog/') ? { ...page, post } : page;
    try {
        await browser.load('#content/journal/blog/posts/' + post.id); assert.deepEqual(messages, []);
        api.request = async () => { throw new Error('Offline'); }; await browser.blog.publication(true);
        assert.deepEqual(messages, []); assert.equal(nodes['content-error'].hidden, false);
        api.request = async () => ({ ...page, post: { ...post, status: 'published' } }); await browser.blog.publication(true);
        api.request = async () => ({ ...page, post }); await browser.blog.publication(false);
        assert.deepEqual(messages, ['Beitrag veröffentlicht.', 'Beitrag zurückgezogen.']);
    } finally { snackbar.show = original; }
});

test('snackbar template and theme expose accessible mobile controls without inline styles', async () => {
    const template = await readFile(new URL('../templates/dashboard/snackbar.php', import.meta.url), 'utf8');
    const css = await readFile(new URL('../public/assets/css/snackbar.css', import.meta.url), 'utf8');
    assert.match(template, /aria-live="polite"/); assert.match(template, /aria-atomic="true"/);
    assert.match(template, /aria-label="Benachrichtigung schließen"/); assert.doesNotMatch(template, /style=/);
    assert.match(css, /env\(safe-area-inset-bottom\)/); assert.match(css, /min-height: var\(--touch-target\)/);
});

import assert from 'node:assert/strict';
import test from 'node:test';
import { FunnelFullscreen } from '../public/assets/js/dashboard/funnel-fullscreen.js';

/** The smallest element the module needs: attributes, text, listeners and focus. */
function element(tagName = 'DIV') {
    const attributes = new Map(); const listeners = {};
    return { tagName, textContent: '', focused: false,
        hasAttribute: name => attributes.has(name), getAttribute: name => attributes.get(name) ?? null, setAttribute: (name, value) => attributes.set(name, value),
        toggleAttribute(name, on) { on ? attributes.set(name, '') : attributes.delete(name); },
        addEventListener(type, listener) { listeners[type] = listener; }, fire(type, event = {}) { listeners[type]?.(event); }, focus() { this.focused = true; } };
}

test('the button switches the full screen mode and names the next step', () => {
    const work = element(); const button = element('BUTTON'); const mode = new FunnelFullscreen(work, button, element());
    button.fire('click');
    assert.equal(mode.active, true);
    assert.equal(button.getAttribute('aria-pressed'), 'true');
    assert.equal(button.textContent, 'Vollbild verlassen');
    button.fire('click');
    assert.equal(mode.active, false);
    assert.equal(button.getAttribute('aria-pressed'), 'false');
    assert.equal(button.textContent, 'Vollbild');
});

test('Escape leaves the mode and returns the focus, but not while connecting or inside a select', () => {
    const work = element(); const button = element('BUTTON'); const canvas = element(); const mode = new FunnelFullscreen(work, button, canvas);
    work.fire('keydown', { key: 'Escape', target: element() });
    assert.equal(mode.active, false, 'Escape does nothing outside the mode.');
    mode.toggle(true);
    canvas.setAttribute('data-connecting', '');
    work.fire('keydown', { key: 'Escape', target: element() });
    assert.equal(mode.active, true, 'A pending connection takes Escape first.');
    canvas.toggleAttribute('data-connecting', false);
    work.fire('keydown', { key: 'Escape', target: element('SELECT') });
    assert.equal(mode.active, true, 'A select closes its list with Escape.');
    work.fire('keydown', { key: 'Enter', target: element() });
    assert.equal(mode.active, true);
    work.fire('keydown', { key: 'Escape', target: element() });
    assert.equal(mode.active, false);
    assert.equal(button.focused, true);
});

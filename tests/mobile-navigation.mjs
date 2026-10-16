import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { MobileNavigation } from '../public/assets/js/dashboard/mobile-navigation.js';
import { renderArea } from '../public/assets/js/dashboard/areas.js';

function fixture() {
    const node = () => ({ events: {}, attributes: {}, hidden: false,
        addEventListener(name, callback) { this.events[name] = callback; },
        setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; },
        contains(target) { return target === this; }, focus() { this.focused = true; },
    });
    const toggle = node(); const nav = node(); const label = node(); const title = node();
    const links = [node(), node()]; links[1].hidden = true;
    nav.querySelectorAll = () => links; nav.contains = target => target === nav || links.includes(target);
    const media = { matches: false, addEventListener(name, handler) { this.change = handler; } };
    globalThis.window = { matchMedia: () => media };
    globalThis.document = { events: {}, addEventListener(name, handler) { this.events[name] = handler; } };
    const root = { ...node(), dataset: {}, querySelector(selector) {
        return ({ '#mobile-nav-toggle': toggle, '#cms-navigation': nav, '#mobile-nav-label': label, '#area-title': title })[selector];
    }, querySelectorAll: () => [] };
    return { ui: new MobileNavigation(root), root, toggle, nav, media, links, label, title };
}
test('mobile navigation opens a compact disclosure and Escape restores focus', () => {
    const { ui, root, toggle } = fixture();
    assert.equal(toggle.hidden, false); assert.equal(toggle.attributes['aria-expanded'], 'false');
    toggle.events.click(); assert.equal(ui.opened(), true); assert.equal(toggle.attributes['aria-expanded'], 'true');
    let prevented = false; root.events.keydown({ key: 'Escape', preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(ui.opened(), false); assert.equal(toggle.focused, true);
});
test('selection, outside clicks and keyboard focus leaving the menu close it', () => {
    const { ui, nav } = fixture(); ui.open();
    nav.events.click({ target: { closest: () => ({}) } }); assert.equal(ui.opened(), false);
    ui.open(); document.events.click({ target: {} }); assert.equal(ui.opened(), false);
    ui.open(); document.events.focusin({ target: {} }); assert.equal(ui.opened(), false);
});
test('desktop breakpoints preserve reachable focus and authorized links only', () => {
    const { ui, toggle, media, links } = fixture();
    assert.deepEqual(ui.links(), [links[0]]);
    document.activeElement = toggle; media.matches = true; media.change();
    assert.equal(links[0].focused, true); ui.open(); assert.equal(ui.opened(), false);
    document.activeElement = links[0]; media.matches = false; media.change();
    assert.equal(toggle.focused, true);
    links[0].hidden = true; ui.open(); assert.equal(ui.opened(), false);
});
test('area changes update the visible current selection without duplicating navigation links', () => {
    const { root, label, toggle } = fixture(); renderArea(root, 'statistics');
    assert.equal(label.textContent, 'Statistik');
    assert.match(toggle.attributes['aria-label'], /Aktuell: Statistik/);
});
test('mobile styles constrain the menu, keep touch targets and restore desktop tabs', async () => {
    const source = await readFile(new URL('../public/assets/css/dashboard.css', import.meta.url), 'utf8');
    assert.match(source, /\.mobile-nav-toggle[^}]*min-height: var\(--touch-target\)/);
    assert.match(source, /data-mobile-navigation[^}]*overflow-y: auto/);
    assert.match(source, /@media \(min-width: 64rem\)/);
    const template = await readFile(new URL('../templates/dashboard/index.php', import.meta.url), 'utf8');
    assert.match(template, /aria-controls="cms-navigation"/); assert.match(template, /id="cms-navigation"/);
});

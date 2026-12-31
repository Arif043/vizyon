import assert from 'node:assert/strict';
import test from 'node:test';
import { FunnelViewport } from '../public/assets/js/dashboard/funnel-viewport.js';

/** A diagram of 1000 × 600 with cards at the given boxes, as far as the view needs it. */
function diagram(cards) {
    const listeners = {}; const values = {};
    const nodes = cards.map(([offsetLeft, offsetTop, offsetWidth, offsetHeight]) => ({ offsetLeft, offsetTop, offsetWidth, offsetHeight }));
    const root = { clientWidth: 1000, clientHeight: 600, style: { setProperty: (name, value) => { values[name] = value; } },
        addEventListener: (type, listener) => { listeners[type] = listener; }, setAttribute() {}, removeAttribute() {},
        getBoundingClientRect: () => ({ left: 0, top: 0, right: 1000, bottom: 600 }) };
    const zoom = { textContent: '' }; const controls = { querySelector: () => zoom, addEventListener: (type, listener) => { listeners.control = listener; } };
    const view = new FunnelViewport(root, { querySelectorAll: () => nodes }, controls);
    const press = action => listeners.control({ target: { closest: () => ({ dataset: { view: action } }) } });
    return { view, values, zoom, listeners, press };
}

test('fitting shows all steps, never larger than life, and honours the floor', () => {
    const small = diagram([[100, 100, 240, 80], [500, 300, 240, 80]]);
    assert.equal(small.view.fit(), true);
    assert.equal(small.view.scale, 1);
    assert.deepEqual([small.values['--px'], small.values['--py']], ['80px', '60px'], 'A small diagram sits in the middle.');
    const wide = diagram([[0, 0, 240, 80], [2760, 0, 240, 80]]);
    wide.view.fit();
    assert.equal(wide.values['--k'], '0.312');
    wide.view.fit(0.8);
    assert.equal(wide.view.scale, 0.8, 'The floor keeps cards readable.');
    assert.equal(wide.values['--px'], '32px', 'What does not fit starts at the left.');
    assert.equal(diagram([]).view.fit(), false);
});

test('the wheel moves the view, Ctrl zooms around the pointer, and labels step and fit', () => {
    const { view, values, zoom, listeners, press } = diagram([[0, 0, 240, 80]]);
    view.fit();
    let stopped = 0;
    const wheel = more => listeners.wheel({ deltaX: 0, deltaY: 0, deltaMode: 0, clientX: 0, clientY: 0, preventDefault() { stopped++; }, ...more });
    const before = Number.parseInt(values['--py'], 10);
    wheel({ deltaY: 40 });
    assert.equal(Number.parseInt(values['--py'], 10), before - 40);
    assert.equal(view.following, false, 'Moving by hand ends following the diagram.');
    wheel({ deltaY: -100, ctrlKey: true, clientX: 500, clientY: 300 });
    assert.ok(view.scale > 1 && stopped === 2, 'Ctrl and wheel up zooms in and never scrolls the page.');
    for (let step = 0; step < 20; step++) press('in');
    assert.equal(view.scale, 2);
    assert.equal(zoom.textContent, '200 %');
    for (let step = 0; step < 30; step++) press('out');
    assert.equal(view.scale, 0.3);
    press('fit');
    assert.equal(view.scale, 1);
    assert.equal(view.following, true);
});

test('dragging free space moves the view, dragging a card does not', () => {
    const { view, values, listeners } = diagram([[0, 0, 240, 80]]);
    view.fit();
    const x = Number.parseInt(values['--px'], 10);
    listeners.pointerdown({ button: 0, clientX: 10, clientY: 10, target: { closest: () => ({}) } });
    listeners.pointermove({ clientX: 60, clientY: 10 });
    assert.equal(Number.parseInt(values['--px'], 10), x, 'A press on a card belongs to the card.');
    listeners.pointerdown({ button: 0, clientX: 10, clientY: 10, target: { closest: () => null } });
    listeners.pointermove({ clientX: 60, clientY: 30 });
    listeners.pointerup();
    listeners.pointermove({ clientX: 200, clientY: 200 });
    assert.equal(Number.parseInt(values['--px'], 10), x + 50);
});

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ImageCrop } from '../public/assets/js/images/crop.js';

function fixture() {
    const nodes = {}; const get = name => nodes[name] ??= { value: 'free', addEventListener() {}, focus() {}, setPointerCapture() {}, hasPointerCapture() { return true; }, releasePointerCapture() {}, getBoundingClientRect() { return { left: 10, top: 20, width: 100, height: 100 }; } };
    const editor = { ready: true, busy: false, get }; const crop = new ImageCrop(editor);
    Object.assign(crop, { active: true, width: 200, height: 200, rect: { x: 50, y: 50, width: 100, height: 100 }, draw() {} });
    return { crop, editor, nodes };
}
const pointer = (x, y, id = 1) => ({ clientX: x, clientY: y, pointerId: id, button: 0, preventDefault() {} });
test('crop gestures map CSS coordinates to image pixels and ignore other fingers', () => {
    const { crop } = fixture(); crop.start(pointer(20, 30)); crop.move(pointer(80, 90, 2)); assert.equal(crop.moved, false);
    crop.move(pointer(80, 90)); assert.deepEqual(crop.rect, { x: 20, y: 20, width: 120, height: 120 });
    crop.end(pointer(80, 90, 2)); assert.ok(crop.anchor); crop.end(pointer(80, 90)); assert.equal(crop.anchor, null);
});
test('tap-to-position and keyboard resizing work without drag and ignore processing state', () => {
    const { crop, editor } = fixture(); crop.start(pointer(15, 25)); crop.end(pointer(15, 25)); assert.equal(crop.rect.x, 0); assert.equal(crop.rect.y, 0);
    crop.key({ key: 'ArrowRight', shiftKey: true, preventDefault() {} }); assert.equal(crop.rect.width, 102);
    editor.busy = true; crop.key({ key: 'ArrowRight', shiftKey: true, preventDefault() {} }); assert.equal(crop.rect.width, 102);
});

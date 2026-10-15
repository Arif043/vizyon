import { test } from 'node:test';
import assert from 'node:assert/strict';
import { boundRect, centerRect, dragRect, keyboardRect } from '../public/assets/js/images/crop-geometry.js';

test('crop presets are centered, bounded and preserve common aspect ratios', () => {
    for (const ratio of [1, 4 / 3, 16 / 9]) {
        const rect = centerRect(1600, 900, ratio); assert.ok(Math.abs(rect.width / rect.height - ratio) < 0.01);
        assert.ok(Math.abs(rect.x - (1600 - rect.width) / 2) <= 1); assert.ok(Math.abs(rect.y - (900 - rect.height) / 2) <= 1);
    }
    assert.deepEqual(centerRect(1, 1, 16 / 9), { x: 0, y: 0, width: 1, height: 1 });
});
test('forward/reverse drags and tap bounds never produce negative or out-of-image crop values', () => {
    assert.deepEqual(dragRect({ x: 90, y: 80 }, { x: 20, y: 10 }, 100, 100), { x: 20, y: 10, width: 70, height: 70 });
    for (const rect of [dragRect({ x: 1, y: 1 }, { x: 1, y: 1 }, 100, 100), dragRect({ x: 50, y: 50 }, { x: 999, y: 999 }, 100, 100), boundRect({ x: -5, y: -5, width: 500, height: 500 }, 100, 100)]) {
        assert.ok(rect.x >= 0 && rect.y >= 0 && rect.width >= 1 && rect.height >= 1); assert.ok(rect.x + rect.width <= 100 && rect.y + rect.height <= 100);
    }
});
test('keyboard movement and resizing provide bounded alternatives to dragging', () => {
    const rect = { x: 20, y: 20, width: 40, height: 20 };
    assert.deepEqual(keyboardRect(rect, 5, 0, 100, 100), { ...rect, x: 25 });
    const resized = keyboardRect(rect, 10, 0, 100, 100, true, 2); assert.equal(resized.width, 50); assert.equal(resized.height, 25);
    const edge = keyboardRect(rect, -100, -100, 100, 100); assert.equal(edge.x, 0); assert.equal(edge.y, 0);
});
test('fixed-ratio drags grow naturally in one direction and fit the available image edges', () => {
    const rect = dragRect({ x: 10, y: 10 }, { x: 90, y: 12 }, 100, 100, 1);
    assert.equal(rect.width, 80); assert.equal(rect.height, 80);
    const edge = dragRect({ x: 90, y: 90 }, { x: 99, y: 99 }, 100, 100, 16 / 9);
    assert.ok(edge.x + edge.width <= 100 && edge.y + edge.height <= 100); assert.ok(Math.abs(edge.width / edge.height - 16 / 9) < 0.25);
});

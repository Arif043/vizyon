import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Jimp } from '../resources/images/jimp.js';
import { dimensions, limits } from '../resources/images/dimensions.js';
import { transform } from '../resources/images/operations.js';

function png(width, height) {
    const bytes = new Uint8Array(24); bytes.set([137, 80, 78, 71]);
    const data = new DataView(bytes.buffer); data.setUint32(16, width); data.setUint32(20, height); return bytes.buffer;
}
function webp(kind, payload) {
    const bytes = new Uint8Array(20 + payload.length); const data = new DataView(bytes.buffer);
    for (const [start, text] of [[0, 'RIFF'], [8, 'WEBP'], [12, kind]]) bytes.set(Buffer.from(text), start);
    data.setUint32(4, bytes.length - 8, true); data.setUint32(16, payload.length, true); bytes.set(payload, 20); return bytes.buffer;
}
test('image headers validate PNG, JPEG and all three WebP dimension encodings before decoding', () => {
    assert.deepEqual(dimensions(png(640, 480)), { width: 640, height: 480 });
    const jpeg = Uint8Array.from([255, 216, 255, 192, 0, 8, 8, 1, 224, 2, 128, 1]);
    assert.deepEqual(dimensions(jpeg.buffer), { width: 640, height: 480 });
    const extended = new Uint8Array(10); extended[4] = 99; extended[7] = 49;
    assert.deepEqual(dimensions(webp('VP8X', extended)), { width: 100, height: 50 });
    const lossless = new Uint8Array(10); lossless[0] = 47;
    new DataView(lossless.buffer).setUint32(1, 99 | (49 << 14), true);
    assert.deepEqual(dimensions(webp('VP8L', lossless)), { width: 100, height: 50 });
    const lossy = new Uint8Array(10); new DataView(lossy.buffer).setUint16(6, 100, true); lossy[8] = 50;
    assert.deepEqual(dimensions(webp('VP8 ', lossy)), { width: 100, height: 50 });
});
test('malformed, oversized and decompression-bomb headers fail before buffer allocation', () => {
    for (const data of [new ArrayBuffer(0), new ArrayBuffer(30), png(0, 2), png(8193, 1), png(4000, 4000), Uint8Array.from([255, 216, 255, 192, 0, 255]).buffer]) assert.throws(() => dimensions(data));
    for (const pair of [[NaN, 1], [1.5, 2], [-1, 1], [8192, 8192]]) assert.throws(() => limits(...pair));
    assert.doesNotThrow(() => limits(4000, 3000));
});
test('real Jimp plugins crop, resize, rotate and flip cloned pixels without mutating the input', () => {
    const image = new Jimp({ width: 4, height: 2, color: 0x00000000 });
    image.setPixelColor(0xff0000ff, 0, 0); image.setPixelColor(0x00ff00ff, 3, 0);
    assert.equal(transform(image, { type: 'horizontal' }).getPixelColor(3, 0), 0xff0000ff);
    assert.equal(transform(image, { type: 'vertical' }).getPixelColor(0, 1), 0xff0000ff);
    const cropped = transform(image, { type: 'crop', x: 0, y: 0, width: 2, height: 1 });
    assert.equal(cropped.getPixelColor(0, 0), 0xff0000ff); assert.equal(cropped.bitmap.width, 2);
    const rotated = transform(image, { type: 'rotate' }); assert.equal(rotated.bitmap.width, 2); assert.equal(rotated.bitmap.height, 4);
    const resized = transform(image, { type: 'resize', width: 8, height: 4 }); assert.equal(resized.bitmap.width, 8); assert.equal(resized.bitmap.height, 4);
    assert.equal(image.bitmap.width, 4); assert.equal(image.getPixelColor(0, 0), 0xff0000ff); assert.equal(image.getPixelColor(1, 0), 0);
});
test('invalid edits reject without altering accepted pixels or dimensions', () => {
    const image = new Jimp({ width: 4, height: 2, color: 0xff0000ff }); const original = Buffer.from(image.bitmap.data);
    for (const action of [{ type: 'crop', x: -1, y: 0, width: 2, height: 1 }, { type: 'crop', x: 3, y: 0, width: 2, height: 1 }, { type: 'resize', width: 9000, height: 2 }, { type: 'unknown' }]) assert.throws(() => transform(image, action));
    assert.deepEqual(image.bitmap.data, original); assert.equal(image.bitmap.width, 4);
});

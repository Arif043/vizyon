import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Jimp } from '../resources/images/jimp.js';
import { applyLook, validateLook } from '../resources/images/looks.js';
import { defaultLook, presets } from '../public/assets/js/images/presets.js';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test('all real Jimp filters change RGB without changing source pixels, alpha or dimensions', () => {
    const image = new Jimp({ width: 2, height: 1, color: 0x78502880 }); image.setPixelColor(0x1e96d200, 1, 0);
    const before = Buffer.from(image.bitmap.data);
    for (const key of Object.keys(presets).filter(key => key !== 'none')) {
        const output = applyLook(image, { preset: key }); assert.notDeepEqual(output.bitmap.data, before, key);
        assert.equal(output.bitmap.width, 2); assert.equal(output.bitmap.data[3], 128); assert.equal(output.bitmap.data[7], 0);
    }
    assert.deepEqual(image.bitmap.data, before);
});
test('warmth, hue, sharpness, blur and vignette are bounded, deterministic and preserve alpha', () => {
    const image = new Jimp({ width: 9, height: 9, color: 0x78502880 }); image.setPixelColor(0xe0a050ff, 4, 4);
    const source = Buffer.from(image.bitmap.data);
    for (const [key, value] of [['warmth', 50], ['hue', 80], ['sharpness', 80], ['blur', 80], ['vignette', 80]]) {
        const output = applyLook(image, { [key]: value }); assert.notDeepEqual(output.bitmap.data, source, key);
        assert.deepEqual(output.bitmap.data, applyLook(image, { [key]: value }).bitmap.data, key);
        for (let index = 3; index < source.length; index += 4) assert.equal(output.bitmap.data[index], source[index], key);
    }
    assert.deepEqual(image.bitmap.data, source);
    for (const look of [{ warmth: 101 }, { hue: 181 }, { sharpness: -1 }, { blur: Infinity }, { vignette: 101 }]) assert.throws(() => validateLook(look));
});
test('all twelve filter choices and eight adjustment controls match the CMS template registry', () => {
    const file = fileURLToPath(new URL('../templates/dashboard/image-options.php', import.meta.url));
    const actual = JSON.parse(execFileSync('php', ['-r', 'require $argv[1]; echo json_encode([$imageFilters, array_keys($imageAdjustments)]);', file], { encoding: 'utf8' }));
    assert.deepEqual(actual[0], presets); assert.deepEqual(actual[1], Object.keys(defaultLook()).filter(key => !['preset', 'intensity'].includes(key)));
    assert.equal(Object.keys(presets).length, 12); assert.equal(actual[1].length, 8);
});
test('neutral, zero-strength, repeated and reset looks are non-cumulative and deterministic', () => {
    const image = new Jimp({ width: 2, height: 2, color: 0x785028ff });
    assert.deepEqual(applyLook(image).bitmap.data, image.bitmap.data);
    assert.deepEqual(applyLook(image, { preset: 'mono', intensity: 0 }).bitmap.data, image.bitmap.data);
    const look = { preset: 'sepia', intensity: 50, brightness: 15, contrast: 10, saturation: -20 };
    assert.deepEqual(applyLook(image, look).bitmap.data, applyLook(image, look).bitmap.data);
    assert.deepEqual(applyLook(image, defaultLook()).bitmap.data, image.bitmap.data);
    const full = applyLook(image, { preset: 'mono' }); const half = applyLook(image, { preset: 'mono', intensity: 50 });
    assert.equal(half.bitmap.data[0], Math.round((image.bitmap.data[0] + full.bitmap.data[0]) / 2));
});
test('brightness, contrast and saturation controls produce real pixel changes and validate boundaries', () => {
    const image = new Jimp({ width: 1, height: 1, color: 0x785028ff });
    assert.ok(applyLook(image, { brightness: 20 }).bitmap.data[0] > image.bitmap.data[0]);
    assert.ok(applyLook(image, { brightness: -20 }).bitmap.data[0] < image.bitmap.data[0]);
    const mono = applyLook(image, { saturation: -100 }).bitmap.data; assert.equal(mono[0], mono[1]); assert.equal(mono[1], mono[2]);
    assert.notDeepEqual(applyLook(image, { contrast: 20 }).bitmap.data, image.bitmap.data);
    for (const look of [{ preset: 'toString' }, { preset: 'unknown' }, { intensity: -1 }, { intensity: 101 }, { brightness: NaN }, { contrast: Infinity }, { saturation: -101 }]) assert.throws(() => validateLook(look));
});

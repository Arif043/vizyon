import { presets, adjustments, defaultLook } from '../../public/assets/js/images/presets.js';
import { blend, detail } from './effects.js';
import { socialLook } from './social-looks.js';

/** Validates complete, non-cumulative settings before touching accepted image state. */
export function validateLook(value) {
    const look = { ...defaultLook(), ...value };
    if (!Object.hasOwn(presets, look.preset)) throw new Error('Bitte einen verfügbaren Filter auswählen.');
    for (const [key, { min: minimum, max: maximum }] of Object.entries({ intensity: { min: 0, max: 100 }, ...adjustments })) {
        if (!Number.isFinite(look[key]) || look[key] < minimum || look[key] > maximum) throw new Error('Bitte die Bildregler innerhalb der angegebenen Grenzen verwenden.');
    }
    return look;
}
function preset(image, key) {
    socialLook(image, key);
    if (key === 'mono') image.greyscale();
    if (key === 'sepia') image.sepia();
    if (key === 'warm') image.color([{ apply: 'red', params: [18] }, { apply: 'blue', params: [-12] }]);
    if (key === 'cool') image.color([{ apply: 'blue', params: [18] }, { apply: 'red', params: [-12] }]);
    if (key === 'vivid') image.contrast(0.12).color([{ apply: 'saturate', params: [18] }]);
    if (key === 'noir') image.greyscale().contrast(0.3);
    if (key === 'vintage') image.sepia().contrast(-0.12).brightness(1.08);
    if (key === 'soft') image.contrast(-0.15).brightness(1.08);
    if (key === 'matte') image.contrast(-0.2).color([{ apply: 'desaturate', params: [12] }]);
    if (key === 'cinema') image.contrast(0.15).color([{ apply: 'blue', params: [12] }, { apply: 'desaturate', params: [15] }]);
    if (key === 'invert') image.invert();
}
/** Renders every preview/export from the geometry base, avoiding cumulative filter damage. */
export function applyLook(image, settings = {}) {
    const look = validateLook(settings); const result = image.clone();
    if (look.preset !== 'none' && look.intensity > 0) {
        preset(result, look.preset);
        if (look.intensity < 100) blend(result, image.bitmap.data, look.intensity / 100);
    }
    if (look.brightness) result.brightness(1 + look.brightness / 100);
    if (look.contrast) result.contrast(look.contrast / 100);
    if (look.saturation) result.color([{ apply: look.saturation > 0 ? 'saturate' : 'desaturate', params: [Math.abs(look.saturation)] }]);
    if (look.warmth) result.color([{ apply: 'red', params: [look.warmth * 0.3] }, { apply: 'blue', params: [-look.warmth * 0.3] }]);
    if (look.hue) result.color([{ apply: 'hue', params: [look.hue] }]);
    detail(result, look);
    for (let index = 3; index < result.bitmap.data.length; index += 4) result.bitmap.data[index] = image.bitmap.data[index];
    return result;
}

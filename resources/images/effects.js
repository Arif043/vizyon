import { Jimp } from './jimp.js';

/** Blends RGB only; image transparency is never replaced by a filter or convolution. */
export function blend(image, before, amount) {
    const after = image.bitmap.data;
    for (let index = 0; index < after.length; index++) if (index % 4 !== 3) after[index] = Math.round(before[index] + (after[index] - before[index]) * amount);
}
export function vignette(image, strength) {
    const { width, height, data } = image.bitmap;
    image.scan((x, y, index) => {
        const distance = (((x + 0.5) / width * 2 - 1) ** 2 + ((y + 0.5) / height * 2 - 1) ** 2) / 2;
        const shade = 1 - strength / 100 * distance ** 2 * 0.85;
        for (let channel = 0; channel < 3; channel++) data[index + channel] = Math.round(data[index + channel] * shade);
    });
}
export function detail(image, look) {
    if (look.sharpness) { const amount = look.sharpness / 100; image.convolution([[0, -amount, 0], [-amount, 1 + 4 * amount, -amount], [0, -amount, 0]]); }
    if (look.blur) soften(image, look.blur);
    if (look.vignette) vignette(image, look.vignette);
}
/** Caps the blur working raster because Jimp's blur allocates four per-pixel JS arrays. */
function soften(image, strength) {
    const { width, height, data } = image.bitmap; const scale = Math.min(1, 1200 / Math.max(width, height));
    const small = new Jimp({ width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) });
    small.scan((x, y, index) => {
        const source = (Math.min(height - 1, Math.floor(y / scale)) * width + Math.min(width - 1, Math.floor(x / scale))) * 4;
        for (let channel = 0; channel < 4; channel++) small.bitmap.data[index + channel] = data[source + channel];
    });
    small.blur(Math.max(1, Math.round(strength / 100 * Math.max(small.bitmap.width, small.bitmap.height) / 100))).resize({ w: width, h: height });
    const softened = small.bitmap.data;
    for (let index = 0; index < data.length; index++) if (index % 4 !== 3) data[index] = Math.round(data[index] + (softened[index] - data[index]) * strength / 100);
}

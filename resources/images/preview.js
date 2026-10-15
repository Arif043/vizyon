import { Jimp } from './jimp.js';
import { applyLook } from './looks.js';
import { presets } from '../../public/assets/js/images/presets.js';

export function canvas(image) {
    const { width, height, data } = image.bitmap; const output = new OffscreenCanvas(width, height);
    output.getContext('2d').putImageData(new ImageData(new Uint8ClampedArray(data.buffer, data.byteOffset, data.byteLength), width, height), 0, 0);
    return output;
}
export function previewBase(image) {
    const source = canvas(image); const scale = Math.min(1, 1200 / Math.max(source.width, source.height));
    const output = new OffscreenCanvas(Math.max(1, Math.round(source.width * scale)), Math.max(1, Math.round(source.height * scale)));
    const context = output.getContext('2d'); context.drawImage(source, 0, 0, output.width, output.height);
    const result = Jimp.fromBitmap(context.getImageData(0, 0, output.width, output.height)); source.width = source.height = output.width = output.height = 1;
    return result;
}
export function bitmap(image) {
    const output = canvas(image); const result = output.transferToImageBitmap(); output.width = output.height = 1; return result;
}
export function thumbnails(base) {
    const scale = Math.min(1, 112 / Math.max(base.bitmap.width, base.bitmap.height));
    const small = base.clone().resize({ w: Math.max(1, Math.round(base.bitmap.width * scale)), h: Math.max(1, Math.round(base.bitmap.height * scale)) });
    return Object.keys(presets).map(key => ({ key, preview: bitmap(applyLook(small, { preset: key })) }));
}

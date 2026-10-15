import { Jimp } from './jimp.js';
import { dimensions, limits } from './dimensions.js';
import { transform } from './operations.js';
import { applyLook, validateLook } from './looks.js';
import { defaultLook } from '../../public/assets/js/images/presets.js';
import { canvas, bitmap, previewBase, thumbnails } from './preview.js';

let original; let current; let base; let look = defaultLook(); let compare = false;
const MAX_BYTES = 20 * 1024 * 1024;
async function load(file) {
    if (!(file instanceof Blob) || file.size < 1 || file.size > MAX_BYTES) throw new Error('Bitte ein Bild mit maximal 20 MB auswählen.');
    dimensions(await file.arrayBuffer());
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    try {
        limits(bitmap.width, bitmap.height);
        const canvas = new OffscreenCanvas(bitmap.width, bitmap.height); const context = canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(bitmap, 0, 0);
        original = Jimp.fromBitmap(context.getImageData(0, 0, bitmap.width, bitmap.height)); current = original.clone();
        canvas.width = canvas.height = 1;
    } finally { bitmap.close(); }
}
function preview(id, refresh) {
    if (refresh) base = previewBase(current);
    const image = bitmap(compare ? base : applyLook(base, look)); const samples = refresh ? thumbnails(base) : [];
    self.postMessage({ id, preview: image, presets: samples, look, compare, width: current.bitmap.width, height: current.bitmap.height }, [image, ...samples.map(item => item.preview)]);
}
async function exportImage(id) {
    const image = canvas(applyLook(current, look)); const blob = await image.convertToBlob({ type: 'image/png' }); image.width = image.height = 1;
    if (blob.size > MAX_BYTES) throw new Error('Das bearbeitete Bild ist größer als 20 MB. Bitte die Abmessungen verkleinern.');
    self.postMessage({ id, blob });
}
self.addEventListener('message', async ({ data }) => {
    try {
        const refresh = ['load', 'reset', 'edit'].includes(data.type);
        if (data.type === 'load') { await load(data.file); look = defaultLook(); compare = false; }
        else {
            if (!current) throw new Error('Bitte zuerst ein Bild laden.');
            if (data.type === 'reset') { current = original.clone(); look = defaultLook(); compare = false; }
            else if (data.type === 'edit') current = transform(current, data.action);
            else if (data.type === 'look') { look = validateLook(data.look); compare = false; }
            else if (data.type === 'compare') compare = Boolean(data.compare);
            else if (data.type === 'export') { await exportImage(data.id); return; }
            else throw new Error('Ungültige Bildaktion.');
        }
        preview(data.id, refresh);
    } catch (error) { self.postMessage({ id: data.id, error: error.message || 'Das Bild konnte nicht bearbeitet werden.' }); }
});

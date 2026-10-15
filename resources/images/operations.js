import { limits } from './dimensions.js';

/** Applies only explicit bounded edits; never mutates the currently accepted image on failure. */
export function transform(image, action) {
    if (action.type === 'resize') limits(action.width, action.height);
    else if (action.type === 'crop') {
        limits(action.width, action.height);
        if (!Number.isInteger(action.x) || !Number.isInteger(action.y) || action.x < 0 || action.y < 0
            || action.x + action.width > image.bitmap.width || action.y + action.height > image.bitmap.height) throw new Error('Der Ausschnitt muss vollständig innerhalb des Bildes liegen.');
    } else if (!['rotate', 'horizontal', 'vertical'].includes(action.type)) throw new Error('Diese Bildbearbeitung wird nicht unterstützt.');
    const result = image.clone();
    if (action.type === 'resize') result.resize({ w: action.width, h: action.height });
    if (action.type === 'crop') result.crop({ x: action.x, y: action.y, w: action.width, h: action.height });
    if (action.type === 'rotate') result.rotate(90);
    if (action.type === 'horizontal') result.flip({ horizontal: true });
    if (action.type === 'vertical') result.flip({ vertical: true });
    limits(result.bitmap.width, result.bitmap.height); return result;
}

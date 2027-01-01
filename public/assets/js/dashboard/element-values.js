import { elementState } from './element-core.js';

/** Hydrates typed database values without manufacturing file inputs or losing stable instance IDs. */
export function hydrateElements(definitions, values, media = []) {
    const lookup = new Map(media.map(item => [item.id, item]));
    return hydrate(definitions, values, lookup);
}
function hydrate(definitions, values = {}, media) {
    const state = elementState(definitions);
    for (const [key, definition] of Object.entries(definitions)) {
        const value = values?.[key]; const entry = state[key];
        if (value === undefined || value === null) continue;
        if (definition.type === 'container') {
            entry.instances = (definition.repeatable ? value : [value]).map(instance => ({ id: instance.id, fields: hydrate(definition.elements, instance.elements, media) }));
        } else if (definition.type === 'image_series') entry.items = value.map(item => hydrateMedium({ id: item.id }, item, media));
        else if (definition.type === 'image' || definition.type === 'video') hydrateMedium(entry, value, media);
        else if (definition.type === 'link') { entry.value = value.url; entry.label = value.label; }
        else entry.value = String(value);
    }
    return state;
}
function hydrateMedium(entry, value, media) {
    entry.file = value.file ?? null; entry.mediaId = value.mediaId; entry.media = media.get(value.mediaId); entry.alt = value.alt || '';
    entry.mobile = { id: crypto.randomUUID(), file: value.mobile?.file ?? null, alt: value.mobile?.alt || '', mediaId: value.mobile?.mediaId, media: media.get(value.mobile?.mediaId) };
    return entry;
}

/**
 * The typed values of a form state, for hosts that keep them in their own draft. A newly chosen file stays in the value
 * as `{file}` until uploadPayload() turns it into an upload.
 */
export const elementValues = (definitions, state) => encode(definitions, state, null);

/** A JSON body, or multipart with `payload` and the files when the values hold chosen files. */
export function uploadPayload(body) {
    const files = [];
    const result = assignUploads(body, files);
    if (!files.length) return result;
    checkLimits(files);
    const form = new FormData();
    form.append('payload', JSON.stringify(result));
    files.forEach((file, index) => form.append(`f${index}`, file));
    return form;
}
function assignUploads(value, files) {
    if (Array.isArray(value)) return value.map(item => assignUploads(item, files));
    if (!value || typeof value !== 'object') return value;
    return Object.fromEntries(Object.entries(value).map(([key, item]) =>
        (key === 'file' && item instanceof Blob ? ['upload', `f${files.push(item) - 1}`] : [key, assignUploads(item, files)])));
}
function checkLimits(files) {
    if (files.length > 20 || files.reduce((size, file) => size + file.size, 0) > 104857600) throw new Error('Maximal 20 Dateien und insgesamt 100 MB pro Speichervorgang erlaubt.');
}

/** Serializes files and scalar values together; no media is uploaded outside the save transaction. */
export function sectionPayload(definitions, state, page) {
    const form = new FormData(); const files = [];
    const elements = encode(definitions, state, files);
    checkLimits(files);
    form.append('payload', JSON.stringify({ version: page.values.version, schemaHash: page.schemaHash, elements }));
    files.forEach((file, index) => form.append(`f${index}`, file));
    return form;
}
function encode(definitions, state, files) {
    const values = Object.create(null);
    for (const [key, definition] of Object.entries(definitions)) {
        const entry = state[key];
        if (definition.type === 'container') {
            const instances = entry.instances.map(instance => ({ id: instance.id, elements: encode(definition.elements, instance.fields, files) }));
            values[key] = definition.repeatable ? instances : instances[0];
        } else if (definition.type === 'image_series') values[key] = entry.items.map(item => ({ id: item.id, ...image(item, definition, files) }));
        else if (definition.type === 'image' || definition.type === 'video') values[key] = image(entry, definition, files);
        else if (definition.type === 'link') values[key] = entry.value || entry.label ? { url: entry.value || '', label: entry.label || '' } : null;
        else values[key] = entry.value === '' ? null : definition.type === 'number' ? Number(entry.value) : entry.value;
    }
    return values;
}
function image(entry, definition, files) {
    const mobile = entry.mobile && source(entry.mobile, definition, files);
    if (!entry.file && !entry.mediaId) {
        if (mobile && !files) return { mobile }; // a draft keeps it; the server asks for the desktop file
        if (mobile) throw new Error('Bitte zu jeder Mobile-Variante auch eine Desktop-Datei auswählen.');
        return null;
    }
    return { ...source(entry, definition, files), ...(mobile ? { mobile } : {}) };
}
function source(entry, definition, files) {
    if (!entry.file && !entry.mediaId) return null;
    const upload = () => (files ? { upload: `f${files.push(entry.file) - 1}` } : { file: entry.file });
    const source = entry.file ? upload() : { mediaId: entry.mediaId };
    return definition.type === 'video' ? source : { ...source, alt: definition.decorative ? '' : entry.alt || '' };
}

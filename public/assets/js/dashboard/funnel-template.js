/** The funnel template of the sign-up page (`funnel` block in config/cms.json) and the values hooks keep for it. */
import { hooksOf } from './funnel-hooks.js';
import { nodeOf } from './funnel-model.js';

/** The key of the chosen sign-up page, "" for the built-in page. */
export const pageOf = funnel => nodeOf(funnel, 'optin')?.settings?.page ?? '';

/** The template {label, elements} of the chosen page, or null when the standard fields apply. */
export const templateOf = funnel => (funnel.pageChoices ?? []).find(page => page.key === pageOf(funnel))?.funnel ?? null;

/** `heading` and `intro` are fields of the hook itself, shared with the built-in page. */
export const shared = (key, definition) => ['heading', 'intro'].includes(key) && definition.type === 'text';

/** The values of one hook in the shape of the template. */
export function valuesOf(funnel, hook, template = templateOf(funnel)) {
    const stored = hook.content?.[pageOf(funnel)] ?? {};
    return Object.fromEntries(Object.entries(template.elements)
        .map(([key, definition]) => [key, shared(key, definition) ? hook[key] || null : stored[key]]));
}

/** Writes form values back into the hook of the draft. */
export function putValues(funnel, hook, values, template = templateOf(funnel)) {
    const page = pageOf(funnel);
    const own = {};
    for (const [key, definition] of Object.entries(template.elements)) {
        if (shared(key, definition)) hook[key] = values[key] ?? '';
        else own[key] = values[key];
    }
    hook.content = { ...hook.content, [page]: { ...hook.content?.[page], ...own } };
}

/** True for a value that shows nothing. */
export function isEmpty(value) {
    if (value === null || value === undefined) return true;
    if (typeof value === 'string') return value.trim() === '';
    if (Array.isArray(value)) return value.length === 0;
    if (typeof value !== 'object') return false;
    if (value.mediaId || value.file) return false;
    if ('url' in value) return String(value.url ?? '').trim() === '';
    return Object.values(value.elements ?? {}).every(isEmpty);
}

/** Whether a hook fills in anything of its own for the sign-up page. */
export function hasContent(funnel, hook) {
    const template = templateOf(funnel);
    const values = template ? Object.values(valuesOf(funnel, hook, template)) : [hook.heading, hook.intro];
    return values.some(value => !isEmpty(value));
}

/** Required fields of the template that stay empty on the page; later hooks fall back to the first. */
export function missingFields(funnel) {
    const template = templateOf(funnel);
    const [first] = hooksOf(funnel);
    if (!template || !first) return [];
    const values = valuesOf(funnel, first, template);
    return Object.entries(template.elements).filter(([key, definition]) => definition.required && isEmpty(values[key]))
        .map(([, definition]) => `Aufhänger „${first.name}“: Das Pflichtfeld „${definition.label}“ der Vorlage ist leer.`);
}

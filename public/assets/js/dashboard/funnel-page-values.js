/** Pure logic of the page editor: which templates a station may use and what a hook shows differently from its page. */

/** upsell and downsell share the templates of an extra offer. */
export const stationOf = role => (role === 'upsell' || role === 'downsell' ? 'offer' : role);

/** [key, label] of the templates of one station. */
export const templateChoices = (templates, role) =>
    Object.entries(templates).filter(([, template]) => template.for.includes(stationOf(role))).map(([key, template]) => [key, template.label]);

/** The stored template if the station may use it, else the built-in one of the station. */
export const templateKey = (templates, role, key) => (templates[key]?.for.includes(stationOf(role)) ? key : stationOf(role));

const stable = value => JSON.stringify(value, (_, item) => (item && typeof item === 'object' && !Array.isArray(item) && !(typeof Blob === 'function' && item instanceof Blob)
    ? Object.fromEntries(Object.keys(item).sort().map(key => [key, item[key]])) : item));

const hasFile = value => value !== null && typeof value === 'object' && (value.file ? true : Object.values(value).some(hasFile));

/** True when a field has no content, so it inherits from the page. */
export function isEmpty(value) {
    if (value === null || value === undefined || value === '') return true;
    if (Array.isArray(value)) return value.length === 0;
    return typeof value === 'object' && 'url' in value && !value.url;
}

/** What a hook shows: its deviations over the page values. */
export const overlay = (values, variant = {}) => ({ ...values, ...Object.fromEntries(Object.entries(variant).filter(([, value]) => !isEmpty(value))) });

/** The fields of `edited` that differ from the page and have content; only these are the hook's deviations. */
export function deviations(values, edited) {
    return Object.fromEntries(Object.entries(edited).filter(([key, value]) => !isEmpty(value) && (hasFile(value) || stable(value) !== stable(values[key] ?? null))));
}

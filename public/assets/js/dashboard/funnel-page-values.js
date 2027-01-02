/** Pure logic of the page editor: templates of a station, which pages have variants and what a variant inherits. */

/** Only these pages may look different per variant; the server ignores deviations of all others. */
export const VARIANT_ROLES = ['optin', 'sales', 'apply'];

/** The first page of a funnel, which also holds the data of its variants. */
export const entryRole = funnel => (funnel.sale ? 'sales' : 'optin');

/** upsell and downsell share the templates of an extra offer. */
export const stationOf = role => (role === 'upsell' || role === 'downsell' ? 'offer' : role);

/** [key, label] of the templates of one station. */
export const templateChoices = (templates, role) =>
    Object.entries(templates).filter(([, template]) => template.for.includes(stationOf(role))).map(([key, template]) => [key, template.label]);

/** The stored template if the station may use it, else the built-in one of the station. */
export const templateKey = (templates, role, key) => (templates[key]?.for.includes(stationOf(role)) ? key : stationOf(role));

const identities = new WeakMap();
let serial = 0;
const identity = file => identities.get(file) ?? identities.set(file, `file-${serial += 1}`).get(file);

const normalize = (_, item) => {
    if (typeof Blob === 'function' && item instanceof Blob) return identity(item);
    if (!item || typeof item !== 'object' || Array.isArray(item)) return item;
    return Object.fromEntries(Object.keys(item).sort().map(key => [key, item[key]]));
};
const stable = value => JSON.stringify(value ?? null, normalize);

/** True when a field has no content, so it inherits from the page. */
export function isEmpty(value) {
    if (value === null || value === undefined || value === '') return true;
    if (Array.isArray(value)) return value.length === 0;
    return typeof value === 'object' && 'url' in value && !value.url;
}

/** What a variant shows: its deviations over the standard values. */
export const overlay = (values, variant = {}) => ({ ...values, ...Object.fromEntries(Object.entries(variant).filter(([, value]) => !isEmpty(value))) });

/**
 * The deviations after an edit. A field is one when it already was or was changed since the form was filled
 * (`initial`), and it has content that differs from the standard. Everything else stays inherited.
 */
export function variantValues(standard, initial, edited, previous = {}) {
    return Object.fromEntries(Object.entries(edited).filter(([key, value]) => (key in previous || stable(value) !== stable(initial[key]))
        && !isEmpty(value) && stable(value) !== stable(standard[key])));
}

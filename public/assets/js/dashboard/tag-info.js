import { headNotes, headTags } from './head-tags.js';

export { headTags as seoTags };

const infoIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>';
const normalize = value => (Array.isArray(value) ? value.join(', ') : String(value)).replace(/[\r\n\t]+/g, ' ').trim();
const escapes = {
    attribute: text => text.replaceAll('&', '&amp;').replaceAll('"', '&quot;'),
    text: text => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
    json: text => JSON.stringify(text).slice(1, -1).replaceAll('<', '\\u003C').replaceAll('>', '\\u003E').replaceAll('&', '\\u0026'),
};

/** The tag patterns a field writes for a value; null when the field writes no head output. */
export function tagsFor(key, value) {
    const tags = headTags[key];
    return typeof tags === 'function' ? tags(value) : tags ?? null;
}

/** Fills a tag pattern with the field value, escaped as the website renders it; empty values drop the content part. */
export function renderTag(pattern, value) {
    const text = normalize(value);
    const escape = pattern.startsWith('<title>') ? escapes.text : pattern.startsWith('<script') ? escapes.json : escapes.attribute;
    if (text) return pattern.replaceAll('{value}', escape(text));
    return pattern.replace(' content="{value}"', '').replaceAll('{value}', '');
}

/** Reads the value a field currently holds; file inputs report the chosen file name. */
export function fieldValue(field) {
    if (field?.type === 'file') return field.files?.[0]?.name ?? '';
    return field?.value ?? '';
}

function node(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
}

function render(panel, key, value) {
    const shown = normalize(value);
    const current = node('p', 'tag-info-value', 'Aktueller Wert: ');
    current.append(shown ? node('code', '', shown) : node('span', '', 'leer – dieses Feld setzt keinen eigenen Inhalt.'));
    const list = node('ul');
    for (const tag of tagsFor(key, value).filter(tag => shown || tag.includes('{value}'))) { const item = node('li'); item.append(node('code', '', renderTag(tag, value))); list.append(item); }
    panel.replaceChildren(node('p', '', 'Setzt im <head> der Website:'), list, ...(headNotes[key] ? [node('p', 'tag-info-note', headNotes[key])] : []), current);
}

/**
 * Info button plus panel listing the head tags a field writes, filled with its current value and kept
 * live while open. `source` receives the input events. Everything is set with textContent, so field
 * values are never parsed as markup. Returns null for fields without head output.
 */
function toggle(key, name, id, source, valueOf) {
    if (!headTags[key] || !name || !source) return null;
    const button = node('button', 'tag-info');
    button.type = 'button';
    button.innerHTML = infoIcon;
    button.setAttribute('aria-label', `HTML-Tags für „${name}“`);
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', id);
    const panel = node('div', 'tag-info-panel');
    panel.id = id; panel.hidden = true;
    const refresh = () => { if (!panel.hidden) render(panel, key, valueOf()); };
    const show = open => { button.setAttribute('aria-expanded', String(open)); panel.hidden = !open; refresh(); };
    button.addEventListener('click', () => show(button.getAttribute('aria-expanded') !== 'true'));
    button.addEventListener('keydown', event => { if (event.key === 'Escape' && !panel.hidden) { event.stopPropagation(); show(false); } });
    for (const type of ['input', 'change', 'click']) source.addEventListener(type, refresh);
    return [button, panel];
}

/** Label row with the info button for a labelled field, plus its panel. */
export function tagInfo(field, label, key, valueOf = () => fieldValue(field)) {
    const parts = label && field ? toggle(key, label.textContent.trim(), `${field.id}-tags`, field, valueOf) : null;
    if (!parts) return null;
    const row = node('div', 'field-label-row');
    row.append(label, parts[0]);
    return [row, parts[1]];
}

/** Adds the info button into a fieldset's legend (checkbox groups) and the panel right after it. */
export function attachLegendTagInfo(fieldset, key, valueOf) {
    const legend = [...(fieldset?.children ?? [])].find(child => child.tagName === 'LEGEND');
    if (!legend || legend.querySelector?.('.tag-info')) return;
    const parts = toggle(key, legend.textContent.trim(), `${fieldset.id}-tags`, fieldset, valueOf);
    if (!parts) return;
    legend.classList.add('field-label-legend'); legend.append(parts[0]); legend.after(parts[1]);
}

/** Puts a named label row with the info button before a list (e.g. repeatable profiles). */
export function attachListTagInfo(list, name, key, valueOf) {
    if (!list?.parentElement || list.previousElementSibling?.classList?.contains('tag-info-panel')) return;
    const parts = toggle(key, name, `${list.id}-tags`, list, valueOf);
    if (!parts) return;
    const row = node('div', 'field-label-row'); row.append(node('span', 'field-label', name), parts[0]);
    list.before(row, parts[1]);
}

/** Adds the info toggle to a field whose label is already in the document. */
export function attachTagInfo(field, key, valueOf) {
    const label = field?.labels?.[0];
    const parent = label?.parentElement;
    if (!parent || parent.classList.contains('field-label-row')) return;
    const anchor = label.nextSibling;
    const parts = tagInfo(field, label, key, valueOf);
    if (!parts) return;
    parent.insertBefore(parts[0], anchor);
    parts[0].after(parts[1]);
}

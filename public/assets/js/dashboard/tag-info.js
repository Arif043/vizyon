const meta = (attribute, name) => `<meta ${attribute}="${name}" content="{value}">`;
const title = ['<title>{value}</title>', meta('property', 'og:title'), meta('name', 'twitter:title')];
const imageAlt = [meta('property', 'og:image:alt'), meta('name', 'twitter:image:alt')];
const image = [meta('property', 'og:image'), meta('name', 'twitter:image'), '<meta name="twitter:card" content="summary_large_image">'];

/**
 * Head output per SEO field, mirroring SeoHead::build() and SeoSettings::tags().
 * Keys are general SEO settings and page SEO override keys; {value} marks the field's content.
 * Fields that only feed JSON-LD (website name, publisher, logo) write no HTML tag and are left out.
 */
export const seoTags = {
    title, titleTemplate: title,
    description: [meta('name', 'description'), meta('property', 'og:description'), meta('name', 'twitter:description')],
    author: [meta('name', 'author')],
    robots: [meta('name', 'robots')],
    ogSiteName: [meta('property', 'og:site_name')],
    googleVerification: [meta('name', 'google-site-verification')],
    previewAlt: imageAlt, imageAlt, preview: image, image,
};

const infoIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>';
const normalize = value => String(value).replace(/[\r\n\t]+/g, ' ').trim();
const escapes = {
    attribute: text => text.replaceAll('&', '&amp;').replaceAll('"', '&quot;'),
    text: text => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
};

/** Fills a tag pattern with the field value, escaped as the website renders it; empty values drop the content part. */
export function renderTag(pattern, value) {
    const text = normalize(value);
    const escape = pattern.startsWith('<title>') ? escapes.text : escapes.attribute;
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

function render(panel, tags, value) {
    const shown = normalize(value);
    const current = node('p', 'tag-info-value', 'Aktueller Wert: ');
    current.append(shown ? node('code', '', shown) : node('span', '', 'leer – dieses Feld setzt keinen eigenen Inhalt.'));
    const list = node('ul');
    for (const tag of tags.filter(tag => shown || tag.includes('{value}'))) { const item = node('li'); item.append(node('code', '', renderTag(tag, value))); list.append(item); }
    panel.replaceChildren(node('p', '', 'Setzt im <head> der Website:'), list, current);
}

/**
 * Builds a label row with an info toggle plus a panel listing the head tags the field writes,
 * filled with its current value and kept live while open. Returns null for fields without tags.
 * Everything is set with textContent, so field values are never parsed as markup.
 */
export function tagInfo(field, label, key, valueOf = () => fieldValue(field)) {
    const tags = seoTags[key];
    if (!tags || !label || !field) return null;
    const row = node('div', 'field-label-row');
    const button = node('button', 'tag-info');
    button.type = 'button';
    button.innerHTML = infoIcon;
    button.setAttribute('aria-label', `HTML-Tags für „${label.textContent.trim()}“`);
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', `${field.id}-tags`);
    const panel = node('div', 'tag-info-panel');
    panel.id = `${field.id}-tags`;
    panel.hidden = true;
    const refresh = () => { if (!panel.hidden) render(panel, tags, valueOf()); };
    const toggle = open => { button.setAttribute('aria-expanded', String(open)); panel.hidden = !open; refresh(); };
    button.addEventListener('click', () => toggle(button.getAttribute('aria-expanded') !== 'true'));
    button.addEventListener('keydown', event => { if (event.key === 'Escape' && !panel.hidden) { event.stopPropagation(); toggle(false); } });
    for (const type of ['input', 'change']) field.addEventListener(type, refresh);
    row.append(label, button);
    return [row, panel];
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

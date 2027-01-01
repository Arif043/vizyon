/** Safe default presentation; a website may replace the trusted PHP partial and client renderer. */
export function popupElements(host, definitions, values, media, basePath) {
    const lookup = new Map(media.map(item => [item.id, item]));
    for (const [key, definition] of Object.entries(definitions)) {
        const value = values[key]; if (value === null || value === undefined) continue;
        if (definition.type === 'container') {
            for (const instance of definition.repeatable ? value : [value]) {
                const group = document.createElement('section'); popupElements(group, definition.elements, instance.elements, media, basePath); host.append(group);
            }
        } else if (definition.type === 'image_series') for (const image of value) appendMedia(host, image, 'image', lookup, basePath);
        else if (['image', 'video'].includes(definition.type)) appendMedia(host, value, definition.type, lookup, basePath);
        else if (definition.type === 'link') {
            const href = safeLink(value.url, basePath); if (!href) continue;
            const link = document.createElement('a'); link.href = href; link.textContent = value.label; host.append(link);
        } else if (definition.validation?.format === 'download') {
            const block = document.createElement('section'); host.append(block);
            import('./download.js').then(module => module.popupDownload(block, value, basePath)).catch(() => { block.textContent = 'Das Formular konnte nicht geladen werden. Bitte lade die Seite neu.'; });
        } else {
            const text = document.createElement('p'); text.textContent = String(value); host.append(text);
        }
    }
}
function appendMedia(host, value, type, lookup, basePath) {
    const item = medium(lookup, value.mediaId, type, basePath); if (!item) return;
    const mobile = medium(lookup, value.mobile?.mediaId, type, basePath);
    const node = document.createElement(type === 'video' ? 'video' : 'img');
    if (type === 'video') { node.controls = true; node.preload = 'metadata'; }
    else node.alt = value.alt || '';
    if (mobile) {
        const wrapper = type === 'video' ? node : document.createElement('picture');
        const source = document.createElement('source'); source.media = '(width < 48rem)';
        if (!mobile.src.startsWith('blob:')) source.type = type === 'video' ? 'video/mp4' : 'image/webp';
        if (type === 'video') {
            source.src = mobile.src;
            const fallback = document.createElement('source'); fallback.src = item.src; fallback.type = 'video/mp4';
            node.append(source, fallback);
        } else { source.srcset = mobile.src; wrapper.append(source, node); node.src = item.src; }
        host.append(wrapper); return;
    }
    node.src = item.src; host.append(node);
}
/** Saved media under the CMS media path, or (in CMS previews) a pending file's same-origin blob URL. */
function medium(lookup, id, type, basePath) {
    const item = lookup.get(id);
    if (item?.kind !== type || item.status !== 'ready' || typeof item.url !== 'string') return null;
    if (/^\/media\/[a-f0-9]{32}\/file$/.test(item.url)) return { ...item, src: basePath + item.url };
    const origin = globalThis.location?.origin;
    return origin && item.url.startsWith(`blob:${origin}/`) ? { ...item, src: item.url } : null;
}
function safeLink(value, basePath) {
    if (typeof value !== 'string' || /[\p{C}<>\\]/u.test(value) || value.startsWith('//')) return null;
    if (value.startsWith('/')) return basePath + value;
    try { return ['http:', 'https:', 'mailto:', 'tel:'].includes(new URL(value).protocol) ? value : null; } catch { return null; }
}

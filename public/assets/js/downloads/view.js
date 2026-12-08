/** Text-only DOM helpers of the download widget; CMS texts never become HTML. */
export function node(tag, text = '', className = '') {
    const element = document.createElement(tag); element.textContent = text; if (className) element.className = className; return element;
}

/** The offer's preview image with size and alt text (empty alt: decorative), or null. */
export function previewImage(preview, basePath = '') {
    if (!preview) return null;
    const image = document.createElement('img'); image.className = 'download-offer-preview';
    image.src = `${basePath}${preview.path}`; image.alt = preview.alt || '';
    if (preview.width > 0 && preview.height > 0) { image.width = preview.width; image.height = preview.height; }
    image.loading = 'lazy'; image.decoding = 'async'; return image;
}

/** Describes a file as "PDF · 1,2 MB". */
export function fileFacts(file, locale = 'de-DE') {
    const extension = (file.name.split('.').pop() || '').toUpperCase();
    return `${extension} · ${size(file.size, locale)}`;
}

/** Formats a byte count with the page language. */
export function size(bytes, locale = 'de-DE') {
    const [value, unit] = bytes >= 1048576 ? [bytes / 1048576, 'MB'] : [Math.max(bytes / 1024, 0.1), 'KB'];
    return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(value)} ${unit}`;
}

/** A random 32-digit hex identity that makes a repeated submission harmless. */
export function requestId() {
    const bytes = new Uint8Array(16); globalThis.crypto.getRandomValues(bytes);
    return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
}

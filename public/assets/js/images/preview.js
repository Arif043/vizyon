/** Shared thumbnail feedback for content and fixed image fields; callers own its lifetime. */
export function imagePreview(host, source, alt = 'Bildvorschau') {
    const local = source instanceof Blob;
    const url = local ? URL.createObjectURL(source) : typeof source === 'string' ? source : null;
    if (!url) return () => {};
    const figure = node('figure', '', 'element-media-preview');
    const image = node('img'); image.alt = alt; image.width = 128; image.height = 96;
    image.loading = 'lazy'; image.decoding = 'async';
    const status = node('figcaption', 'Vorschau wird geladen …', 'general-hint'); status.setAttribute('role', 'status');
    const retry = node('button', 'Vorschau erneut laden', 'button button-secondary'); retry.type = 'button'; retry.hidden = true;
    const load = () => { retry.hidden = true; status.hidden = false; status.textContent = 'Vorschau wird geladen …'; image.src = url; };
    image.addEventListener('load', () => { image.hidden = false; status.hidden = true; retry.hidden = true; });
    image.addEventListener('error', () => { image.hidden = true; status.hidden = false; status.textContent = local ? 'Die Bildvorschau konnte nicht geladen werden.' : 'Die Bildvorschau konnte nicht geladen werden. Bleibt das so, fehlt die gespeicherte Datei: Bild bitte neu auswählen.'; retry.hidden = false; });
    retry.addEventListener('click', load); figure.append(image, status, retry); host.append(figure); load();
    return () => { if (local) URL.revokeObjectURL(url); };
}

function node(tag, text = '', className = '') {
    const element = document.createElement(tag); element.textContent = text; element.className = className; return element;
}

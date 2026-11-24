const urls = new WeakMap();
const tabName = 'vizyon-preview';

/** Browser-local address of a pending file; it stays valid while this admin tab is open. */
export function previewUrl(file) {
    if (!urls.has(file)) urls.set(file, URL.createObjectURL(file));
    return urls.get(file);
}

/** Turns an editor's save payload (JSON object, or FormData with f0 … files) into a preview request. */
export function previewBody(target, payload) {
    if (!(payload instanceof FormData)) return { target, payload };
    const uploads = {};
    for (const [name, value] of payload.entries()) if (/^f\d{1,2}$/.test(name) && value instanceof Blob) uploads[name] = previewUrl(value);
    return { target, payload: JSON.parse(payload.get('payload')), uploads };
}

function message(error) {
    const fields = Object.values(error.fields || {}).slice(0, 3);
    return [error.message, ...fields].join(' ') + ' Nichts wurde gespeichert.';
}

function waiting(tab) {
    try {
        if (tab.location.href !== 'about:blank') return;
        tab.document.title = 'Vorschau wird vorbereitet …';
        tab.document.body.textContent = 'Vorschau wird vorbereitet …';
    } catch { /* A foreign or closed document keeps its own content. */ }
}

/**
 * "Vorschau" for one editor: sends its unsaved save payload, opens the result in one reused tab
 * and reports loading, success and errors next to the button. Visibility follows the save button,
 * so previews never need more rights than saving.
 */
export class PreviewAction {
    /** @param {{ api: object, target: () => object, payload: () => (object|FormData) }} source */
    constructor(button, status, source, save) {
        this.button = button; this.status = status; this.source = source; this.busy = false;
        if (!button) return;
        button.addEventListener('click', () => this.open());
        if (save) this.follow(save);
    }
    follow(save) {
        const sync = () => { this.button.hidden = save.hidden; this.button.disabled = save.disabled || this.busy; };
        sync();
        if (globalThis.MutationObserver) new MutationObserver(sync).observe(save, { attributes: true, attributeFilter: ['hidden', 'disabled'] });
    }
    report(text, failed = false) {
        if (!this.status) return;
        this.status.hidden = text === '';
        this.status.textContent = text;
        this.status.setAttribute('role', failed ? 'alert' : 'status');
        this.status.classList?.toggle('field-error', failed);
    }
    async open() {
        if (this.busy) return;
        let body;
        try { body = previewBody(this.source.target(), this.source.payload()); } catch (error) { return this.report(message(error), true); }
        const tab = window.open('', tabName);
        if (!tab) return this.report('Der Browser hat den Vorschau-Tab blockiert. Bitte Pop-ups für die Verwaltung erlauben und erneut „Vorschau“ wählen.', true);
        tab.opener = null; waiting(tab);
        this.busy = true; this.button.setAttribute('aria-busy', 'true'); this.report('Vorschau wird vorbereitet …');
        try {
            const data = await this.source.api.request('/api/v1/admin/preview', body, {}, 30000);
            tab.location.href = data.url;
            this.report('Vorschau im Tab „Vorschau“ geöffnet. Nur du siehst diese ungespeicherten Änderungen.');
        } catch (error) {
            try { if (tab.location.href === 'about:blank') tab.close(); } catch { /* Already navigated or closed. */ }
            this.report(message(error), true);
        } finally { this.busy = false; this.button.removeAttribute('aria-busy'); }
    }
}

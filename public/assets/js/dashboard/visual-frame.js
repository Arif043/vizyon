import { fieldsOf } from './visual-fields.js';

/** The element naming the fields of a click target; pictures and videos may carry them on `<source>`. */
export function fieldOwner(target) {
    const owner = target?.closest?.('[data-vizyon-fields]');
    if (owner) return owner;
    return target?.closest?.('picture, video')?.querySelector('[data-vizyon-fields]') || null;
}

/**
 * The website inside the visual editor. Each state loads into a hidden same-origin iframe and replaces
 * the visible one only when ready, at the same scroll position, so live updates never flash.
 * Hover outlines a field and names it; a click picks it. Links and forms of the website stay inert.
 */
export class VisualFrame {
    /** @param {{ loaded(count: number): void, failed(message: string): void, pick(fields: object[]): void, label(fields: object[]): string, blocked(): void }} events */
    constructor(host, stylesheet, events) {
        this.host = host; this.stylesheet = stylesheet; this.events = events;
        this.visible = null; this.pending = null; this.hovered = null; this.selection = { section: '', path: '' };
    }
    load(url) {
        this.pending?.remove();
        const frame = document.createElement('iframe');
        frame.className = 'visual-frame'; frame.title = 'Website zum Bearbeiten'; frame.dataset.pending = '';
        frame.addEventListener('load', () => this.ready(frame), { once: true });
        frame.src = url; this.host.append(frame); this.pending = frame;
    }
    clear() {
        this.pending?.remove(); this.visible?.remove();
        this.pending = this.visible = this.hovered = null; this.selection = { section: '', path: '' };
    }
    document() {
        try { return this.visible?.contentDocument || null; } catch { return null; }
    }
    ready(frame) {
        if (frame !== this.pending) return;
        let doc = null;
        try { doc = frame.contentDocument; } catch { /* A browser error page is cross-origin. */ }
        if (!doc?.body) return this.fail(frame, 'Die Seite konnte nicht geladen werden. Bitte Verbindung prüfen und erneut versuchen.');
        if (doc.body.classList.contains('preview-unavailable')) return this.fail(frame, doc.querySelector('main p')?.textContent || 'Diese Seite ist nicht verfügbar.');
        this.prepare(doc);
        frame.contentWindow.scrollTo(0, this.visible?.contentWindow?.scrollY || 0);
        this.visible?.remove(); delete frame.dataset.pending;
        this.visible = frame; this.pending = null; this.hovered = null;
        this.highlight(this.selection);
        this.events.loaded(doc.querySelectorAll('[data-vizyon-fields]').length);
    }
    fail(frame, message) {
        frame.remove(); this.pending = null;
        this.events.failed(message);
    }
    prepare(doc) {
        const link = doc.createElement('link'); link.rel = 'stylesheet'; link.href = this.stylesheet; doc.head.append(link);
        const label = doc.createElement('div'); label.className = 'vizyon-visual-label'; label.setAttribute('aria-hidden', 'true');
        doc.body.append(label); doc.documentElement.setAttribute('data-vizyon-visual', '');
        doc.addEventListener('click', event => this.click(event), true);
        doc.addEventListener('submit', event => event.preventDefault(), true);
        doc.addEventListener('mouseover', event => this.hover(label, fieldOwner(event.target)));
        doc.documentElement.addEventListener('mouseleave', () => this.hover(label, null));
    }
    click(event) {
        const owner = fieldOwner(event.target);
        if (owner) {
            event.preventDefault(); event.stopPropagation();
            const fields = fieldsOf(owner); if (fields.length) this.events.pick(fields);
        } else if (event.target.closest?.('a[href]')) { event.preventDefault(); this.events.blocked(); }
    }
    hover(label, owner) {
        if (this.hovered === owner) return;
        this.hovered?.removeAttribute('data-vizyon-hover');
        this.hovered = owner;
        if (!owner) return label.removeAttribute('data-visible');
        owner.setAttribute('data-vizyon-hover', '');
        label.textContent = this.events.label(fieldsOf(owner)); label.setAttribute('data-visible', '');
        const rect = owner.getBoundingClientRect(); const view = owner.ownerDocument.defaultView;
        const top = Math.max(view.scrollY, rect.top + view.scrollY - label.offsetHeight);
        label.style.transform = `translate(${Math.max(0, rect.left + view.scrollX)}px, ${top}px)`;
    }
    /** Outlines the active section lightly and the picked field strongly. */
    highlight(selection) {
        this.selection = selection; const doc = this.document(); if (!doc) return;
        for (const element of doc.querySelectorAll('[data-vizyon-fields]')) {
            const fields = fieldsOf(element);
            element.toggleAttribute('data-vizyon-section', fields.some(field => field.section === selection.section));
            element.toggleAttribute('data-vizyon-selected', !!selection.path && fields.some(field => field.section === selection.section && field.path === selection.path));
        }
    }
    /** Scrolls the first element of a section into view. */
    reveal(section) {
        const doc = this.document(); if (!doc) return;
        const target = [...doc.querySelectorAll('[data-vizyon-fields]')].find(element => fieldsOf(element).some(field => field.section === section));
        target?.scrollIntoView({ block: 'center' });
    }
}

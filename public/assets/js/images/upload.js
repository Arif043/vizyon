import { editImage } from './editor.js';
import { imagePreview } from './preview.js';

/** Adapts shared editing to native file inputs, preserving every existing save pipeline. */
export class ImageUpload {
    constructor(input, button, status, source, canEdit, options = {}) {
        this.input = input; this.button = button; this.status = status; this.source = source; this.canEdit = canEdit;
        this.options = options; this.releasePreview = () => {};
        input.addEventListener('change', () => this.refresh());
        button.addEventListener('click', () => this.open());
        options.remove?.button.addEventListener('click', () => this.toggleRemoval()); this.refresh();
    }
    /**
     * One context-dependent control instead of a permanent checkbox: discards a new selection,
     * marks the saved image for removal on save, or undoes that mark. The checkbox stays the state.
     */
    toggleRemoval() {
        const { checkbox } = this.options.remove;
        if (!this.canEdit()) return;
        if (this.input.files?.[0]) { this.input.value = ''; this.input.dispatchEvent(new Event('change', { bubbles: true })); return; }
        checkbox.checked = !checkbox.checked;
        checkbox.dispatchEvent(new Event('change', { bubbles: true }));
    }
    removal(file) {
        const control = this.options.remove; if (!control) return;
        const pending = control.checkbox.checked && !file;
        control.button.hidden = !file && !control.stored();
        control.button.disabled = !this.canEdit();
        const noun = this.options.noun ?? 'Bild';
        control.button.textContent = file ? 'Auswahl verwerfen' : pending ? 'Entfernen rückgängig' : `${noun} entfernen`;
        if (!pending) return;
        this.status.textContent = `Das gespeicherte ${noun} wird beim Speichern entfernt.`;
        if (this.options.empty) this.options.empty.hidden = true;
    }
    refresh() {
        const file = this.input.files?.[0]; const saved = this.source();
        this.status.setAttribute('role', 'status');
        this.button.hidden = !file && !saved; this.button.disabled = !this.canEdit();
        const noun = this.options.noun ?? 'Bild';
        this.status.textContent = file ? `Ausgewählt: ${file.name} · Übernahme erst beim Speichern.`
            : !this.options.label ? '' : saved ? `Gespeichertes ${noun} vorhanden.` : this.options.empty ? '' : `Noch kein ${noun} ausgewählt.`;
        if (this.options.label) this.options.label.textContent = file || saved ? `${noun} ersetzen` : `${noun} auswählen`;
        if (this.options.empty) this.options.empty.hidden = Boolean(file || saved);
        if (this.options.current) this.options.current.hidden = !saved || Boolean(file);
        this.removal(file);
        this.preview(file instanceof Blob ? file : file ? null : saved);
    }
    preview(source) {
        if (!this.options.preview || source === this.previewSource) return;
        this.releasePreview(); this.previewSource = source;
        this.options.preview.replaceChildren(); this.options.preview.hidden = !source;
        this.releasePreview = imagePreview(this.options.preview, source);
    }
    async open() {
        if (!this.canEdit()) return;
        const source = this.input.files?.[0] || this.source(); if (!source) return;
        try {
            const file = await editImage(source);
            if (!file || !this.input.isConnected || !this.canEdit()) return;
            const transfer = new DataTransfer(); transfer.items.add(file); this.input.files = transfer.files;
            this.input.dispatchEvent(new Event('change', { bubbles: true }));
            this.input.dispatchEvent(new Event('input', { bubbles: true })); this.refresh();
        } catch (error) { this.status.textContent = error.message; this.status.setAttribute('role', 'alert'); }
    }
}

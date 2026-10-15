import { editImage } from './editor.js';

/** Adapts shared editing to native file inputs, preserving every existing save pipeline. */
export class ImageUpload {
    constructor(input, button, status, source, canEdit) {
        this.input = input; this.button = button; this.status = status; this.source = source; this.canEdit = canEdit;
        input.addEventListener('change', () => this.refresh());
        button.addEventListener('click', () => this.open()); this.refresh();
    }
    refresh() {
        const file = this.input.files?.[0];
        this.status.setAttribute('role', 'status');
        this.button.hidden = !file && !this.source(); this.button.disabled = !this.canEdit();
        this.status.textContent = file ? `Ausgewählt: ${file.name} · Übernahme erst beim Speichern.` : '';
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

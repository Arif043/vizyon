import { boundRect, centerRect, dragRect, keyboardRect } from './crop-geometry.js';

/** Draws an accessible crop selection into the preview, without absolute inline positioning. */
export class ImageCrop {
    constructor(editor) {
        this.editor = editor; this.get = editor.get; this.canvas = this.get('canvas');
        this.get('crop-toggle').addEventListener('click', () => this.toggle());
        this.get('crop-center').addEventListener('click', () => this.center());
        this.get('crop-ratio').addEventListener('change', () => this.center());
        this.get('crop-apply').addEventListener('click', () => this.apply());
        this.get('crop-confirm').addEventListener('click', () => this.apply());
        this.get('crop-cancel').addEventListener('click', () => this.toggle());
        this.canvas.addEventListener('pointerdown', event => this.start(event));
        this.canvas.addEventListener('pointermove', event => this.move(event));
        this.canvas.addEventListener('pointerup', event => this.end(event));
        this.canvas.addEventListener('pointercancel', () => { this.anchor = null; });
        this.canvas.addEventListener('keydown', event => this.key(event));
    }
    ratio() { return Number(this.get('crop-ratio').value) || 0; }
    reset() { this.active = false; this.rect = null; this.anchor = null; this.get('crop-ratio').value = 'free'; this.get('crop-status').textContent = ''; this.access(); }
    update(width, height) {
        this.base ??= document.createElement('canvas'); this.base.width = this.canvas.width; this.base.height = this.canvas.height;
        this.base.getContext('2d').drawImage(this.canvas, 0, 0);
        if (this.width !== width || this.height !== height) { this.rect = null; this.active = false; }
        this.width = width; this.height = height; this.rect ??= centerRect(width, height, this.ratio()); this.draw(); this.access();
    }
    toggle() { if (!this.editor.ready || this.editor.busy) return; this.active = !this.active; this.draw(); this.editor.access(); if (this.active) this.show(); }
    center() { if (!this.editor.ready || this.editor.busy) return; this.rect = centerRect(this.width, this.height, this.ratio()); this.active = true; this.draw(); this.editor.access(); this.show(); }
    show() { this.canvas.focus(); this.canvas.scrollIntoView?.({ block: 'nearest' }); }
    point(event) {
        const box = this.canvas.getBoundingClientRect();
        return { x: Math.max(0, Math.min(this.width - 1, (event.clientX - box.left) / box.width * this.width)), y: Math.max(0, Math.min(this.height - 1, (event.clientY - box.top) / box.height * this.height)) };
    }
    start(event) {
        if (!this.active || this.anchor || this.editor.busy || event.button !== 0 || event.isPrimary === false) return;
        event.preventDefault(); this.pointerId = event.pointerId; this.anchor = this.point(event); this.moved = false; this.canvas.setPointerCapture(event.pointerId); this.canvas.focus();
    }
    move(event) {
        if (!this.anchor || this.editor.busy || event.pointerId !== this.pointerId) return;
        const point = this.point(event); this.moved = true; this.rect = dragRect(this.anchor, point, this.width, this.height, this.ratio()); this.draw();
    }
    end(event) {
        if (!this.anchor || event.pointerId !== this.pointerId) return;
        if (!this.moved) { const point = this.point(event); this.rect = boundRect({ ...this.rect, x: point.x - this.rect.width / 2, y: point.y - this.rect.height / 2 }, this.width, this.height); }
        this.anchor = null; if (this.canvas.hasPointerCapture(event.pointerId)) this.canvas.releasePointerCapture(event.pointerId); this.draw();
    }
    key(event) {
        const directions = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
        if (!this.active || this.editor.busy || !directions[event.key]) return;
        event.preventDefault(); const [dx, dy] = directions[event.key]; const step = Math.max(1, Math.round(Math.max(this.width, this.height) / 100));
        this.rect = keyboardRect(this.rect, dx * step, dy * step, this.width, this.height, event.shiftKey, this.ratio()); this.draw();
    }
    draw() {
        if (!this.base) return;
        const context = this.canvas.getContext('2d'); context.clearRect(0, 0, this.canvas.width, this.canvas.height); context.drawImage(this.base, 0, 0);
        if (!this.active || !this.rect) return;
        const scale = this.canvas.width / this.width; const { x, y, width, height } = this.rect;
        this.overlay(context, x * scale, y * scale, width * scale, height * scale);
        for (const [key, value] of Object.entries(this.rect)) this.get({ width: 'crop-width', height: 'crop-height' }[key] || key).value = value;
        this.get('crop-status').textContent = `Ausschnitt: ${width} × ${height} Pixel · ${x} von links, ${y} von oben.`;
    }
    overlay(context, x, y, width, height) {
        const style = getComputedStyle(this.editor.root); context.fillStyle = style.getPropertyValue('--color-overlay');
        context.fillRect(0, 0, this.canvas.width, this.canvas.height); context.drawImage(this.base, x, y, width, height, x, y, width, height);
        context.strokeStyle = style.getPropertyValue('--color-on-primary'); context.lineWidth = parseFloat(style.getPropertyValue('--focus-width')) || 3; context.strokeRect(x, y, width, height);
        context.lineWidth = parseFloat(style.getPropertyValue('--border-width')) || 1; context.beginPath();
        for (const part of [1 / 3, 2 / 3]) { context.moveTo(x + width * part, y); context.lineTo(x + width * part, y + height); context.moveTo(x, y + height * part); context.lineTo(x + width, y + height * part); }
        context.stroke();
    }
    access() {
        this.get('crop-toggle').setAttribute('aria-pressed', String(Boolean(this.active)));
        this.get('crop-apply').disabled = !this.active || this.editor.busy || !this.editor.ready;
        this.get('crop-apply').hidden = !this.active;
        if (!this.active) this.get('crop-status').textContent = '';
        for (const name of ['crop-confirm', 'crop-cancel']) { this.get(name).hidden = !this.active; this.get(name).disabled = this.editor.busy; }
        this.get('compare').hidden = Boolean(this.active);
        this.canvas.tabIndex = this.active ? 0 : -1;
        if (this.active) this.canvas.setAttribute('data-cropping', ''); else this.canvas.removeAttribute('data-cropping');
    }
    async apply() {
        if (!this.active || this.editor.busy) return;
        const result = await this.editor.action({ type: 'crop', ...this.rect });
        if (result) { this.active = false; this.anchor = null; this.draw(); this.access(); this.get('crop-toggle').focus(); }
    }
    clear() { this.reset(); if (this.base) this.base.width = this.base.height = 1; }
}

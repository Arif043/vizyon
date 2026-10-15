import { defaultLook, presets, adjustments } from './presets.js';

/** Owns progressive controls and coalesces slider input so only the latest intent is rendered. */
export class ImageTools {
    constructor(editor) {
        this.editor = editor; this.get = editor.get;
        for (const button of editor.root.querySelectorAll('[data-image-tab]')) {
            button.addEventListener('click', () => this.tab(button.dataset.imageTab));
            button.addEventListener('keydown', event => this.tabKey(event, button));
        }
        for (const button of editor.root.querySelectorAll('[data-image-preset]')) button.addEventListener('click', () => { this.look.preset = button.dataset.imagePreset; this.schedule(); });
        for (const button of editor.root.querySelectorAll('[data-image-adjust]')) button.addEventListener('click', () => this.adjust(button.dataset.imageAdjust));
        for (const range of editor.root.querySelectorAll('[data-image-range]')) range.addEventListener('input', () => { this.look[range.dataset.imageRange] = Number(range.value); this.schedule(); });
        this.get('clear-look').addEventListener('click', () => { this.look = defaultLook(); this.schedule(); });
        this.get('compare').addEventListener('click', () => this.compare());
    }
    reset() {
        clearTimeout(this.timer); this.timer = null; this.pending = null; this.look = defaultLook(); this.comparing = false;
        this.render(); this.tab('filters'); this.adjust('brightness');
        for (const region of this.editor.root.querySelectorAll('.image-editor-workspace, .image-editor-panel, .image-editor-presets, .image-editor-adjust-choice')) region.scrollTop = region.scrollLeft = 0;
        for (const details of this.editor.root.querySelectorAll('details')) details.open = false;
    }
    adjust(key) {
        for (const button of this.editor.root.querySelectorAll('[data-image-adjust]')) {
            const active = button.dataset.imageAdjust === key; button.setAttribute('aria-pressed', String(active)); this.get(`adjust-${button.dataset.imageAdjust}`).hidden = !active;
        }
    }
    tab(key) {
        for (const button of this.editor.root.querySelectorAll('[data-image-tab]')) {
            const active = button.dataset.imageTab === key; button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
            this.get(`panel-${button.dataset.imageTab}`).hidden = !active;
        }
        if (key !== 'format' && this.editor.crop?.active) { this.editor.crop.active = false; this.editor.crop.draw(); this.editor.access(); }
    }
    tabKey(event, button) {
        const keys = ['filters', 'adjust', 'format']; let index = keys.indexOf(button.dataset.imageTab);
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault(); index = event.key === 'Home' ? 0 : event.key === 'End' ? 2 : (index + (event.key === 'ArrowRight' ? 1 : 2)) % 3;
        this.tab(keys[index]); this.get(`tab-${keys[index]}`).focus();
    }
    schedule() {
        this.comparing = false; this.render(); this.pending = { ...this.look }; clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.timer = null; this.flush(); }, 120); this.editor.access();
    }
    async flush() {
        if (!this.pending || this.timer || this.editor.busy || !this.editor.ready || !this.editor.resolve) return;
        const look = this.pending; this.pending = null;
        await this.editor.run(() => this.editor.worker.request('look', { look }), true, true);
    }
    render() {
        for (const button of this.editor.root.querySelectorAll('[data-image-preset]')) button.setAttribute('aria-pressed', String(button.dataset.imagePreset === this.look.preset));
        for (const key of ['intensity', ...Object.keys(adjustments)]) {
            this.get(key).value = this.look[key]; this.get(`${key}-value`).textContent = key === 'intensity' ? `${this.look[key]} %` : String(this.look[key]);
        }
        this.get('intensity').disabled = this.look.preset === 'none';
        this.get('compare').setAttribute('aria-pressed', String(this.comparing));
        this.get('compare').setAttribute('aria-label', this.comparing ? 'Bearbeitung anzeigen' : 'Ohne Effekte vergleichen');
        this.get('compare').title = this.comparing ? 'Bearbeitung anzeigen' : 'Vergleichen';
        this.get('filter-name').textContent = presets[this.look.preset];
    }
    preview(data) {
        if (!this.pending && !this.timer && data.look) { this.look = data.look; this.comparing = data.compare; this.render(); }
        for (const sample of data.presets || []) {
            try {
                const canvas = this.editor.root.querySelector(`[data-image-preset="${sample.key}"] canvas`);
                canvas.width = sample.preview.width; canvas.height = sample.preview.height; canvas.getContext('2d').drawImage(sample.preview, 0, 0);
            } finally { sample.preview.close(); }
        }
    }
    async compare() {
        if (this.editor.busy || this.pending || this.timer || !this.editor.ready) return;
        await this.editor.run(() => this.editor.worker.request('compare', { compare: !this.comparing }));
    }
    access() {
        this.get('format-fields').disabled = this.editor.busy;
        this.get('compare').disabled = this.editor.busy || !this.editor.ready || Boolean(this.pending || this.timer);
        this.get('reset').disabled = this.editor.busy || !this.editor.ready || Boolean(this.pending || this.timer);
        this.get('apply').disabled ||= Boolean(this.pending || this.timer || this.comparing || this.editor.crop?.active);
        this.editor.crop?.access();
    }
    clear() {
        clearTimeout(this.timer); this.timer = null; this.pending = null;
        for (const canvas of this.editor.root.querySelectorAll('[data-image-preset] canvas')) canvas.width = canvas.height = 1;
    }
}

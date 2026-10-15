import { ImageWorker, disposeImages } from './worker-client.js';
import { ImageCrop } from './crop.js';
import { ImageTools } from './tools.js';

let activeEditor;

/** Opens the shared dialog; cancelling never mutates upload fields or saved files. */
export function editImage(source) {
    const root = document.getElementById('image-editor');
    if (!root) return Promise.reject(new Error('Der Bildeditor ist nicht verfügbar. Bitte die Seite neu laden.'));
    if (!activeEditor || activeEditor.root !== root) activeEditor = new ImageEditor(root);
    return activeEditor.open(source);
}

export class ImageEditor {
    constructor(root, worker = new ImageWorker()) {
        this.root = root; this.worker = worker; this.generation = 0;
        this.get = name => root.querySelector(`#image-editor-${name}`);
        this.get('close').addEventListener('click', () => this.cancel());
        root.addEventListener('cancel', event => { event.preventDefault(); this.cancel(); });
        root.addEventListener('close', () => { if (this.resolve && !root.open) this.cancel(); });
        root.closest('[data-dashboard]')?.addEventListener('pageleave', () => this.cancel(), { once: true });
        this.navigation = () => { if (this.resolve) this.cancel(); };
        this.unload = event => { if (this.changed) { event.preventDefault(); event.returnValue = ''; } };
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('reset').addEventListener('click', async () => { const data = await this.run(() => this.worker.request('reset')); if (data) { this.crop.reset(); this.crop.draw(); this.access(); } });
        this.get('apply').addEventListener('click', () => this.export());
        for (const button of root.querySelectorAll('[data-image-action]')) button.addEventListener('click', () => this.action({ type: button.dataset.imageAction }));
        this.get('resize').addEventListener('submit', event => { event.preventDefault(); this.action({ type: 'resize', width: Number(this.get('width').value), height: Number(this.get('height').value) }); });
        this.get('crop').addEventListener('submit', event => { event.preventDefault(); this.action({ type: 'crop', x: Number(this.get('x').value), y: Number(this.get('y').value), width: Number(this.get('crop-width').value), height: Number(this.get('crop-height').value) }); });
        for (const name of ['width', 'height']) this.get(name).addEventListener('input', () => this.ratio(name));
        this.crop = new ImageCrop(this); this.tools = new ImageTools(this);
    }
    open(source) {
        if (this.resolve) return Promise.reject(new Error('Bitte die aktuelle Bildbearbeitung zuerst abschließen.'));
        this.source = source; this.file = null; this.ready = false; this.changed = false; this.trigger = document.activeElement;
        this.tools.reset(); this.crop.reset();
        window.addEventListener('hashchange', this.navigation);
        window.addEventListener('beforeunload', this.unload);
        this.get('canvas').width = this.get('canvas').height = 1;
        this.get('empty').hidden = this.get('preview').hidden = this.get('error').hidden = true;
        this.get('error-message').textContent = '';
        this.get('status').textContent = ''; this.get('ratio').checked = true; this.root.showModal(); this.get('close').focus();
        const result = new Promise(resolve => { this.resolve = resolve; }); this.load(); return result;
    }
    async load() {
        const generation = this.generation;
        await this.run(async () => {
            const file = this.file || await this.sourceFile(this.source);
            if (generation !== this.generation) throw new Error('Bildbearbeitung abgebrochen.');
            this.file = file;
            return this.worker.request('load', { file: this.file });
        });
    }
    async sourceFile(source) {
        if (source instanceof Blob) return source;
        const url = new URL(source, location.href);
        if (url.origin !== location.origin) throw new Error('Nur Bilder aus dieser Website können geladen werden.');
        this.fetchController = new AbortController();
        const controller = this.fetchController; const timer = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(url, { credentials: 'same-origin', signal: controller.signal, cache: 'no-store' });
            if (!response.ok) throw new Error('Das gespeicherte Bild konnte nicht geladen werden.');
            if (Number(response.headers.get('Content-Length')) > 20 * 1024 * 1024) throw new Error('Das Bild ist größer als 20 MB.');
            return await response.blob();
        } finally { clearTimeout(timer); }
    }
    ratio(name) {
        if (!this.get('ratio').checked || !this.width || !this.height) return;
        const value = Number(this.get(name).value);
        if (value > 0) this.get(name === 'width' ? 'height' : 'width').value = Math.max(1, Math.round(name === 'width' ? value * this.height / this.width : value * this.width / this.height));
    }
    action(action) { return this.run(() => this.worker.request('edit', { action }), true); }
    async run(operation, changed = false, interactive = false) {
        if (this.busy || !this.resolve) return;
        const generation = this.generation; this.busy = true; this.interactive = interactive; this.access();
        this.get('loading').hidden = false; this.get('error').hidden = true; this.root.setAttribute('aria-busy', 'true');
        this.retry = () => this.worker.worker ? this.run(operation, changed, interactive) : this.load();
        try {
            const data = await operation();
            if (generation !== this.generation) { disposeImages(data); return; }
            if (data.preview) this.preview(data);
            if (changed) this.changed = true;
            return data;
        } catch (error) {
            if (generation !== this.generation) return;
            this.error(error);
        } finally {
            if (generation === this.generation) { this.busy = false; this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.access(); this.tools.flush(); }
        }
    }
    error(error) {
        if (!this.worker.worker) this.ready = false;
        this.get('error-message').textContent = error.message || 'Das Bild konnte nicht bearbeitet werden.';
        this.get('error').hidden = false; this.get('error').focus();
        if (!this.ready) this.get('empty').hidden = false;
    }
    preview(data) {
        const canvas = this.get('canvas'); canvas.width = data.preview.width; canvas.height = data.preview.height;
        try { canvas.getContext('2d').drawImage(data.preview, 0, 0); }
        finally { data.preview.close(); }
        this.ready = true; this.width = data.width; this.height = data.height;
        this.get('width').value = this.get('crop-width').value = data.width;
        this.get('height').value = this.get('crop-height').value = data.height;
        this.get('x').value = this.get('y').value = 0;
        this.get('status').textContent = `${data.width} × ${data.height} Pixel${data.compare ? ' · Ohne Effekte' : ' · Vorschau'}`;
        this.get('empty').hidden = true; this.get('preview').hidden = false;
        this.crop.update(data.width, data.height); this.tools.preview(data);
    }
    async export() {
        if (this.busy || !this.ready || this.tools.pending || this.tools.timer || this.tools.comparing || this.crop.active) return;
        const data = await this.run(() => this.worker.request('export'));
        if (!data?.blob || !this.resolve) {
            this.retry = () => this.worker.worker && this.ready ? this.export() : this.load(); return;
        }
        const name = (this.file.name || 'bild').replace(/\.[^.]+$/, '').slice(0, 100) + '-bearbeitet.png';
        this.finish(new File([data.blob], name, { type: 'image/png' }));
    }
    access() {
        this.get('controls').disabled = (this.busy && !this.interactive) || !this.ready;
        this.get('apply').disabled = this.busy || !this.ready; this.get('retry').disabled = this.busy; this.tools?.access();
    }
    cancel() { this.finish(null); }
    finish(result) {
        ++this.generation; this.fetchController?.abort(); this.worker.stop(); this.busy = false; this.ready = false;
        this.tools.clear(); this.crop.clear();
        window.removeEventListener('hashchange', this.navigation);
        window.removeEventListener('beforeunload', this.unload); this.changed = false;
        const resolve = this.resolve; this.resolve = null; this.root.close(); this.file = this.source = null;
        this.get('canvas').width = this.get('canvas').height = 1;
        this.trigger?.isConnected && this.trigger.focus(); resolve?.(result);
    }
}

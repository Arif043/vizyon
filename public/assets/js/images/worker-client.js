export function disposeImages(data) { data?.preview?.close(); for (const sample of data?.presets || []) sample.preview?.close(); }

/** Owns a lazy, cancellable Jimp worker with bounded waits and correlated messages. */
export class ImageWorker {
    constructor(create = () => new Worker(new URL('../../vendor/jimp/editor-worker.js', import.meta.url), { type: 'module' })) {
        this.create = create; this.sequence = 0;
    }
    async request(type, values = {}) {
        if (this.pending) throw new Error('Bitte die laufende Bildbearbeitung abwarten.');
        if (!this.worker) {
            try { this.worker = this.create(); }
            catch { throw new Error('Die lokale Bildbearbeitung ist in diesem Browser nicht verfügbar. Das Bild kann weiterhin unverändert hochgeladen werden.'); }
            const worker = this.worker;
            this.worker.addEventListener('message', event => this.receive(event.data));
            this.worker.addEventListener('error', event => { event.preventDefault(); if (worker === this.worker) this.stop(new Error('Die Bildbearbeitung konnte nicht gestartet werden. Bitte erneut laden.')); });
        }
        const id = ++this.sequence;
        return new Promise((resolve, reject) => {
            const timeout = setTimeout(() => this.stop(new Error('Die Bildbearbeitung dauert zu lange. Bitte das Bild erneut laden.')), 30000);
            this.pending = { id, resolve, reject, timeout };
            try { this.worker.postMessage({ id, type, ...values }); }
            catch { this.stop(new Error('Das Bild konnte nicht an die Bildbearbeitung übergeben werden. Bitte erneut laden.')); }
        });
    }
    receive(data) {
        if (!this.pending || this.pending.id !== data.id) { disposeImages(data); return; }
        const pending = this.pending; this.pending = null; clearTimeout(pending.timeout);
        data.error ? pending.reject(new Error(data.error)) : pending.resolve(data);
    }
    stop(error = new Error('Bildbearbeitung abgebrochen.')) {
        this.worker?.terminate(); this.worker = null;
        if (this.pending) { clearTimeout(this.pending.timeout); this.pending.reject(error); this.pending = null; }
    }
}

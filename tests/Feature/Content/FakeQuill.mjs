/** Minimal document API double; real Quill receives a separate DOM integration test. */
export class FakeQuill {
    static import(name) { return name === 'blots/block/embed' ? class { static create() { return document.createElement('figure'); } } : {}; }
    static register(blot) { FakeQuill.registered = blot; }
    constructor(host, options) {
        this.root = document.createElement('div'); host.append(this.root); this.options = options;
        this.handlers = {}; this.document = { ops: [{ insert: '\n' }] };
        this.history = { clear: () => { this.historyClears = (this.historyClears || 0) + 1; } };
    }
    on(name, callback) { this.handlers[name] = callback; }
    setContents(delta) { this.document = structuredClone(delta); }
    setText(text) { this.setContents({ ops: [{ insert: text.endsWith('\n') ? text : text + '\n' }] }); }
    getText() { return this.document.ops.map(op => op.insert).filter(insert => typeof insert === 'string').join(''); }
    getContents() { return structuredClone(this.document); }
    getSelection() { return this.selection || { index: 0, length: 0 }; }
    setSelection(index, length) { this.selection = { index, length }; }
    enable(value) { this.enabled = value; }
    format(name, value, source) { this.lastFormat = { name, value, source }; }
    userContents(delta) { this.setContents(delta); this.handlers['text-change']?.({}, {}, 'user'); }
}

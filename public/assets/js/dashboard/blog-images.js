import { registerFigure } from './blog-figure.js';
import { editImage } from '../images/editor.js';

export const imageTypes = ['image/png', 'image/jpeg', 'image/webp'];
const MAX_BYTES = 20 * 1024 * 1024, LIMIT = 30;

/**
 * Images inside the post body: insertion (toolbar, "+" on an empty line, drag and drop, paste),
 * the panel for caption, alt text and width, and the save payload. New files stay in the browser
 * until saving, shown through blob: URLs; the server stores them like any other upload.
 */
export class BlogImages {
    constructor(rich) {
        this.rich = rich; this.files = new Map(); this.urls = new Map(); this.saved = new Map(); this.next = 0;
        this.get = name => rich.browser.get(`blog-image-${name}`);
        this.picker = rich.browser.get('blog-image-file'); this.plus = rich.browser.get('blog-insert-image');
        this.picker.addEventListener('change', () => { this.insert(this.range, [...this.picker.files]); this.picker.value = ''; });
        this.plus.addEventListener('mousedown', event => event.preventDefault());
        this.plus.addEventListener('click', () => this.pick());
        for (const name of ['caption', 'alt']) this.get(name).addEventListener('change', () => this.update({ [name]: this.get(name).value.trim() }));
        for (const radio of rich.browser.root.querySelectorAll('input[name="content-blog-image-size"]')) radio.addEventListener('change', () => this.update({ size: radio.value }));
        this.get('edit').addEventListener('click', () => this.edit());
        this.get('remove').addEventListener('click', () => this.remove());
        this.get('done').addEventListener('click', () => this.close(true));
    }
    /** Registers the block before the editor exists; returns the uploader options for Quill. */
    register(Quill) {
        this.Figure = registerFigure(Quill, value => this.source(value));
        return { mimetypes: imageTypes, handler: (range, files) => this.insert(range, [...files]) };
    }
    attach(quill) {
        this.quill = quill;
        quill.root.addEventListener('click', event => { const node = event.target.closest?.('figure.blog-figure'); if (node) this.open(node); });
        quill.root.addEventListener('keydown', event => {
            const node = event.target.closest?.('figure.blog-figure');
            if (node && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); this.open(node); }
        });
        quill.on('editor-change', () => this.offer());
        // Images load after insertion and push the empty line down; keep "+" beside it.
        if (globalThis.ResizeObserver) new ResizeObserver(() => this.offer()).observe(quill.root);
    }
    /** Saved media of the open post, so blocks can show their images. */
    load(media = [], basePath = '') {
        this.reset();
        for (const item of media) if (item.url) this.saved.set(item.id, item.url.startsWith('/media/') ? basePath + item.url : item.url);
    }
    source(value) {
        if (value.pending && this.files.has(value.pending)) {
            if (!this.urls.has(value.pending)) this.urls.set(value.pending, URL.createObjectURL(this.files.get(value.pending)));
            return this.urls.get(value.pending);
        }
        return this.saved.get(value.mediaId) || '';
    }
    count() { return this.quill.getContents().ops.filter(op => op.insert?.figure).length; }
    pick() {
        if (!this.rich.editable) return;
        this.range = this.quill.getSelection(true); this.picker.click();
    }
    insert(range, files) {
        if (!this.rich.editable || !files.length) return;
        const problem = files.find(file => !imageTypes.includes(file.type)) ? 'Bitte nur PNG-, JPEG- oder WebP-Bilder einfügen.'
            : files.find(file => file.size > MAX_BYTES) ? 'Ein Bild darf maximal 20 MB groß sein.'
            : this.count() + files.length > LIMIT ? `Maximal ${LIMIT} Bilder pro Beitrag.` : '';
        if (problem) { this.rich.browser.error(Object.assign(new Error(problem), { status: 422, fields: { body: problem } })); return; }
        let index = (range || this.quill.getSelection(true))?.index ?? this.quill.getLength() - 1;
        for (const file of files) index = this.place(index, this.keep(file));
        this.quill.setSelection(index, 0, 'user');
    }
    /** Inserts one block; the next goes right behind it, without an empty line between them. */
    place(index, pending) {
        this.quill.insertEmbed(index, 'figure', { pending, size: 'text' }, 'user');
        const node = [...this.quill.root.querySelectorAll('figure.blog-figure')].find(item => this.Figure.value(item).pending === pending);
        return node ? this.quill.getIndex(this.quill.constructor.find(node)) + 1 : index + 1;
    }
    keep(file) { const key = `p${this.next++}`; this.files.set(key, file); return key; }
    /** Shows "+" beside an empty line, where Medium offers to add media. */
    offer() {
        const range = this.quill.getSelection(), line = range && this.quill.getLine(range.index)[0];
        const empty = this.rich.editable && range?.length === 0 && line?.statics.blotName === 'block' && line.length() === 1;
        this.plus.hidden = !empty;
        if (empty) this.plus.style.setProperty('--insert-top', `${this.quill.getBounds(range.index).top}px`);
    }
    open(node) {
        if (!this.rich.editable) return;
        const value = this.Figure.value(node); this.node = node;
        this.get('caption').value = value.caption || ''; this.get('alt').value = value.alt || '';
        for (const radio of this.rich.browser.root.querySelectorAll('input[name="content-blog-image-size"]')) radio.checked = radio.value === (value.size || 'text');
        for (const figure of this.quill.root.querySelectorAll('figure.blog-figure')) figure.classList.toggle('blog-figure-selected', figure === node);
        this.get('panel').hidden = false; this.get('caption').focus();
    }
    close(focus = false) {
        const node = this.node; this.node = null; this.get('panel').hidden = true;
        for (const figure of this.quill?.root.querySelectorAll('figure.blog-figure') || []) figure.classList.remove('blog-figure-selected');
        if (focus && node?.isConnected) node.focus();
    }
    index() { const blot = this.node && this.quill.constructor.find(this.node); return blot ? this.quill.getIndex(blot) : -1; }
    update(change) {
        const index = this.index(); if (index < 0) return;
        const Delta = this.quill.constructor.import('delta');
        this.quill.updateContents(new Delta().retain(index).delete(1).insert({ figure: { ...this.Figure.value(this.node), ...change } }), 'user');
        this.node = this.quill.getLine(index)[0].domNode; this.node.classList.add('blog-figure-selected');
    }
    remove() {
        const index = this.index(); if (index < 0) return;
        this.quill.deleteText(index, 1, 'user'); this.close(); this.quill.setSelection(index, 0, 'user');
    }
    async edit() {
        const value = this.node && this.Figure.value(this.node); if (!value) return;
        const file = await editImage(value.pending ? this.files.get(value.pending) : this.source(value));
        if (file) this.update({ pending: this.keep(file), mediaId: undefined, width: undefined, height: undefined });
    }
    /** Body ops for saving: pending files become f<n> uploads after the element form's own files. */
    payload(ops, offset) {
        const files = [];
        const encoded = ops.map(op => {
            const { pending, ...value } = op.insert?.figure || {};
            if (!pending) return op;
            files.push(this.files.get(pending));
            return { insert: { figure: { ...value, upload: `f${offset + files.length - 1}` } } };
        });
        return { ops: encoded, files };
    }
    reset() {
        for (const url of this.urls.values()) URL.revokeObjectURL(url);
        this.files.clear(); this.urls.clear(); this.saved.clear(); this.close();
    }
    access(editable) {
        this.plus.hidden = true;
        if (!editable) this.close();
    }
}

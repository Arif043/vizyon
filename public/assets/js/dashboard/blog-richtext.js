import { loadQuill } from './quill-loader.js';
import { linkError } from './element-core.js';
import { dialogs } from './action-dialog.js';

/** Owns Quill lifetime, accessible controls and typed document exchange. */
export class BlogRichText {
    constructor(browser, changed) {
        this.browser = browser; this.changed = changed;
        this.toolbar = browser.get('blog-toolbar'); this.host = browser.get('blog-editor');
        this.get = name => browser.get(`blog-${name}`);
    }
    async render(post, current) {
        const Quill = await loadQuill(this.browser.root.dataset.assetsPath);
        if (!current()) return;
        if (!this.quill) this.create(Quill);
        if (post.bodyDelta) this.quill.setContents(post.bodyDelta, 'silent');
        else this.quill.setText(post.body || '', 'silent');
        this.quill.history.clear(); this.feedback();
    }
    create(Quill) {
        const editor = this;
        this.icons(Quill);
        this.quill = new Quill(this.host, {
            formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list', 'blockquote', 'link'],
            placeholder: 'Schreibe deinen Beitrag …', readOnly: true,
            modules: { history: { userOnly: true }, toolbar: { container: this.toolbar,
                handlers: { link(value) { editor.link(value); } } } },
        });
        this.quill.root.id = 'content-blog-body';
        for (const [key, value] of Object.entries({ role: 'textbox', 'aria-multiline': 'true',
            'aria-labelledby': 'content-blog-body-label', 'aria-describedby': 'content-blog-body-help content-blog-body-error' })) this.quill.root.setAttribute(key, value);
        this.quill.on('text-change', (delta, old, source) => {
            this.feedback(); if (source === 'user' && this.editable) this.changed();
        });
        this.quill.on('editor-change', () => this.buttons());
    }
    payload() {
        if (!this.quill) throw new Error('Der Texteditor ist noch nicht verfügbar. Bitte erneut versuchen.');
        const body = this.quill.getText().slice(0, -1);
        if ([...body].length > 100000) throw Object.assign(new Error('Maximal 100.000 Zeichen im Beitragstext erlaubt.'), { status: 422, fields: { body: 'Bitte den Beitragstext kürzen.' } });
        return { body, bodyDelta: { ops: this.quill.getContents().ops } };
    }
    access(editable) {
        this.editable = editable;
        this.quill?.enable(editable);
        this.quill?.root.setAttribute('aria-readonly', String(!editable));
        for (const control of this.toolbar.querySelectorAll('button, select')) control.disabled = !editable;
    }
    feedback() {
        this.get('body-empty').hidden = this.quill.getText().trim() !== '';
        this.get('body-count').textContent = `${[...this.quill.getText().slice(0, -1)].length} von 100.000 Zeichen`;
        this.buttons();
    }
    buttons() {
        for (const button of this.toolbar.querySelectorAll('button:not(.ql-clean)')) {
            button.setAttribute('aria-pressed', String(button.classList.contains('ql-active')));
        }
    }
    field() { return this.quill?.root || this.host; }
    icons(Quill) {
        const icons = Quill.import('ui/icons');
        for (const button of this.toolbar.querySelectorAll('button')) {
            const name = [...button.classList].find(value => value.startsWith('ql-'))?.slice(3);
            const icon = typeof icons[name] === 'string' ? icons[name] : icons[name]?.[button.value];
            if (!icon) continue;
            const label = button.getAttribute('aria-label') || button.textContent;
            button.setAttribute('aria-label', label); button.setAttribute('title', label);
            button.innerHTML = icon;
            for (const svg of button.querySelectorAll('svg')) {
                svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false');
            }
        }
    }
    async link(value) {
        if (!this.editable) return;
        if (!value) { this.quill.format('link', false, 'user'); return; }
        const quill = this.quill; const range = quill.getSelection(); const generation = this.browser.generation;
        const url = await dialogs.prompt('Link-Adresse eingeben:', 'https://');
        if (url === null || !this.editable || quill !== this.quill || generation !== this.browser.generation) return;
        const message = linkError({}, url.trim());
        if (message) { this.browser.error(Object.assign(new Error(message), { status: 422, fields: { body: message } })); return; }
        if (range) quill.setSelection(range.index, range.length, 'silent');
        quill.format('link', url.trim() || false, 'user');
    }
}

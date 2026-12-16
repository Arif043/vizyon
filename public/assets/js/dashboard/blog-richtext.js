import { loadQuill } from './quill-loader.js';
import { linkError } from './element-core.js';
import { dialogs } from './action-dialog.js';
import { BlogImages } from './blog-images.js';

/** Owns Quill lifetime, accessible controls and typed document exchange. */
export class BlogRichText {
    constructor(browser, changed) {
        this.browser = browser; this.changed = changed;
        this.toolbar = browser.get('blog-toolbar'); this.host = browser.get('blog-editor');
        this.get = name => browser.get(`blog-${name}`);
        this.images = new BlogImages(this);
    }
    async render(post, current) {
        const Quill = await loadQuill(this.browser.root.dataset.assetsPath);
        if (!current()) return;
        if (!this.quill) this.create(Quill);
        this.images.load(post.media, this.browser.api.basePath || '');
        if (post.bodyDelta) this.quill.setContents(post.bodyDelta, 'silent');
        else this.quill.setText(post.body || '', 'silent');
        this.quill.history.clear(); this.feedback();
    }
    create(Quill) {
        const editor = this;
        this.icons(Quill); codeBlocks(Quill);
        const uploader = this.images.register(Quill);
        this.quill = new Quill(this.host, {
            formats: ['bold', 'italic', 'underline', 'strike', 'code', 'header', 'list', 'blockquote', 'code-block', 'link', 'figure'],
            placeholder: 'Schreibe deinen Beitrag …', readOnly: true,
            modules: { history: { userOnly: true }, uploader, toolbar: { container: this.toolbar,
                handlers: { link(value) { editor.link(value); }, figure() { editor.images.pick(); }, 'code-block'(value) { editor.codeBlock(value); } } } },
        });
        this.images.attach(this.quill);
        this.quill.root.id = 'content-blog-body';
        for (const [key, value] of Object.entries({ role: 'textbox', 'aria-multiline': 'true',
            'aria-labelledby': 'content-blog-body-label', 'aria-describedby': 'content-blog-body-help content-blog-body-error' })) this.quill.root.setAttribute(key, value);
        this.quill.on('text-change', (delta, old, source) => {
            this.feedback(); if (source === 'user' && this.editable) this.changed();
        });
        this.quill.on('editor-change', () => this.buttons());
    }
    /** Text, document and the body's new image files, numbered after `offset` existing uploads. */
    payload(offset = 0) {
        if (!this.quill) throw new Error('Der Texteditor ist noch nicht verfügbar. Bitte erneut versuchen.');
        const body = this.quill.getText().slice(0, -1);
        if ([...body].length > 100000) throw Object.assign(new Error('Maximal 100.000 Zeichen im Beitragstext erlaubt.'), { status: 422, fields: { body: 'Bitte den Beitragstext kürzen.' } });
        const { ops, files } = this.images.payload(this.quill.getContents().ops, offset);
        return { body, bodyDelta: { ops }, files };
    }
    access(editable) {
        this.editable = editable;
        this.quill?.enable(editable);
        this.quill?.root.setAttribute('aria-readonly', String(!editable));
        for (const control of this.toolbar.querySelectorAll('button, select')) control.disabled = !editable;
        this.images.access(editable);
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
            const found = [...button.classList].find(value => value.startsWith('ql-'))?.slice(3), name = found === 'figure' ? 'image' : found;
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
    /** A language chosen inside a code block applies to the whole block; elsewhere the selected lines become code. */
    codeBlock(value) {
        if (!this.editable) return;
        const range = this.quill.getSelection(true), [line] = this.quill.getLine(range.index);
        if (value && range.length === 0 && line?.statics.blotName === 'code-block') {
            this.quill.formatLine(this.quill.getIndex(line.parent), line.parent.length(), 'code-block', value, 'user');
            return;
        }
        this.quill.format('code-block', value || false, 'user');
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

/** Code blocks that keep their language in `data-language`; the value is the language name, `plain` for none. */
export function codeBlocks(Quill) {
    const CodeBlock = Quill.import('formats/code-block');
    if (typeof CodeBlock !== 'function' || CodeBlock.languages) return;
    class LanguageCodeBlock extends CodeBlock {
        static create(value) {
            const node = super.create(value);
            node.setAttribute('data-language', typeof value === 'string' ? value : 'plain');
            return node;
        }
        static formats(node) { return node.getAttribute('data-language') || 'plain'; }
        format(name, value) {
            if (name === this.statics.blotName && value) this.domNode.setAttribute('data-language', typeof value === 'string' ? value : 'plain');
            else super.format(name, value);
        }
    }
    class LanguageCodeBlockContainer extends CodeBlock.requiredContainer {}
    LanguageCodeBlockContainer.allowedChildren = [LanguageCodeBlock];
    LanguageCodeBlock.requiredContainer = LanguageCodeBlockContainer;
    LanguageCodeBlock.languages = true;
    Quill.register({ 'formats/code-block': LanguageCodeBlock, 'formats/code-block-container': LanguageCodeBlockContainer }, true);
}

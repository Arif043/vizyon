import { BlogRichText } from './blog-richtext.js';
import { ElementForm } from './element-form.js';

/** Uses the shared AJAX navigation, status region and unsaved-change protection. */
export class BlogEditor {
    constructor(browser) {
        this.browser = browser; this.offset = 0;
        this.richText = new BlogRichText(browser, () => { browser.dirty = true; browser.get('success').hidden = true; });
        this.elements = new ElementForm(browser.root, () => { browser.dirty = true; browser.get('success').hidden = true; }, 'content-blog-element');
        this.elements.basePath = browser.api.basePath;
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => { browser.dirty = true; browser.get('success').hidden = true; });
        this.get('delete').addEventListener('click', () => this.save(true));
        for (const [name, direction] of [['previous', -1], ['next', 1]]) this.get(name).addEventListener('click', () => {
            this.offset = Math.max(0, this.offset + direction * 50); browser.load(location.hash, true);
        });
    }
    get(name) { return this.browser.get(`blog-${name}`); }
    path(page, suffix = '') { return `/api/v1/admin/content/${page.key}/blog${suffix}?locale=${encodeURIComponent(page.locale)}`; }
    hash(page, post = '') { return `#content/${page.key}/blog${post ? '/posts/' + post : ''}`; }
    async load(page, id, current) {
        if (!page.blog) throw Object.assign(new Error('Für diese Seite ist kein Blog konfiguriert.'), { status: 404 });
        const scope = `${page.key}@${page.locale}`;
        if (this.scope !== scope) this.offset = 0;
        this.scope = scope;
        const data = id === 'new' ? { post: { id: null, version: 0, body: '' } }
            : await this.browser.api.request(this.path(page, id ? '/' + id : '') + (!id ? '&offset=' + this.offset : ''));
        if (!current()) return;
        this.page = page; this.post = data.post || null;
        this.browser.get('blog').hidden = false;
        this.get('heading').textContent = id ? id === 'new' ? 'Neuer Beitrag' : 'Beitrag bearbeiten' : page.blog.label;
        this.get('context').textContent = `${page.label} · Thema: ${page.blog.topic} · Inhaltssprache: ${page.locale}`;
        this.browser.get('page-back').textContent = page.label;
        this.browser.get('current').textContent = page.blog.label;
        this.get('readonly').hidden = page.canEdit;
        this.get('list').hidden = !!id; this.get('form').hidden = !id;
        this.get('back').href = this.hash(page); this.get('create').href = this.hash(page, 'new'); this.get('create').hidden = !page.canEdit;
        if (id) {
            this.get('custom').hidden = Object.keys(page.blog.elements || {}).length === 0;
            this.elements.render(page.blog.elements || {}, page.canEdit, this.post.elements, this.post.media || []);
            this.access(true); await this.richText.render(this.post, current);
            if (!current()) return;
        }
        else this.list(data);
        this.errors(); this.access(false); this.get('heading').focus();
    }
    list(data) {
        this.get('posts').replaceChildren();
        for (const post of data.posts) {
            const item = document.createElement('li'); const link = document.createElement('a');
            link.className = 'content-page-link'; link.href = this.hash(this.page, post.id); link.dataset.contentPage = this.page.key;
            link.textContent = post.title; item.append(link); this.get('posts').append(item);
        }
        this.get('empty').hidden = data.posts.length !== 0;
        this.get('empty').textContent = this.page.canEdit ? 'Noch keine Beiträge auf dieser Listenseite. Lege einen Beitrag an oder gehe zurück.' : 'Noch keine Beiträge auf dieser Listenseite. Ein Administrator oder Redakteur kann Beiträge anlegen.';
        this.get('count').textContent = `${data.total} Beiträge`;
        this.get('previous').hidden = this.offset === 0;
        this.get('next').hidden = this.offset + data.limit >= data.total;
    }
    access(busy) {
        this.get('fields').disabled = busy || !this.page?.canEdit;
        this.get('save').hidden = !this.page?.canEdit; this.get('save').disabled = busy;
        this.get('delete').hidden = !this.page?.canEdit || !this.post?.id; this.get('delete').disabled = busy;
        this.richText.access(!busy && !!this.page?.canEdit);
        this.elements.access(busy);
    }
    errors(fields = {}) {
        const summary = this.browser.get('element-errors'); summary.replaceChildren();
        this.elements.errors(Object.fromEntries(Object.entries(fields).filter(([path]) => path.startsWith('elements'))));
        for (const field of ['body']) {
            const input = field === 'body' ? this.richText.field() : this.get(field); const error = this.get(`${field}-error`); const message = fields[field];
            error.hidden = !message; error.textContent = message || '';
            if (message) {
                input.setAttribute('aria-invalid', 'true');
                const item = document.createElement('li'); const link = document.createElement('a');
                link.href = `#content-blog-${field}`; link.textContent = message;
                link.addEventListener('click', event => { event.preventDefault(); input.focus(); }); item.append(link); summary.append(item);
            } else input.removeAttribute('aria-invalid');
        }
    }
    async save(remove = false) {
        const browser = this.browser;
        if (browser.saving || !this.page?.canEdit || !this.post || (remove && !this.post.id)) return;
        if (remove && !window.confirm('Diesen Beitrag endgültig löschen?')) return;
        const payload = { version: this.post.version, schemaHash: this.page.schemaHash };
        let request = payload;
        if (!remove) {
            const fields = this.elements.validate();
            if (Object.keys(fields).length) { browser.error(Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { status: 422, fields })); return; }
            try {
                Object.assign(payload, this.richText.payload());
                request = this.elements.payload({ values: { version: this.post.version }, schemaHash: this.page.schemaHash });
                request.set('payload', JSON.stringify({ ...JSON.parse(request.get('payload')), ...payload }));
            } catch (error) { browser.error(error); return; }
        }
        const generation = browser.generation;
        this.errors();
        browser.saving = true; browser.begin(true); this.access(true); browser.retry = () => this.save(remove);
        let deleted = false;
        try {
            const data = await browser.api.request(this.path(this.page, this.post.id ? '/' + this.post.id + (remove ? '/delete' : '') : ''), request, {}, 300000);
            if (generation !== browser.generation) return;
            browser.dirty = false; browser.loaded = false;
            if (remove) deleted = true;
            else {
                this.post = data.post; this.page = { ...this.page, ...data }; browser.data = { ...browser.data, ...data };
                this.elements.render(this.page.blog.elements || {}, this.page.canEdit, this.post.elements, this.post.media || []);
                browser.hash = this.hash(this.page, this.post.id); history.replaceState(null, '', browser.hash);
                browser.get('success').hidden = false;
            }
        } catch (error) {
            if (generation === browser.generation) {
                if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
                browser.error(error);
            }
        } finally { browser.saving = false; if (generation === browser.generation) { browser.finish(); this.access(false); } }
        if (deleted) { history.replaceState(null, '', this.hash(this.page)); await browser.load(location.hash, true); }
    }
}

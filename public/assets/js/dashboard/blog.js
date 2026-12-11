import { BlogRichText } from './blog-richtext.js';
import { dialogs } from './action-dialog.js';
import { ElementForm } from './element-form.js';
import { CommentModeration } from './comment-moderation.js';
import { snackbar } from './snackbar.js';
import { PreviewAction } from './preview.js';

/** Uses the shared AJAX navigation, status region and unsaved-change protection. */
export class BlogEditor {
    constructor(browser) {
        this.browser = browser; this.offset = 0;
        this.comments = new CommentModeration(this);
        this.richText = new BlogRichText(browser, () => { browser.dirty = true; browser.get('success').hidden = true; });
        this.elements = new ElementForm(browser.root, () => { browser.dirty = true; browser.get('success').hidden = true; }, 'content-blog-element');
        this.elements.basePath = browser.api.basePath;
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        this.get('form').addEventListener('input', () => { browser.dirty = true; browser.get('success').hidden = true; });
        this.get('delete').addEventListener('click', () => this.save(true));
        this.get('publish').addEventListener('click', () => this.publication(true));
        this.get('unpublish').addEventListener('click', () => this.publication(false));
        this.preview = new PreviewAction(this.get('preview'), this.get('preview-status'), { api: browser.api, payload: () => this.request(),
            target: () => ({ kind: 'post', key: this.page.key, locale: this.page.locale, ...(this.post.id ? { id: this.post.id } : {}) }) }, this.get('save'));
        for (const [name, direction] of [['previous', -1], ['next', 1]]) this.get(name).addEventListener('click', () => {
            this.offset = Math.max(0, this.offset + direction * 50); browser.load(location.hash, true);
        });
    }
    get(name) { return this.browser.get(`blog-${name}`); }
    path(page, suffix = '', filters = {}) {
        const query = new URLSearchParams({ pageKey: page.key, locale: page.locale, ...filters });
        return `/api/v1/posts${suffix}?${query}`;
    }
    hash(page, post = '', tail = '') { return `#content/${page.key}/blog${post ? '/posts/' + post : ''}${tail}${this.from ? '?from=' + this.from : ''}`; }
    /** Sets the "‹ …" control: a post goes back to its blog, the blog to where it was opened (its page or the overview). */
    origin(page, id) {
        const link = this.get('origin'); const blogs = !id && this.from === 'blogs';
        link.href = id ? this.hash(page) : blogs ? '#blogs' : `#content/${page.key}`;
        this.get('origin-label').textContent = id ? page.blog.label : blogs ? 'Blogs' : page.label;
        if (blogs) { link.dataset.area = 'blogs'; delete link.dataset.contentPage; }
        else { link.dataset.contentPage = page.key; delete link.dataset.area; }
    }
    async load(page, id, current, comments = false, from = '', ready = null) {
        page = { ...page, canEdit: page.canEditPosts ?? page.canEdit };
        if (id === 'new' && page.canEditPosts === false) throw Object.assign(new Error('Deine Gruppe darf keine Beiträge erstellen.'), { status: 403 });
        if (!page.blog) throw Object.assign(new Error('Für diese Seite ist kein Blog konfiguriert.'), { status: 404 });
        const scope = `${page.key}@${page.locale}`;
        if (this.scope !== scope) this.offset = 0;
        this.scope = scope;
        const data = id === 'new' ? { post: { id: null, version: 0, body: '' } }
            : await this.browser.api.request(id ? this.path(page, '/' + id) : this.path(page, '', { offset: this.offset }));
        if (!current()) return;
        ready?.();
        this.page = page; this.post = data.post || null; this.from = from;
        this.browser.get('blog').hidden = false;
        this.get('heading').textContent = comments ? `Kommentare zu „${this.post.title}“` : id ? id === 'new' ? 'Neuer Beitrag' : 'Beitrag bearbeiten' : page.blog.label;
        this.get('context').textContent = `Inhaltssprache: ${page.locale}`;
        this.browser.get('page-back').textContent = page.label;
        this.browser.get('current').textContent = page.blog.label;
        this.browser.get('page-back').hidden = this.browser.get('current').hidden = !id;
        if (id) this.browser.get('breadcrumb').hidden = true;
        this.get('readonly').hidden = comments || page.canEdit;
        this.get('draft-hint').hidden = comments;
        this.get('list').hidden = !!id; this.get('form').hidden = comments || !id;
        this.origin(page, id); this.get('origin').hidden = false;
        this.get('create').href = this.hash(page, 'new'); this.get('create').hidden = !page.canEdit;
        if (comments) {
            this.get('heading').focus();
            await this.comments.open(page, this.post);
            return;
        }
        if (id) {
            this.get('custom').hidden = Object.keys(page.blog.elements || {}).length === 0;
            this.elements.render(page.blog.elements || {}, page.canEdit, this.post.elements, this.post.media || []);
            this.access(true); await this.richText.render(this.post, current);
            if (!current()) return;
        }
        else this.list(data);
        this.errors(); this.status(); this.access(false); this.get('heading').focus();
    }
    list(data) {
        this.get('posts').replaceChildren();
        for (const post of data.posts) {
            const item = document.createElement('li'); const link = document.createElement('a');
            item.className = 'blog-post-row';
            link.className = 'content-page-link'; link.href = this.hash(this.page, post.id); link.dataset.contentPage = this.page.key;
            link.textContent = `${post.title}${post.status === 'published' ? '' : ' · Ausgeblendet'}`;
            const comments = document.createElement('a');
            comments.className = 'blog-comments-link'; comments.href = this.hash(this.page, post.id, '/comments'); comments.dataset.contentPage = this.page.key;
            comments.textContent = 'Kommentare'; comments.setAttribute('aria-label', `Kommentare zu ${post.title}`);
            if (!this.page.canEdit) link.href = comments.href;
            item.append(link);
            // Moderators see at a glance which posts have comments waiting for approval.
            if (post.pendingComments) {
                const waiting = `${post.pendingComments} ${post.pendingComments === 1 ? 'Kommentar wartet' : 'Kommentare warten'}`;
                const chip = document.createElement('span'); chip.className = 'campaign-state'; chip.dataset.status = 'scheduled'; chip.textContent = waiting;
                comments.setAttribute('aria-label', `Kommentare zu ${post.title}, ${waiting} auf Freigabe`); item.append(chip);
            }
            item.append(comments); this.get('posts').append(item);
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
        this.get('publish').hidden = !this.page?.canEdit || !this.post?.id || this.post.status === 'published'; this.get('publish').disabled = busy;
        this.get('unpublish').hidden = !this.page?.canEdit || this.post?.status !== 'published'; this.get('unpublish').disabled = busy;
        this.richText.access(!busy && !!this.page?.canEdit);
        this.elements.access(busy);
        this.comments.access();
    }
    status() {
        this.get('publication-status').textContent = !this.post?.id ? 'Speichern macht den Beitrag auf der Website sichtbar.'
            : this.post.status === 'published' ? 'Der gespeicherte Beitrag ist auf der Website sichtbar.' : 'Der Beitrag ist ausgeblendet. Speichern macht ihn wieder sichtbar.';
    }
    async publication(publish) {
        const browser = this.browser;
        if (browser.saving || !this.page?.canEdit || !this.post?.id) return;
        if (browser.dirty && publish) {
            browser.error(new Error('Bitte deine Änderungen zuerst speichern.')); return;
        }
        const generation = browser.generation;
        if (!await dialogs.confirm(publish ? 'Diesen Beitrag wieder auf der Website anzeigen?' : 'Diesen Beitrag auf der Website ausblenden? Gespeicherte Inhalte bleiben erhalten.') || browser.saving || generation !== browser.generation) return;
        browser.saving = true; browser.begin(true); this.access(true);
        browser.get('loading').textContent = 'Sichtbarkeit wird geändert …';
        browser.retry = () => this.publication(publish);
        try {
            const data = await browser.api.request(this.path(this.page, `/${this.post.id}/${publish ? 'publish' : 'unpublish'}`), { version: this.post.version, schemaHash: this.page.schemaHash });
            if (generation !== browser.generation) return;
            this.post = data.post; browser.loaded = false; this.status();
            browser.get('success').textContent = publish ? 'Beitrag eingeblendet.' : 'Beitrag ausgeblendet.';
            browser.get('success').hidden = false;
            snackbar.show(publish ? 'Beitrag eingeblendet.' : 'Beitrag ausgeblendet.', browser.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
            if (generation === browser.generation) browser.error(error);
        } finally { browser.saving = false; if (generation === browser.generation) { browser.finish(); this.access(false); } }
    }
    errors(fields = {}) {
        const summary = this.browser.get('element-errors'); summary.replaceChildren();
        this.elements.errors(Object.fromEntries(Object.entries(fields).filter(([path]) => path.startsWith('elements'))));
        for (const field of ['body']) {
            const input = field === 'body' ? this.richText.field() : this.get(field); const error = this.get(`${field}-error`);
            const message = fields[field] || Object.entries(fields).find(([path]) => path.startsWith(`${field}.`))?.[1];
            error.hidden = !message; error.textContent = message || '';
            if (message) {
                input.setAttribute('aria-invalid', 'true');
                const item = document.createElement('li'); const link = document.createElement('a');
                link.href = `#content-blog-${field}`; link.textContent = message;
                link.addEventListener('click', event => { event.preventDefault(); input.focus(); }); item.append(link); summary.append(item);
            } else input.removeAttribute('aria-invalid');
        }
    }
    /** The open post's save payload; its preview sends exactly the same data. */
    request() {
        const request = this.elements.payload({ values: { version: this.post.version }, schemaHash: this.page.schemaHash });
        const offset = [...request.keys()].filter(name => /^f\d+$/.test(name)).length;
        const { files, ...body } = this.richText.payload(offset);
        if (offset + files.length > 20) throw Object.assign(new Error('Pro Speichervorgang maximal 20 neue Dateien. Bitte zwischendurch speichern.'), { status: 422, fields: { body: 'Zu viele neue Bilder auf einmal.' } });
        files.forEach((file, index) => request.append(`f${offset + index}`, file));
        request.set('payload', JSON.stringify({ ...JSON.parse(request.get('payload')), version: this.post.version, schemaHash: this.page.schemaHash, ...body }));
        return request;
    }
    async save(remove = false) {
        const browser = this.browser;
        if (browser.saving || !this.page?.canEdit || !this.post || (remove && !this.post.id)) return;
        const generation = browser.generation;
        if (remove && (!await dialogs.confirm('Diesen Beitrag endgültig löschen?') || browser.saving || generation !== browser.generation)) return;
        let request = { version: this.post.version, schemaHash: this.page.schemaHash };
        if (!remove) {
            const fields = this.elements.validate();
            if (Object.keys(fields).length) { browser.error(Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { status: 422, fields })); return; }
            try { request = this.request(); } catch (error) { browser.error(error); return; }
        }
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
                await this.richText.render(this.post, () => generation === browser.generation);
                browser.hash = this.hash(this.page, this.post.id); history.replaceState(null, '', browser.hash);
                browser.get('success').hidden = false;
                browser.get('success').textContent = 'Beitrag gespeichert. Die Änderungen sind auf der Website sichtbar.';
                snackbar.show('Beitrag gespeichert.', browser.get('success'));
                this.status();
            }
        } catch (error) {
            if (generation === browser.generation) {
                if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
                browser.error(error);
            }
        } finally { browser.saving = false; if (generation === browser.generation) { browser.finish(); this.access(false); } }
        if (deleted) { snackbar.show('Beitrag gelöscht.'); history.replaceState(null, '', this.hash(this.page)); await browser.load(location.hash, true); }
    }
}

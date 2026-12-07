import { ContentForm } from './content-form.js';
import { ContentView } from './content-view.js';
import { ContentSeoDialog } from './content-seo-dialog.js';
import { ElementForm } from './element-form.js';
import { BlogEditor } from './blog.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';
import { PagePublication } from './page-publication.js';
import { contentPreviews } from './content-preview.js';
import { VisualEditor } from './visual-editor.js';

/** Decodes canonical and legacy content links without accepting paths as API identifiers. */
export function contentKey(hash) {
    return contentRoute(hash).key;
}

/** Keeps page and section identities separate, including legacy page links. */
export function contentRoute(hash) {
    const from = /\?from=blogs$/.test(hash) ? { from: 'blogs' } : {};
    const route = pageRoute(hash.replace(/\?from=blogs$/, ''));
    return route.blog ? { ...route, ...from } : route;
}

function pageRoute(hash) {
    const comments = /^#(?:content|pages)\/([a-z][a-z0-9_]{0,79})\/blog\/posts\/([a-f0-9]{32})\/comments$/.exec(hash);
    if (comments) return { key: comments[1], section: '', blog: true, post: comments[2], comments: true };
    const blog = /^#(?:content|pages)\/([a-z][a-z0-9_]{0,79})\/blog(?:\/posts\/(new|[a-f0-9]{32}))?$/.exec(hash);
    if (blog) return { key: blog[1], section: '', blog: true, ...(blog[2] ? { post: blog[2] } : {}) };
    const setting = /^#(?:content|pages)\/([a-z][a-z0-9_]{0,79})\/(title|seo|visibility)$/.exec(hash);
    if (setting) return { key: setting[1], section: '', setting: setting[2] };
    const match = /^#(?:content|pages)(?:\/([a-z][a-z0-9_]{0,79})(?:\/sections\/([a-z][a-z0-9_]{0,79})(?:\/posts\/(new|[a-f0-9]{32}))?)?)?$/.exec(hash);
    if (match?.[3] && match[2] !== 'blog') return { key: '', section: '' };
    return { key: match?.[1] || '', section: match?.[2] || '', ...(match?.[3] ? { post: match[3] } : {}) };
}

/** Owns AJAX page navigation and protects metadata drafts against stale requests and accidental loss. */
export class ContentBrowser {
    constructor(root, api, restoreLocale = () => {}) {
        this.root = root; this.api = api; this.restoreLocale = restoreLocale; this.split = root.dataset?.split !== undefined;
        this.dialog = new ContentSeoDialog(root, () => this.data?.key && !this.data.sectionKey && !this.data.blogView ? this.data.key : '');
        this.form = new ContentForm(root, path => this.dialog.reveal(path)); this.view = new ContentView(root);
        this.elements = new ElementForm(root, () => { this.dirty = true; this.get('success').hidden = true; this.get('element-status').textContent = 'Ungespeicherte Änderungen.'; });
        this.elements.basePath = api.basePath; this.blog = new BlogEditor(this);
        this.publication = new PagePublication(this); this.previews = contentPreviews(this); this.visual = new VisualEditor(this);
        this.get('section-form').addEventListener('submit', event => { event.preventDefault(); this.saveSection(); });
        this.generation = 0; this.dirty = false; this.saving = false; this.loaded = false; this.depth = 0;
        this.get('retry').addEventListener('click', () => this.retry());
        this.get('refresh').addEventListener('click', () => this.load(location.hash, true));
        this.get('reload').addEventListener('click', async () => { if (await this.allowLeave()) this.load(location.hash, true); });
        this.get('search').addEventListener('input', () => this.view.filter());
        this.get('form').addEventListener('input', () => { this.dirty = true; this.get('success').hidden = true; });
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.save(); });
        root.addEventListener('click', event => this.navigate(event));
    }
    get(id) { return this.root.querySelector(`#content-${id}`); }
    async allowLeave() {
        if (this.saving) return false;
        if (this.dirty && !await dialogs.confirm('Ungespeicherte Änderungen verwerfen?')) return false;
        if (this.saving) return false;
        if (this.dirty) this.elements.clear();
        this.dirty = false; return true;
    }
    reset() {
        this.dialog.close(true);
        ++this.generation; this.loaded = false; this.dirty = false; this.data = null; this.depth = 0;
        this.view.finishLoading();
        this.form.controls.clear(); this.get('fields').replaceChildren(); this.get('seo-fields').replaceChildren(); this.get('pages').replaceChildren();
        this.get('section').hidden = this.get('detail').hidden = this.get('overview').hidden = this.get('empty').hidden = true;
        this.elements.clear(); this.get('blog').hidden = true;
    }
    /** Slides a deeper view in from the right like a pushed page, and the view one goes back to in from the left. */
    push(depth, name, listShown) {
        if (depth > this.depth && depth > 0) this.view.push(name);
        else if (depth < this.depth) this.view.push(depth > 0 ? name : listShown ? '' : 'overview', 'back');
        this.depth = depth;
    }
    suspend() {
        this.reveal = null; clearTimeout(this.revealTimer);
        this.dialog.close(true);
        ++this.generation; this.loaded = false; this.depth = 0;
        this.view.finishLoading();
    }
    async navigate(event) {
        const link = event.target.closest('a[data-content-page]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (!await this.allowLeave()) return;
        history.pushState(null, '', link.getAttribute('href'));
        this.load(location.hash);
    }
    /**
     * Loads a content route; `reveal` shows the content panel once the new view is ready, so entering from
     * another area never flashes the view that was left there. A slow load reveals with the loading notice.
     */
    async load(hash = location.hash, force = false, reveal = null) {
        if (reveal) { this.reveal = reveal; clearTimeout(this.revealTimer); }
        if (this.saving) { this.show(); history.replaceState(null, '', this.hash); if (this.data?.locale && this.api.contentLocale !== this.data.locale) this.restoreLocale(this.data.locale); return; }
        let { key, section, blog = false, post = '', comments = false, setting = '', from = '' } = contentRoute(hash); const locale = this.api.contentLocale || '';
        const identity = `${key}/${blog ? 'blog-view' : section}${post ? '/' + post : ''}${comments ? '/comments' : ''}${from ? '?' + from : ''}@${locale}`;
        if (this.loaded && this.identity === identity && !force) { this.show(); return this.dialog.sync(setting); }
        if (this.dirty && !await this.allowLeave()) {
            this.show(); history.replaceState(null, '', this.hash);
            if (this.data?.locale) this.restoreLocale(this.data.locale);
            return;
        }
        const generation = ++this.generation; const listShown = this.get('overview').checkVisibility?.() ?? true;
        const hold = ['detail', 'section', 'blog', 'overview'].some(name => !this.get(name).hidden);
        const prepare = () => this.view.prepare(key, section, blog, this.split, post, from);
        this.get('split').inert = !!hold;
        this.begin(false);
        if (!hold) prepare();
        if (reveal) this.revealTimer = setTimeout(() => { if (generation === this.generation) { prepare(); this.show(); } }, ContentBrowser.loadingDelay);
        this.retry = () => this.load(hash, true);
        try {
            const data = await this.api.request(`/api/v1/admin/content${key ? '/' + key : ''}${locale ? '?locale=' + encodeURIComponent(locale) : ''}`);
            if (generation !== this.generation) return;
            const blogView = blog || (section === 'blog' && data.blog && !data.sections.some(item => item.key === 'blog'));
            if (hold && !blogView) prepare();
            if (blogView && post && post !== 'new' && data.canEditPosts === false) comments = true;
            if (!blogView) this.get('loading').hidden = true;
            if (blogView) {
                await this.blog.load(data, post, () => generation === this.generation, comments, from, hold ? prepare : null);
                if (generation !== this.generation) return;
            } else if (section) {
                const selected = this.view.section(data, section);
                this.elements.render(selected.definitions || {}, data.canEdit, selected.values, data.media || []);
                this.get('section-title').focus();
            } else if (key) { this.view.detail(data); this.form.render(data); this.get('title').focus(); }
            else { this.view.active = ''; this.view.overview(data); }
            this.push(blogView ? (post ? 3 : 2) : section ? 2 : key ? 1 : 0, blogView ? 'blog' : section ? 'section' : 'detail', listShown);
            this.loaded = true; this.identity = identity; this.hash = key ? `#content/${key}${blogView ? '/blog' : section ? '/sections/' + section : ''}${post ? '/posts/' + post : ''}${comments ? '/comments' : ''}${blogView && from ? '?from=' + from : ''}` : '#content';
            if (blogView && hash !== this.hash) history.replaceState(null, '', this.hash);
            if (key && (!blogView || (!post && !from))) this.syncList(key, locale, generation);
            if (!blogView && key && !section) this.dialog.sync(setting);
            this.data = blogView ? { ...data, blogView: true } : section ? { ...data, sectionKey: section } : key ? data : null;
        } catch (error) {
            if (generation !== this.generation) return;
            if (this.get('split').inert) prepare();
            this.get('loading').hidden = true;
            this.error(error);
        }
        finally { if (generation === this.generation) { this.finish(); this.show(); } }
    }
    show() { clearTimeout(this.revealTimer); const reveal = this.reveal; this.reveal = null; reveal?.(); }
    /** Keeps the page list beside the detail; failures leave the detail usable. */
    async syncList(key, locale, generation) {
        if (!this.split) return;
        this.view.select(key);
        if (this.view.locale === locale && this.view.pages.length) return;
        try {
            const data = await this.api.request(`/api/v1/admin/content${locale ? '?locale=' + encodeURIComponent(locale) : ''}`);
            if (generation === this.generation && data.pages.length) this.view.overview(data, locale);
        } catch { /* The list is optional context; the breadcrumb still leads back. */ }
    }
    begin(saving) {
        this.get('success').textContent = 'Gespeichert. Die Änderungen sind auf der Website sichtbar.';
        this.dialog.setBusy(saving);
        if (!saving) this.dialog.close();
        this.get('error').hidden = this.get('success').hidden = true;
        this.get('loading').textContent = saving ? 'Änderungen werden gespeichert …' : 'Inhalte werden geladen …';
        this.get('split').setAttribute('aria-busy', 'true'); clearTimeout(this.loadingTimer);
        // Fast loads swap views without a notice; only a slow one shows "Inhalte werden geladen …".
        if (saving || !ContentBrowser.loadingDelay) this.get('loading').hidden = false;
        else this.loadingTimer = setTimeout(() => { if (this.get('split').getAttribute('aria-busy') === 'true') this.get('loading').hidden = false; }, ContentBrowser.loadingDelay);
        this.get('retry').hidden = false; this.get('reload').hidden = true;
        if (!saving) {
            this.loaded = false; this.data = null;
            this.blog.comments.close();
        }
        this.form.access(this.data?.canEdit || false, true);
        if (!this.get('split').inert) this.publication.render(this.data, true);
        this.form.errors();
        this.elements.access(saving); this.elements.errors();
        this.blog.elements.errors();
    }
    finish() {
        this.dialog.setBusy(false);
        this.view.finishLoading();
        this.form.access(this.data?.canEdit || false, false);
        this.elements.access(false);
        this.publication.render(this.data);
    }
    error(error) {
        this.get('error-message').textContent = error.code === 'content_config_invalid'
            ? 'Die Inhaltskonfiguration ist ungültig oder nicht lesbar. Bitte config/cms.json durch den Website-Entwickler prüfen lassen und erneut versuchen.'
            : error.message;
        if (this.data?.blogView) this.blog.errors(error.fields);
        else if (this.data?.sectionKey) this.elements.errors(error.fields); else this.form.errors(error.fields);
        this.publication.errors(error.fields);
        this.get('error').hidden = false;
        this.get('retry').hidden = error.status === 422 || error.status === 409 || error.status === 403;
        this.get('reload').hidden = error.status !== 409;
        const paths = Object.keys(error.fields || {});
        if (paths.some(path => path === 'title' || path.startsWith('seo.')) && !this.data?.sectionKey && !this.data?.blogView) this.dialog.reveal(paths.includes('title') ? 'title' : paths[0]);
        this.get('error').focus();
    }
    async save() {
        if (this.saving || !this.data?.canEdit || this.data.sectionKey || this.data.blogView) return;
        const payload = this.form.payload(this.data); const generation = this.generation;
        this.saving = true; this.begin(true); this.retry = () => this.save();
        try {
            const data = await this.api.request(`/api/v1/admin/content/${this.data.key}?locale=${encodeURIComponent(this.data.locale)}`, payload);
            if (generation !== this.generation) return;
            this.data = data; this.dirty = false; this.form.render(data); this.view.detail(data);
            this.get('success').hidden = false;
            snackbar.show('Seiteneinstellungen gespeichert.', this.get('success'));
        } catch (error) { if (generation === this.generation) { if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {}); this.error(error); } }
        finally { this.saving = false; if (generation === this.generation) this.finish(); }
    }
    async saveSection() {
        if (this.saving || !this.data?.canEdit || !this.data.sectionKey) return;
        const fields = this.elements.validate();
        if (Object.keys(fields).length) { this.error(Object.assign(new Error('Bitte die markierten Felder korrigieren.'), { status: 422, fields })); return; }
        let payload;
        try { payload = this.elements.payload(this.data); } catch (error) { this.error(Object.assign(error, { status: 422 })); return; }
        const sectionKey = this.data.sectionKey; const generation = this.generation;
        this.saving = true; this.begin(true); this.retry = () => this.saveSection();
        try {
            const page = await this.api.request(`/api/v1/admin/content/${this.data.key}/sections/${sectionKey}?locale=${encodeURIComponent(this.data.locale)}`, payload, {}, 300000);
            if (generation !== this.generation) return;
            this.data = { ...page, sectionKey }; this.dirty = false;
            const section = page.sections.find(item => item.key === sectionKey);
            this.elements.render(section.definitions, page.canEdit, section.values, page.media || []);
            this.get('success').hidden = false; this.get('element-status').textContent = 'Abschnitt gespeichert.';
            snackbar.show('Abschnitt gespeichert.', this.get('success'));
        } catch (error) { if (generation === this.generation) { if (error.code === 'invalid_csrf_token') await this.api.session().catch(() => {}); this.error(error); } }
        finally { this.saving = false; if (generation === this.generation) this.finish(); }
    }
}

/** Milliseconds a load may take before the loading notice appears; 0 shows it at once. */
ContentBrowser.loadingDelay = 300;

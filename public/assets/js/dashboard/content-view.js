/** Uses text-only DOM construction for config-owned labels and metadata summaries. */
export class ContentView {
    constructor(root) { this.root = root; this.pages = []; }
    get(id) { return this.root.querySelector(`#content-${id}`); }
    /** Clears the loading state and releases navigation controls. */
    finishLoading() {
        const split = this.get('split');
        split.inert = false;
        split.setAttribute('aria-busy', 'false');
        this.get('loading').hidden = true;
    }
    /** Switches panes and breadcrumb together when the destination is ready. */
    prepare(key, section, blog, split, post = '', from = '') {
        this.get('section').hidden = this.get('detail').hidden = this.get('blog').hidden = this.get('empty').hidden = true;
        this.get('split').inert = false;
        if (split) this.get('split').dataset.view = (blog && (post || from)) || section ? 'focus' : key ? 'detail' : 'overview';
        else this.get('overview').hidden = true;
        this.get('breadcrumb').hidden = !key || !!from;
        this.get('page-back').hidden = this.get('current').hidden = !section && !blog;
        this.get('current').textContent = blog ? 'Blog' : section ? 'Abschnitt' : '';
        this.get('page-back').href = `#content/${key}`;
        this.get('page-back').textContent = 'Zur Seite';
    }
    /** Restarts the page animation on the view just shown: "" slides in from the right, "back" from the left. */
    push(name, direction = '') {
        if (!name) return;
        const view = this.get(name);
        view.removeAttribute('data-push'); void view.offsetWidth; view.setAttribute('data-push', direction);
    }
    overview(data, locale = data.locale) {
        this.pages = data.pages; this.locale = locale;
        this.restricted = data.canEdit === false;
        this.get('overview').hidden = data.pages.length === 0;
        this.get('empty').hidden = data.pages.length !== 0;
        this.get('empty-message').textContent = data.configured ? 'Noch keine Seiten in der Inhaltskonfiguration definiert.' : 'Noch keine Inhaltskonfiguration vorhanden. Dein Website-Entwickler kann config/cms.json bereitstellen.';
        this.filter();
    }
    /** Updates the selection without replacing focused links or disturbing the list's scroll position. */
    select(key) {
        this.active = key;
        for (const link of this.get('pages').querySelectorAll('a[data-content-page]')) {
            if (link.dataset.contentPage === key) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        }
    }
    filter() {
        const term = this.get('search').value.trim().toLocaleLowerCase();
        const pages = this.pages.filter(page => `${page.label} ${page.path || ''} ${page.title}`.toLocaleLowerCase().includes(term));
        this.get('pages').replaceChildren();
        for (const page of pages) {
            const item = document.createElement('li'); const link = document.createElement('a');
            link.href = `#content/${page.key}${this.restricted ? '/blog' : ''}`; link.dataset.contentPage = page.key; link.className = 'content-page-link';
            const name = document.createElement('span'); name.className = 'content-page-name'; name.textContent = page.label;
            const info = document.createElement('span'); info.className = 'general-hint';
            info.textContent = this.restricted ? `${page.path || 'Kein Pfad in dieser Sprache'} · Blog`
                : `${page.path || 'Kein Pfad in dieser Sprache'} · ${page.sectionCount} Abschnitte${page.funnels?.length ? ' · im Funnel' : ''}`;
            if (page.key === this.active) link.setAttribute('aria-current', 'page');
            link.append(name, info); item.append(link); this.get('pages').append(item);
        }
        this.get('count').textContent = `${pages.length} von ${this.pages.length} Seiten`;
        this.get('no-results').hidden = pages.length !== 0;
    }
    detail(data) {
        this.get('detail').hidden = false;
        this.get('current').textContent = this.get('title').textContent = data.label;
        this.get('path').textContent = data.path || 'Kein Website-Pfad für diese Sprache konfiguriert.';
        this.get('language').textContent = `Inhaltssprache: ${data.locale}`;
        this.funnels(data.funnels ?? []);
        this.get('visual-open').hidden = !(data.canEdit && data.path && data.sections.length);
        this.get('sections').replaceChildren();
        for (const section of data.sections) {
            const item = document.createElement('li'); const link = document.createElement('a');
            link.className = 'content-page-link'; link.href = `#content/${data.key}/sections/${section.key}`;
            link.dataset.contentPage = data.key;
            link.textContent = `${section.label} · ${section.elementCount} Elemente`;
            item.append(link); this.get('sections').append(item);
        }
        if (data.blog) {
            const link = this.get('blog-open'); link.href = `#content/${data.key}/blog`;
            link.dataset.contentPage = data.key; link.textContent = `${data.blog.label} · Beiträge zum Thema ${data.blog.topic}`;
        }
        this.get('sections-empty').hidden = data.sections.length !== 0;
        this.get('posts').hidden = !data.blog;
    }
    /** Which funnels use this page, each linking to the step. */
    funnels(used) {
        const box = this.get('funnels');
        if (!box) return;
        box.hidden = used.length === 0;
        const steps = { optin: 'form', welcome: 'signup', thanks: 'thanks' };
        box.replaceChildren(...used.flatMap(entry => {
            const link = document.createElement('a'); link.className = 'content-page-link';
            link.href = `#funnels/${entry.id}/${steps[entry.step]}`;
            link.textContent = `Im Funnel „${entry.name}“ als ${entry.label}`;
            return [link];
        }));
    }
    section(data, key) {
        const section = data.sections.find(item => item.key === key);
        if (!section) throw Object.assign(new Error('Dieser Abschnitt ist nicht mehr in der Config enthalten. Bitte zur Seite zurückkehren und einen verfügbaren Abschnitt wählen.'), { status: 404 });
        this.get('page-back').textContent = data.label;
        this.get('current').textContent = this.get('section-title').textContent = section.label;
        this.get('section-context').textContent = `${data.label} · Inhaltssprache: ${data.locale}`;
        this.get('section-empty').hidden = section.elements.length !== 0;
        this.get('section').hidden = false;
        return section;
    }
}

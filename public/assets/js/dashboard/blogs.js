/** Collects every blog the account may open, with loading, error, empty and success states. */
export class BlogsOverview {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0;
        this.get = name => root.querySelector(`#blogs-${name}`);
        this.get('retry').addEventListener('click', () => this.load());
    }
    reset() { ++this.generation; this.get('error').hidden = true; this.finish(); }
    clear() { this.reset(); this.get('results').hidden = this.get('empty').hidden = true; }
    async load() {
        const generation = ++this.generation; const locale = this.api.contentLocale || '';
        // Keeps the last overview on screen while it refreshes; the notice shows only for a slow load.
        this.get('error').hidden = true; this.root.setAttribute('aria-busy', 'true'); this.get('retry').disabled = true;
        clearTimeout(this.timer); this.timer = setTimeout(() => { if (generation === this.generation) this.get('loading').hidden = false; }, BlogsOverview.loadingDelay);
        try {
            const data = await this.api.request('/api/v1/blogs/overview' + (locale ? '?' + new URLSearchParams({ locale }) : ''));
            if (generation === this.generation) this.render(data);
        } catch (error) {
            if (generation !== this.generation) return;
            this.get('results').hidden = this.get('empty').hidden = true;
            this.get('error-message').textContent = error.message; this.get('error').hidden = false; this.get('error').focus();
        } finally { if (generation === this.generation) this.finish(); }
    }
    render(data) {
        this.get('context').textContent = data.locale ? `Inhaltssprache: ${data.locale}` : '';
        this.get('empty').hidden = data.blogs.length !== 0; this.get('results').hidden = data.blogs.length === 0;
        this.get('list').replaceChildren(...data.blogs.map(blog => this.blog(blog)));
        const labels = Object.fromEntries(data.blogs.map(blog => [blog.pageKey, blog]));
        this.get('recent').replaceChildren(...data.recent.map(post => this.post(post, labels[post.pageKey])));
        this.get('recent-empty').hidden = data.recent.length !== 0;
    }
    blog(blog) {
        const item = element('li', 'blogs-row'); const main = element('div', 'blogs-row-main'); const heading = element('h3');
        const link = element('a', 'blogs-row-link', blog.label); link.href = `#content/${blog.pageKey}/blog?from=blogs`;
        heading.append(link);
        const page = blog.pageLabel === blog.label ? blog.path : `Seite ${blog.pageLabel}${blog.path ? ' · ' + blog.path : ''}`;
        main.append(heading, element('p', 'blogs-row-page', page || ''));
        const facts = element('p', 'blogs-row-facts');
        if (blog.total) facts.append(chip(count(blog.published, 'sichtbar', 'sichtbar'), blog.published ? 'active' : ''));
        if (blog.total > blog.published) facts.append(chip(count(blog.total - blog.published, 'ausgeblendet', 'ausgeblendet')));
        if (blog.pendingComments) facts.append(chip(count(blog.pendingComments, 'Kommentar wartet', 'Kommentare warten'), 'scheduled'));
        facts.append(element('span', 'blogs-row-date', blog.updatedAt ? `Zuletzt geändert ${date(blog.updatedAt)}` : 'Noch keine Beiträge'));
        item.append(main, facts);
        if (blog.canCreatePosts) {
            const create = element('a', 'button button-secondary blogs-row-action', 'Beitrag anlegen'); create.href = `#content/${blog.pageKey}/blog/posts/new?from=blogs`;
            create.setAttribute('aria-label', `Beitrag in ${blog.label} anlegen`); item.append(create);
        }
        return item;
    }
    post(post, blog) {
        const item = element('li'); const link = element('a', 'blogs-recent-link');
        const base = `#content/${post.pageKey}/blog/posts/${post.id}`;
        link.href = `${base}${blog?.canCreatePosts ? '' : '/comments'}?from=blogs`;
        const meta = element('span', 'campaign-meta');
        meta.append(chip(post.status === 'published' ? 'Sichtbar' : 'Ausgeblendet', post.status === 'published' ? 'active' : ''),
            element('span', '', `${blog?.label ?? post.pageKey} · ${date(post.updatedAt)}`));
        link.append(element('span', 'blogs-recent-title', post.title), meta);
        item.append(link); return item;
    }
    finish() { clearTimeout(this.timer); this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.get('retry').disabled = false; }
}

/** Milliseconds a load may take before the loading notice appears. */
BlogsOverview.loadingDelay = 300;

function element(name, className = '', text = '') {
    const node = document.createElement(name);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
}
function chip(text, status = '') {
    const node = element('span', 'campaign-state', text);
    if (status) node.dataset.status = status;
    return node;
}
function count(value, one, many) { return `${value} ${value === 1 ? one : many}`; }
function date(value) { return new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)); }

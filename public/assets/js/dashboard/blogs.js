/** Collects every blog the account may open, with loading, error, empty and success states. */
export class BlogsOverview {
    constructor(root, api) {
        this.root = root; this.api = api; this.generation = 0;
        this.get = name => root.querySelector(`#blogs-${name}`);
        this.get('retry').addEventListener('click', () => this.load());
    }
    reset() {
        ++this.generation;
        for (const state of ['results', 'error', 'empty']) this.get(state).hidden = true;
        this.finish();
    }
    async load() {
        const generation = ++this.generation; const locale = this.api.contentLocale || '';
        for (const state of ['error', 'empty', 'results']) this.get(state).hidden = true;
        this.get('loading').hidden = false; this.root.setAttribute('aria-busy', 'true'); this.get('retry').disabled = true;
        try {
            const data = await this.api.request('/api/v1/blogs/overview' + (locale ? '?' + new URLSearchParams({ locale }) : ''));
            if (generation === this.generation) this.render(data);
        } catch (error) {
            if (generation !== this.generation) return;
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
        const item = element('li', 'blogs-card'); const heading = element('h3');
        const link = element('a', 'blogs-card-link', blog.label); link.href = `#content/${blog.pageKey}/blog`;
        heading.append(link);
        const page = element('p', 'blogs-card-page', `Seite ${blog.pageLabel}${blog.path ? ' · ' + blog.path : ''}`);
        const facts = element('p', 'blogs-card-facts');
        facts.append(chip(count(blog.published, 'sichtbar', 'sichtbar'), blog.published ? 'active' : ''));
        if (blog.total > blog.published) facts.append(chip(count(blog.total - blog.published, 'ausgeblendet', 'ausgeblendet')));
        if (blog.pendingComments) facts.append(chip(count(blog.pendingComments, 'Kommentar wartet', 'Kommentare warten'), 'scheduled'));
        facts.append(element('span', 'blogs-card-date', blog.updatedAt ? `Zuletzt geändert ${date(blog.updatedAt)}` : 'Noch keine Beiträge'));
        item.append(heading, page, facts);
        if (blog.canCreatePosts) {
            const create = element('a', 'button button-secondary', 'Beitrag anlegen'); create.href = `#content/${blog.pageKey}/blog/posts/new`;
            create.setAttribute('aria-label', `Beitrag in ${blog.label} anlegen`); item.append(create);
        }
        return item;
    }
    post(post, blog) {
        const item = element('li'); const link = element('a', 'blogs-recent-link');
        const base = `#content/${post.pageKey}/blog/posts/${post.id}`;
        link.href = blog?.canCreatePosts ? base : `${base}/comments`;
        const meta = element('span', 'campaign-meta');
        meta.append(chip(post.status === 'published' ? 'Sichtbar' : 'Ausgeblendet', post.status === 'published' ? 'active' : ''),
            element('span', '', `${blog?.label ?? post.pageKey} · ${date(post.updatedAt)}`));
        link.append(element('span', 'blogs-recent-title', post.title), meta);
        item.append(link); return item;
    }
    finish() { this.get('loading').hidden = true; this.root.setAttribute('aria-busy', 'false'); this.get('retry').disabled = false; }
}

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

/** Portable frontend routing using the CMS policy and published page-path mappings. */
export class WebsiteRouter {
    constructor(policy, pages) {
        this.policy = policy;
        this.pages = pages;
        this.routes = new Map();
        this.aliases = new Map();
        this.multilingual = policy.languages.length > 1;
        for (const [pageKey, page] of Object.entries(pages)) {
            for (const path of page.paths ? Object.values(page.paths) : [page.path]) {
                this.checkPath(path);
                if (/^\/(?:admin|api|assets|media|health|login|register)(?:\/|$)/i.test(path)) {
                    throw new Error('Website path is reserved for CMS infrastructure.');
                }
            }
            for (const language of policy.languages) {
                if (page.paths && !Object.hasOwn(page.paths, language.locale)) continue;
                this.register(pageKey, language);
            }
        }
        for (const alias of this.aliases.keys()) if (this.routes.has(alias)) throw new Error('Website path conflicts with a language alias.');
    }

    url(pageKey, locale = this.policy.defaultLocale) {
        const language = this.policy.languages.find(item => item.locale === locale);
        if (!language) throw new Error('The requested website language is not enabled.');
        const path = this.path(pageKey, locale);
        const url = this.multilingual ? `/${language.prefix}${path === '/' ? '/' : path}` : path;
        this.checkPath(url);
        return url;
    }

    resolve(path) {
        this.checkPath(path);
        const route = this.routes.get(path) || this.aliases.get(path);
        if (!route) return null;
        const canonicalPath = this.url(route.pageKey, route.locale);
        return { ...route, canonicalPath, redirectStatus: canonicalPath === path ? null : 301 };
    }

    register(pageKey, language) {
        const path = this.path(pageKey, language.locale);
        const canonical = this.url(pageKey, language.locale);
        if (this.routes.has(canonical)) throw new Error('Duplicate canonical website path.');
        const route = { pageKey, locale: language.locale };
        this.routes.set(canonical, route);
        if (path === '/') this.aliases.set(`/${language.prefix}`, route);
        if (this.multilingual && language.locale !== this.policy.defaultLocale) return;
        const alias = this.multilingual ? path : `/${language.prefix}${path === '/' ? '/' : path}`;
        this.aliases.set(alias, route);
    }

    path(pageKey, locale) {
        const page = Object.hasOwn(this.pages, pageKey) ? this.pages[pageKey] : null;
        const path = page?.paths ? (Object.hasOwn(page.paths, locale) ? page.paths[locale] : null) : page?.path;
        this.checkPath(path);
        return path;
    }

    checkPath(path) {
        if (typeof path !== 'string' || path.length > 2048 || !/^\/(?:[a-z0-9_-]+\/)*[a-z0-9_-]*$/.test(path)) {
            throw new Error('Expected a safe absolute website path without query or fragment.');
        }
    }
}

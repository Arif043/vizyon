/** Enhance only known auth routes; preserve native links and modified clicks. */
export function installNavigation(basePath, navigate, browser = window, page = document) {
    const controller = new AbortController();
    const modeFor = url => {
        if (url.origin !== browser.location.origin || url.search || url.hash) return null;
        if (url.pathname === `${basePath}/admin/login`) return 'login';
        return url.pathname === `${basePath}/admin/register` ? 'register' : null;
    };

    page.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
            || event.shiftKey || event.altKey || link.hasAttribute('download')
            || (link.target && link.target !== '_self')) return;
        const url = new URL(link.href, browser.location.href);
        const mode = modeFor(url);
        if (!mode) return;
        event.preventDefault();
        if (url.href !== browser.location.href) browser.history.pushState(null, '', url.href);
        navigate(mode);
    }, { signal: controller.signal });

    browser.addEventListener('popstate', () => {
        const mode = modeFor(new URL(browser.location.href));
        if (mode) navigate(mode);
    }, { signal: controller.signal });
    return () => controller.abort();
}

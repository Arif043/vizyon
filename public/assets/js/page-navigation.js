let installed = false;
let currentPath = location.pathname;
let busy = false;
let pending = null;

/** Fetches trusted app views without reloading the document. */
async function openPage(url, push = true) {
    if (busy) { pending = { url, push }; return; }
    busy = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 12000);
    const notice = navigationNotice('Ansicht wird geladen …');
    try {
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
        if (!response.ok) throw new Error();
        const next = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (!next.querySelector('[data-dashboard], [data-auth-page]')) throw new Error();
        await mount(next, url, push);
    } catch {
        showRetry(notice, url, push);
    } finally {
        clearTimeout(timeout);
        busy = false;
        if (pending) {
            const next = pending;
            pending = null;
            openPage(next.url, next.push);
        }
    }
}

function showRetry(notice, url, push) {
    notice.firstChild.textContent = 'Die Ansicht konnte nicht geladen werden. Bitte erneut versuchen.';
    const retry = document.createElement('button');
    retry.className = 'button button-secondary';
    retry.textContent = 'Erneut versuchen';
    retry.addEventListener('click', () => { notice.remove(); openPage(url, push); });
    notice.append(retry);
    notice.setAttribute('role', 'alert');
    retry.focus();
}

async function mount(next, url, push) {
    const dashboard = next.querySelector('[data-dashboard]');
    const module = dashboard ? await import('./dashboard/page.js') : await import('./auth/page.js');
    next.querySelectorAll('link[rel="stylesheet"]').forEach(link => {
        const href = new URL(link.getAttribute('href'), url).href;
        if (![...document.querySelectorAll('link[rel="stylesheet"]')].some(existing => existing.href === href)) {
            const stylesheet = link.cloneNode(true);
            stylesheet.href = href;
            document.head.append(stylesheet);
        }
    });
    document.querySelector('[data-dashboard], [data-auth-page]')?.dispatchEvent(new Event('pageleave'));
    document.body.replaceWith(next.body);
    document.title = next.title;
    if (push) history.pushState(null, '', url);
    currentPath = location.pathname;
    if (dashboard) module.startDashboard(document.querySelector('[data-dashboard]'));
    else module.startAuthPage(document.querySelector('[data-auth-page]'));
    document.querySelector('h1')?.focus();
}

function navigationNotice(message) {
    document.querySelector('[data-navigation-notice]')?.remove();
    const notice = document.createElement('section');
    notice.dataset.navigationNotice = '';
    notice.className = 'cms-notice notice';
    notice.setAttribute('role', 'status');
    notice.append(document.createTextNode(message));
    document.querySelector('main').prepend(notice);
    return notice;
}

/** Installs one router for transitions between auth and CMS shells. */
export function installPageNavigation() {
    currentPath = location.pathname;
    if (installed) return;
    installed = true;
    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-app-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;
        event.preventDefault();
        openPage(url.href);
    });
    window.addEventListener('popstate', () => {
        const auth = document.querySelector('[data-auth-page]');
        if (auth && [`${auth.dataset.basePath}/admin/login`, `${auth.dataset.basePath}/admin/register`].includes(location.pathname)) {
            currentPath = location.pathname;
            return;
        }
        if (location.pathname !== currentPath) openPage(location.href, false);
    });
}

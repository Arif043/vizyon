/** Switching between the areas: link clicks, history and language changes, with the guards of unsaved work. */
import { areaFromHash as requestedArea, renderArea, resolveArea, editorAreas, navArea, currentHash } from './areas.js';
import { revealWhenReady } from './loading-notice.js';

// Areas that, like Inhalt, stay hidden behind the previous area until their first view is ready.
const heldAreas = ['popups', 'funnels', 'emails', 'appointments', 'statistics', 'users'];

/** Wires the navigation of the dashboard; `parts` holds the area views and helpers of page.js. */
export function installRouting({ root, get, signal, areaFromHash, loadGeneral, moved, users, blogs, campaigns, appointments, downloads, emails, content, customGeneral, statistics }) {
    let entry = 0, restoring = false;
    /** Shows and loads the area of `hash`; entering Inhalt or a held area keeps the previous area on screen until it is ready. */
    function enter(hash, focus) {
        const area = areaFromHash(hash), shown = resolveArea(root, area), token = ++entry;
        const entering = shown !== root.dataset.area, held = entering && heldAreas.includes(shown);
        const show = () => { if (token === entry) renderArea(root, area, focus, navArea(hash, area)); };
        if (shown !== 'content') content.suspend();
        if (shown !== 'popups') campaigns.suspend();
        if (shown !== 'funnels') downloads.suspend();
        if (shown !== 'emails') emails.suspend();
        if (shown !== 'appointments') appointments.suspend();
        if (shown !== 'statistics') statistics.reset();
        if (shown !== 'blogs') blogs.reset();
        if (!held && !(entering && shown === 'content')) show();
        // Like Inhalt, a loaded area only switches its view when its own link is clicked again; nothing loads anew.
        const loaded = !entering;
        const loads = {
            general: () => loadGeneral(),
            content: () => content.load(hash, false, entering ? show : null),
            users: () => loaded || get('user-management').hidden ? null : users.load(),
            popups: () => loaded && campaigns.data && hash === campaigns.hash ? null : campaigns.load(hash),
            funnels: () => loaded && downloads.data ? downloads.show(hash) : downloads.load(hash),
            appointments: () => loaded && appointments.data ? appointments.show(hash) : appointments.load(hash),
            emails: () => loaded && emails.data ? emails.show(hash) : emails.load(hash),
            statistics: () => loaded ? null : statistics.load(), blogs: () => blogs.load(),
        };
        const pending = loads[shown]?.();
        if (held) revealWhenReady(pending, show, () => token === entry);
    }
    /** Stays in an area with unsaved work that may not be left; true when navigation was undone. */
    async function kept(area, view, hash, navKey) {
        if (areaFromHash(location.hash) === area || await view.allowLeave()) return false;
        history.replaceState(null, '', hash);
        renderArea(root, area, true, navKey);
        return true;
    }
    async function restoreArea() {
        if (restoring) return;
        restoring = true;
        try {
            moved();
            if (currentHash(location.hash) !== location.hash) history.replaceState(null, '', currentHash(location.hash));
            if (root.dataset.adminAccess === 'false' && !editorAreas.includes(requestedArea(location.hash))) history.replaceState(null, '', '#content');
            if (await kept('popups', campaigns, campaigns.hash || '#popups') || await kept('funnels', downloads, downloads.hash)
                || await kept('emails', emails, emails.hash) || await kept('appointments', appointments, appointments.hash)
                || await kept('general', customGeneral, '#general')
                || await kept('content', content, content.hash || '#content', navArea(content.hash || '#content', 'content'))) return;
            const area = areaFromHash(location.hash);
            enter(location.hash, !['content', 'popups', 'appointments', 'funnels', 'emails'].includes(area) || root.dataset.area !== area);
        } finally { restoring = false; }
    }
    root.addEventListener('click', async event => {
        const link = event.target.closest('a[data-area]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (root.dataset.adminAccess === 'false' && !editorAreas.includes(link.dataset.area)) return;
        if (!await customGeneral.allowLeave() || !await campaigns.allowLeave() || !await appointments.allowLeave() || !await downloads.allowLeave() || !await emails.allowLeave()) return;
        if (link.dataset.area !== 'content' && !await content.allowLeave()) return;
        const hash = `#${link.dataset.area}`;
        if (location.hash !== hash) history.pushState(null, '', hash);
        enter(hash, true);
    }, { signal });
    root.addEventListener('contentlanguagechange', () => {
        if (areaFromHash(location.hash) === 'popups') campaigns.load(location.hash);
        if (areaFromHash(location.hash) === 'content') content.load(location.hash);
        if (areaFromHash(location.hash) === 'general') customGeneral.load();
        if (areaFromHash(location.hash) === 'blogs') blogs.load();
    }, { signal });
    window.addEventListener('popstate', restoreArea, { signal });
    window.addEventListener('hashchange', restoreArea, { signal });
}

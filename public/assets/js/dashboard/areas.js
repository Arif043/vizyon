export const areas = {
    general: 'Allgemein',
    content: 'Inhalt',
    blogs: 'Blogs',
    popups: 'Popups',
    statistics: 'Statistik',
    users: 'Benutzer und Gruppen',
};

/** Areas that accounts without website management may open. */
export const editorAreas = ['content', 'blogs'];

export function areaFromHash(hash) {
    const key = hash.slice(1).split('/')[0];
    if (key === 'pages') return 'content';
    return Object.hasOwn(areas, key) ? key : 'general';
}

export function renderArea(root, key, focus = false) {
    if (root.dataset?.adminAccess === 'false' && !editorAreas.includes(key)) key = 'content';
    const title = areas[key];
    if (root.dataset) root.dataset.area = key;
    const label = root.querySelector('#mobile-nav-label'); if (label) label.textContent = title;
    root.querySelector('#mobile-nav-toggle')?.setAttribute?.('aria-label', `Bereich wechseln. Aktuell: ${title}`);
    root.querySelector('#area-title').textContent = title;
    document.title = `${title} · Vizyon CMS`;
    root.querySelectorAll('[data-panel]').forEach(panel => { panel.hidden = panel.dataset.panel !== key; });
    root.querySelectorAll('.cms-nav a').forEach(link => {
        if (link.dataset.area === key) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
    if (focus) root.querySelector('#area-title').focus();
}

/** Reflects server-confirmed permissions and safely resolves obsolete deep links. */
export function applyAccess(root, user) {
    const admin = user?.permissions?.manageWebsite ?? !!user?.admin;
    root.dataset.adminAccess = String(admin);
    root.querySelectorAll('.cms-nav a').forEach(link => { link.hidden = !user || !admin && !editorAreas.includes(link.dataset.area); });
    if (user && !admin && !editorAreas.includes(areaFromHash(location.hash))) history.replaceState(null, '', '#content');
}

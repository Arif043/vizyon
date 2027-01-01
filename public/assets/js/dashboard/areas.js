export const areas = {
    general: 'Allgemein',
    content: 'Inhalt',
    blogs: 'Blogs',
    popups: 'Popups',
    funnels: 'Funnels',
    emails: 'E-Mails',
    appointments: 'Termine',
    statistics: 'Statistik',
    users: 'Benutzer und Gruppen',
};

/** Areas that accounts without website management may open. */
export const editorAreas = ['content', 'blogs', 'appointments'];

/** Bookmarks of the section's old name, "#downloads…", as the address of today. */
export const currentHash = hash => hash.replace(/^#downloads(?=$|\/)/, '#funnels');

export function areaFromHash(hash) {
    const key = hash.slice(1).split('/')[0];
    if (key === 'pages') return 'content';
    if (key === 'downloads') return 'funnels';
    return Object.hasOwn(areas, key) ? key : 'general';
}

/** A blog opened from the overview shows in the content panel but stays under "Blogs" in the navigation. */
export function navArea(hash, key = areaFromHash(hash)) {
    return key === 'content' && /^#content\/[a-z][a-z0-9_]{0,79}\/blog(?:\/[^?]*)?\?from=blogs$/.test(hash) ? 'blogs' : key;
}

/** The area that `renderArea` actually shows for a requested one, after permissions and the appointment module. */
export function resolveArea(root, key) {
    if (root.dataset?.adminAccess === 'false' && !editorAreas.includes(key)) return 'content';
    if (key === 'appointments' && root.dataset?.appointments !== 'true') return root.dataset?.adminAccess === 'false' ? 'content' : 'general';
    return key;
}

export function renderArea(root, key, focus = false, nav = key) {
    const resolved = resolveArea(root, key);
    if (resolved !== key) key = nav = resolved;
    const title = areas[nav];
    if (root.dataset) root.dataset.area = key;
    const label = root.querySelector('#mobile-nav-label'); if (label) label.textContent = title;
    root.querySelector('#mobile-nav-toggle')?.setAttribute?.('aria-label', `Bereich wechseln. Aktuell: ${title}`);
    root.querySelector('#area-title').textContent = title;
    document.title = `${title} · Vizyon CMS`;
    root.querySelectorAll('[data-panel]').forEach(panel => { panel.hidden = panel.dataset.panel !== key; });
    root.querySelectorAll('.cms-nav a').forEach(link => {
        if (link.dataset.area === nav) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
    if (focus) root.querySelector('#area-title').focus();
}

/** Reflects server-confirmed permissions and safely resolves obsolete deep links; appointments need the enabled module and permission. */
export function applyAccess(root, user, appointments = false) {
    const admin = user?.permissions?.manageWebsite ?? !!user?.admin;
    root.dataset.adminAccess = String(admin); root.dataset.appointments = String(!!user && appointments);
    root.querySelectorAll('.cms-nav a').forEach(link => { link.hidden = !user || !admin && !editorAreas.includes(link.dataset.area) || link.dataset.area === 'appointments' && !appointments; });
    if (user && !admin && !editorAreas.includes(areaFromHash(location.hash))) history.replaceState(null, '', '#content');
}

export const areas = {
    general: 'Allgemein',
    content: 'Inhalt',
    popups: 'Popups',
    statistics: 'Statistik',
    users: 'Benutzer und Gruppen',
    settings: 'Einstellungen',
};

export function areaFromHash(hash) {
    const key = hash.slice(1).split('/')[0];
    if (key === 'pages') return 'content';
    return Object.hasOwn(areas, key) ? key : 'general';
}

export function renderArea(root, key, focus = false) {
    const title = areas[key];
    root.querySelector('#area-title').textContent = title;
    document.title = `${title} · Vizyon CMS`;
    root.querySelectorAll('[data-panel]').forEach(panel => { panel.hidden = panel.dataset.panel !== key; });
    root.querySelectorAll('.cms-nav a').forEach(link => {
        if (link.dataset.area === key) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
    if (focus) root.querySelector('#area-title').focus();
}

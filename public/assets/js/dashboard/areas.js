export const areas = {
    general: ['Allgemein', 'Die Grundlage für deinen Webauftritt.'],
    pages: ['Seiten', 'Deine Inhalte. Klar strukturiert.'],
    statistics: ['Statistik', 'Deine Website im Blick.'],
    users: ['Benutzer und Gruppen', 'Gemeinsam an deinen Inhalten arbeiten.'],
    settings: ['Einstellungen', 'Die technische Grundlage deines CMS.'],
};

export function areaFromHash(hash) {
    const key = hash.slice(1);
    return Object.hasOwn(areas, key) ? key : 'general';
}

export function renderArea(root, key, focus = false) {
    const [title, description] = areas[key];
    root.querySelector('#area-title').textContent = title;
    root.querySelector('#area-description').textContent = description;
    root.querySelector('#current-area').textContent = title;
    document.title = `${title} · Vizyon CMS`;
    root.querySelectorAll('[data-panel]').forEach(panel => { panel.hidden = panel.dataset.panel !== key; });
    root.querySelectorAll('.cms-nav a').forEach(link => {
        if (link.dataset.area === key) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
    if (focus) root.querySelector('#area-title').focus();
}

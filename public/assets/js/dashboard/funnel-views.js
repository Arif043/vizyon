/** Which parts of the section a route shows. */
import { renderLadder } from './funnel-ladder.js';
import { renderList } from './funnel-list.js';

const LIST_DAYS = 30;

/** Shows the view of a route; `area` is the section controller. */
export function renderViews(area, route, focus = false) {
    const views = { list, ladder: list, new: chooser, form, contacts, funnel };
    return views[route.view](area, route, focus);
}

function visible(area, ...names) {
    for (const name of ['list', 'new', 'editor', 'contacts-view', 'detail']) area.get(name).hidden = !names.includes(name);
}

async function list(area, route, focus) {
    const cache = await area.funnelData(LIST_DAYS);
    if (!cache) return visible(area);
    visible(area, 'list');
    renderList(area.get, cache.funnels, area.data.funnels);
    const ladder = route.view === 'ladder';
    if (ladder) renderLadder(area.get('ladder'), cache.funnels);
    area.get('ladder').hidden = !ladder;
    area.get('list-main').hidden = ladder;
    for (const [name, on] of [['list-tab-list', !ladder], ['list-tab-ladder', ladder]]) {
        if (on) area.get(name).setAttribute('aria-current', 'page'); else area.get(name).removeAttribute('aria-current');
    }
    if (focus) area.get('list-title').focus();
}

function chooser(area, route, focus) {
    visible(area, 'new');
    if (focus) area.get('new-title').focus();
}

function form(area, route, focus) {
    const funnel = area.data.funnels.find(item => item.id === route.id);
    if (route.id && !funnel) return missing(area);
    if (funnel?.requiresEmail && route.mode === 'free') return redirect(area, `#funnels/${funnel.id}/settings`);
    visible(area, 'editor');
    area.editor.render(area.data, { mode: route.mode, funnel: funnel ?? null, signUp: funnel?.newsletterOnly ?? ['newsletter', 'application', 'sale'].includes(route.kind), application: funnel?.application ?? route.kind === 'application', sale: funnel?.sale ?? route.kind === 'sale' });
    if (focus) area.get('title').focus();
}

function contacts(area, route) {
    visible(area, 'contacts-view');
    const funnel = area.data.funnels.find(item => item.id === route.id);
    return area.contacts.open(route.id, funnel?.title ?? '');
}

async function funnel(area, route, focus) {
    const funnel = area.data.funnels.find(item => item.id === route.id);
    if (funnel && !funnel.requiresEmail) return redirect(area, `#funnels/free/${funnel.id}`);
    const cache = await area.funnelData(area.days);
    if (!cache) return;
    const found = cache.funnels.find(item => item.id === route.id);
    if (!found) return missing(area);
    const editing = route.section === 'offer' || route.section === 'page';
    visible(area, 'detail', ...(editing ? ['editor'] : []));
    area.funnels.show(route, found);
    if (editing) area.editor.render(area.data, { mode: route.section, funnel, signUp: funnel.newsletterOnly === true, application: funnel.application === true, sale: funnel.sale === true });
    else area.editor.dirty = false;
    area.contacts.count(route.id, area.funnels.get('contacts'));
    if (focus) area.funnels.get(route.step ? 'panel-title' : 'name')?.focus();
}

function redirect(area, hash) {
    history.replaceState(null, '', hash);
    return area.show(hash);
}

function missing(area) {
    visible(area);
    area.error(Object.assign(new Error('Diesen Funnel oder Download gibt es nicht mehr.'), { status: 404 }));
}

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
    for (const name of ['list', 'new', 'editor', 'contacts', 'detail']) area.get(name).hidden = !names.includes(name);
}

async function list(area, route, focus) {
    const cache = await area.funnelData(LIST_DAYS);
    if (!cache) return visible(area);
    visible(area, 'list');
    renderList(area.get, cache.funnels, area.data.offers);
    const ladder = route.view === 'ladder';
    if (ladder) renderLadder(area.get('ladder'), cache.funnels);
    area.get('ladder').hidden = !ladder;
    area.get('list-main').hidden = ladder;
    for (const [name, on] of [['tab-list', !ladder], ['tab-ladder', ladder]]) {
        if (on) area.get(name).setAttribute('aria-current', 'page'); else area.get(name).removeAttribute('aria-current');
    }
    if (focus) area.get('list-title').focus();
}

function chooser(area, route, focus) {
    visible(area, 'new');
    if (focus) area.get('new-title').focus();
}

function form(area, route, focus) {
    const offer = area.data.offers.find(item => item.id === route.id);
    if (route.id && !offer) return missing(area);
    if (offer?.requiresEmail && route.mode === 'free') return redirect(area, `#funnels/${offer.id}/settings`);
    visible(area, 'editor');
    area.offers.render(area.data, { mode: route.mode, offer: offer ?? null, signUp: offer?.newsletterOnly ?? ['newsletter', 'application', 'sale'].includes(route.kind), application: offer?.application ?? route.kind === 'application', sale: offer?.sale ?? route.kind === 'sale' });
    if (focus) area.get('title').focus();
}

function contacts(area, route) {
    visible(area, 'contacts');
    const offer = area.data.offers.find(item => item.id === route.id);
    return area.contacts.open(route.id, offer?.title ?? '');
}

async function funnel(area, route, focus) {
    const offer = area.data.offers.find(item => item.id === route.id);
    if (offer && !offer.requiresEmail) return redirect(area, `#funnels/free/${offer.id}`);
    const cache = await area.funnelData(area.days);
    if (!cache) return;
    const found = cache.funnels.find(item => item.id === route.id);
    if (!found) return missing(area);
    const editing = route.section === 'offer' || route.section === 'page';
    visible(area, 'detail', ...(editing ? ['editor'] : []));
    area.funnels.show(route, found);
    if (editing) area.offers.render(area.data, { mode: route.section, offer, signUp: offer.newsletterOnly === true, application: offer.application === true, sale: offer.sale === true });
    else area.offers.dirty = false;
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

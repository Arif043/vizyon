/** One funnel: header, hints, the chain, the panel of the selected step and the "Versand" settings, on a draft that each panel saves. */
import { FunnelSave } from './funnel-save.js';
import { FunnelMoney } from './funnel-money-save.js';
import { reason, verdictBadge } from './funnel-money.js';
import { resultPanel } from './funnel-panel-result.js';
import { el, link } from './funnel-dom.js';
import { renderChain } from './funnel-chain.js';
import { issues } from './funnel-issues.js';
import { nodeOf } from './funnel-model.js';
import { hooksPart } from './funnel-panel-hooks.js';
import { followUpPanel } from './funnel-panel-followup.js';
import { formPanel, goalPanel, signupPanel, thanksPanel } from './funnel-panel-pages.js';
import { sourcesPanel } from './funnel-panel-sources.js';
import { shippingPanel } from './funnel-shipping.js';
import { ladderPanel } from './funnel-panel-ladder.js';
import { afterPanel } from './funnel-panel-after.js';
import { APPLICATION_PANELS } from './funnel-panel-application.js';
import { SALE_PANELS } from './funnel-panel-sale.js';

const PANELS = {
    sources: ['Quellen', sourcesPanel], hooks: ['Aufhänger', hooksPart], form: ['Formular', formPanel],
    signup: ['Nach dem Eintragen', signupPanel],
    thanks: ['Dankeseite', thanksPanel], goal: ['Ziel', goalPanel], followup: ['Follow-up', followUpPanel], after: ['Danach', afterPanel], result: ['Ergebnis', resultPanel], ...APPLICATION_PANELS,
};
/** What comes from the server and is never edited in the draft. */
const FRESH = ['stats', 'booked', 'clicks', 'hookStats', 'newsletter', 'emails', 'pageChoices', 'bridgeChoices', 'mailClicks', 'targets', 'transitions', 'economics'];
const SETTINGS = { shipping: ['Versand', shippingPanel], ladder: ['Wertleiter', ladderPanel] };

export class FunnelDetail {
    #root; #owner; #funnel = null; #route = {}; #source = ''; #errors = {};
    #saving = new FunnelSave(this);
    #money = new FunnelMoney(this);

    /** The draft the panels change; null before a funnel is shown. */
    draft = null;
    /** Whether the draft holds unsaved changes. */
    dirty = false;

    /** Bind the view; `owner` gives the API, the area lookup and what happens after saving. */
    constructor(root, owner) {
        this.#root = root;
        this.#owner = owner;
        this.get('period').addEventListener('change', () => owner.period(Number(this.get('period').value)));
        this.get('untrace').addEventListener('click', () => this.trace(''));
    }

    get saving() { return this.#saving.busy; }
    get owner() { return this.#owner; }
    get route() { return this.#route; }
    /** Unsaved changes of the chain or of the costs. */
    get unsaved() { return this.dirty || this.#money.changed; }

    /** Element `#funnel-<name>` of the view. */
    get(name) { return this.#root.querySelector(`#funnel-${name}`); }

    /** Draws a funnel for a route {id, step, section}; a draft with changes keeps its values and gets fresh numbers. */
    show(route, funnel) {
        if (route.id !== this.#route.id) { this.#source = ''; this.discard(); }
        this.#route = route;
        this.#funnel = funnel;
        if (!this.dirty || !this.draft) this.draft = structuredClone(funnel);
        else Object.assign(this.draft, Object.fromEntries(FRESH.map(key => [key, funnel[key]])));
        this.#header();
        this.draw();
    }

    /** Drops unsaved changes. */
    discard() {
        this.dirty = false;
        this.#money.discard();
        this.#errors = {};
        this.draft = this.#funnel && structuredClone(this.#funnel);
    }

    /** Forget everything. */
    reset() {
        this.#funnel = this.draft = null;
        this.#route = {};
        this.#source = '';
        this.dirty = false;
        this.#money.discard();
    }

    /** Takes the stored funnel after a save. */
    saved(funnel) {
        this.dirty = false;
        [this.#errors, this.#funnel, this.draft] = [{}, funnel, structuredClone(funnel)];
        this.#header();
        this.draw();
    }

    /** Takes the stored costs and their numbers; unsaved changes of the chain stay. */
    spent(id, economics) {
        if (this.#funnel?.id !== id) return;
        this.#funnel.economics = this.draft.economics = economics;
        this.#owner.spent(id, economics);
        this.draw();
    }

    /** Shows the server's field errors in the open panel. */
    rejected(errors) {
        this.#errors = errors;
        this.draw();
    }

    /** Follows one source through the chain, or all of them with "". */
    trace(id) {
        this.#source = id;
        this.draw();
    }

    /** Applies a change to the draft; `redraw` rebuilds the panel when controls appear or disappear. */
    edit(change, redraw = false) {
        change();
        this.dirty = true;
        const note = this.get('dirty');
        if (note) note.hidden = false;
        if (redraw) this.draw(); else this.#overview();
    }

    /** Redraws everything from the draft. */
    draw() {
        const settings = this.#route.section !== '';
        this.get('overview').hidden = settings;
        this.get('settings').hidden = !settings;
        for (const name of ['offer', 'page', 'shipping', 'ladder']) this.#tab(name);
        const extra = SETTINGS[this.#route.section];
        this.get('shipping').hidden = !extra;
        if (settings) return extra ? this.#panel(this.get('shipping'), ...extra) : undefined;
        this.#overview();
        const [title, build] = (this.draft.sale && SALE_PANELS[this.#route.step]) || PANELS[this.#route.step] || [];
        this.get('panel').hidden = !build;
        this.get('placeholder').hidden = Boolean(build);
        if (build) this.#panel(this.get('panel'), title, build);
        else this.get('panel').replaceChildren();
    }

    #overview() {
        if (this.#route.section !== '' || !this.draft) return;
        renderChain(this.get('chain'), this.draft, { source: this.#source, selected: this.#route.step });
        this.#hints();
        this.#result();
        const traced = nodeOf(this.draft, this.#source);
        this.get('traced').hidden = !traced;
        this.get('traced-name').textContent = traced ? `Alle Zahlen nur für die Quelle „${traced.title}“.` : '';
    }

    /** The verdict above the chain, linking to the numbers behind it. */
    #result() {
        const { economics } = this.draft;
        const line = this.get('verdict');
        line.hidden = !economics;
        if (!economics) return;
        line.setAttribute('href', `#funnels/${this.draft.id}/result`);
        line.replaceChildren(el('strong', '', 'Ergebnis'), verdictBadge(economics.summary.verdict), el('span', '', reason(economics.summary, economics)));
    }

    #header() {
        this.get('name').textContent = this.draft.name;
        this.get('state').hidden = this.draft.published;
        this.get('contacts').setAttribute('href', `#funnels/${this.draft.id}/contacts`);
        this.get('gear').setAttribute('href', `#funnels/${this.draft.id}/settings`);
    }

    #tab(name) {
        const tab = this.get(`tab-${name}`);
        tab.setAttribute('href', `#funnels/${this.#route.id}/settings/${name}`);
        if (this.#route.section === name) tab.setAttribute('aria-current', 'page'); else tab.removeAttribute('aria-current');
    }

    #hints() {
        const found = issues(this.draft, this.#errors);
        const line = this.get('hints');
        line.toggleAttribute('data-warning', found.length > 0);
        if (!found.length) return line.replaceChildren(el('span', '', 'Der Funnel ist vollständig.'));
        const target = item => (['shipping', 'ladder'].includes(item.step) ? `settings/${item.step}` : item.step);
        const entry = item => (item.step ? link(item.text, `#funnels/${this.draft.id}/${target(item)}`, 'funnel-hint') : el('span', 'funnel-hint', item.text));
        const parts = [el('strong', '', `${found.length} ${found.length === 1 ? 'Hinweis' : 'Hinweise'}:`), entry(found[0])];
        if (found.length > 1) {
            const more = el('details', 'funnel-details');
            more.append(el('summary', '', `${found.length - 1} weitere`), ...found.slice(1).map(entry));
            parts.push(more);
        }
        line.replaceChildren(...parts);
    }

    #panel(root, title, build) {
        const active = root.contains?.(document.activeElement) ? document.activeElement.id : '';
        const heading = el('h3', '', title);
        heading.id = 'funnel-panel-title';
        heading.tabIndex = -1;
        const ctx = { funnel: this.draft, errors: this.#errors, source: this.#source, api: this.#owner.api,
            edit: (change, redraw) => this.edit(change, redraw), redraw: () => this.draw(), trace: id => this.trace(id),
            money: () => this.#money.read(this.draft), saveMoney: () => this.#money.save(),
            touch: redraw => { this.#money.state.changed = true; if (redraw) this.draw(); } };
        const actions = build === resultPanel || build.readOnly ? [] : this.#saving.actions();
        root.replaceChildren(heading, ...build(ctx), ...actions);
        if (active) root.querySelector(`#${CSS.escape(active)}`)?.focus({ preventScroll: true });
    }
}

/** One funnel: header, hints, the chain, the panel of the selected step and the "Versand" settings, on a draft that each panel saves. */
import { FunnelSave } from './funnel-save.js';
import { el, link } from './funnel-dom.js';
import { renderChain } from './funnel-chain.js';
import { issues } from './funnel-issues.js';
import { nodeOf } from './funnel-model.js';
import { followUpPanel } from './funnel-panel-followup.js';
import { formPanel, goalPanel, signupPanel, thanksPanel } from './funnel-panel-pages.js';
import { sourcesPanel } from './funnel-panel-sources.js';
import { shippingPanel } from './funnel-shipping.js';

const PANELS = {
    sources: ['Quellen', sourcesPanel], form: ['Formular', formPanel], signup: ['Nach dem Eintragen', signupPanel],
    thanks: ['Dankeseite', thanksPanel], goal: ['Ziel', goalPanel], followup: ['Follow-up', followUpPanel],
};

export class FunnelDetail {
    #root; #owner; #funnel = null; #route = {}; #source = ''; #errors = {};
    #saving = new FunnelSave(this);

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

    /** Element `#funnel-<name>` of the view. */
    get(name) { return this.#root.querySelector(`#funnel-${name}`); }

    /** Draws a funnel for a route {id, step, section}; a draft with changes keeps its values and gets fresh numbers. */
    show(route, funnel) {
        if (route.id !== this.#route.id) { this.#source = ''; this.discard(); }
        this.#route = route;
        this.#funnel = funnel;
        if (!this.dirty || !this.draft) this.draft = structuredClone(funnel);
        else Object.assign(this.draft, { stats: funnel.stats, booked: funnel.booked, clicks: funnel.clicks, hookStats: funnel.hookStats, newsletter: funnel.newsletter });
        this.#header();
        this.draw();
    }

    /** Drops unsaved changes. */
    discard() {
        this.dirty = false;
        this.#errors = {};
        this.draft = this.#funnel && structuredClone(this.#funnel);
    }

    /** Forget everything, for a new session. */
    reset() {
        this.#funnel = this.draft = null;
        this.#route = {};
        this.#source = '';
        this.dirty = false;
    }

    /** Takes the stored funnel after a save. */
    saved(funnel) {
        this.dirty = false;
        this.#errors = {};
        this.#funnel = funnel;
        this.draft = structuredClone(funnel);
        this.#header();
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
        for (const name of ['offer', 'page', 'shipping']) this.#tab(name);
        this.get('shipping').hidden = this.#route.section !== 'shipping';
        if (settings) return this.#route.section === 'shipping' ? this.#panel(this.get('shipping'), 'Versand', shippingPanel) : undefined;
        this.#overview();
        const [title, build] = PANELS[this.#route.step] ?? [];
        this.get('panel').hidden = !build;
        this.get('placeholder').hidden = Boolean(build);
        if (build) this.#panel(this.get('panel'), title, build);
        else this.get('panel').replaceChildren();
    }

    #overview() {
        if (this.#route.section !== '' || !this.draft) return;
        renderChain(this.get('chain'), this.draft, { source: this.#source, selected: this.#route.step });
        this.#hints();
        const traced = nodeOf(this.draft, this.#source);
        this.get('traced').hidden = !traced;
        this.get('traced-name').textContent = traced ? `Alle Zahlen nur für die Quelle „${traced.title}“.` : '';
    }

    #header() {
        this.get('name').textContent = this.draft.name;
        this.get('state').hidden = this.draft.published;
        this.get('contacts').setAttribute('href', `#downloads/${this.draft.id}/contacts`);
        this.get('gear').setAttribute('href', `#downloads/${this.draft.id}/settings`);
    }

    #tab(name) {
        const tab = this.get(`tab-${name}`);
        tab.setAttribute('href', `#downloads/${this.#route.id}/settings/${name}`);
        if (this.#route.section === name) tab.setAttribute('aria-current', 'page'); else tab.removeAttribute('aria-current');
    }

    #hints() {
        const found = issues(this.draft, this.#errors);
        const line = this.get('hints');
        line.toggleAttribute('data-warning', found.length > 0);
        if (!found.length) return line.replaceChildren(el('span', '', 'Der Funnel ist vollständig.'));
        const target = item => (item.step === 'shipping' ? 'settings/shipping' : item.step);
        const entry = item => (item.step ? link(item.text, `#downloads/${this.draft.id}/${target(item)}`, 'funnel-hint') : el('span', 'funnel-hint', item.text));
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
        const ctx = { funnel: this.draft, errors: this.#errors, source: this.#source,
            edit: (change, redraw) => this.edit(change, redraw), trace: id => this.trace(id) };
        root.replaceChildren(heading, ...build(ctx), ...this.#saving.actions());
        if (active) root.querySelector(`#${CSS.escape(active)}`)?.focus({ preventScroll: true });
    }
}

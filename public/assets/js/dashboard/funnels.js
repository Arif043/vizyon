/** Tab "Funnels": one funnel as a diagram with the numbers on every step; loading, error with retry, empty and success states. */
import { FunnelCanvas } from './funnel-canvas.js';
import { addNode, addable, change, removeNode, serialize } from './funnel-edit.js';
import { bottleneck, totals } from './funnel-flow.js';
import { FunnelInspector } from './funnel-inspector.js';
import { issues, nodeOf } from './funnel-rules.js';
import { renderSteps } from './funnel-steps.js';
import { snackbar } from './snackbar.js';

const PATH = '/api/v1/admin/funnels';

export class Funnels {
    #root; #api; #canvas; #inspector; #funnels = []; #funnel = null; #source = ''; #selected = ''; #hint = ''; #errors = {}; #days = 30; #run = 0;

    /** Whether the diagram holds unsaved changes. */
    dirty = false;
    /** Whether a save is on its way. */
    saving = false;

    /** Bind the tab to its markup and the dashboard API. */
    constructor(root, api) {
        this.#root = root;
        this.#api = api;
        this.#canvas = new FunnelCanvas(this.#find('canvas'), { select: id => this.#select(id), connect: (from, to) => this.#connect(from, to), moved: () => this.#touch(), status: text => this.#status(text) });
        this.#inspector = new FunnelInspector(this.#find('inspector'), { change: (node, key, value) => this.#change(node, key, value), connect: (from, to) => this.#connect(from, to),
            disconnect: edge => this.#edit(() => { this.#funnel.edges = this.#funnel.edges.filter(other => other !== edge); }), remove: node => this.#remove(node), close: () => this.#select('') });
        this.#find('choice').addEventListener('change', event => this.#open(event.target.value));
        this.#find('trace').addEventListener('change', event => { this.#source = event.target.value; this.#draw(); });
        this.#find('period').addEventListener('change', event => { this.#days = Number(event.target.value); this.load(); });
        this.#find('retry').addEventListener('click', () => this.load());
        this.#find('save').addEventListener('click', () => this.save());
        this.#find('add').addEventListener('click', event => this.#add(event.target.closest('[data-add]')?.dataset.add));
        this.#find('steps').addEventListener('click', event => this.#select(event.target.closest('[data-id]')?.dataset.id ?? ''));
    }

    /** Load the funnels; unsaved changes stay and only the numbers are refreshed. */
    async load() {
        const run = ++this.#run;
        if (!this.dirty) this.#state('loading');
        let loaded;
        try { loaded = (await this.#api.request(`${PATH}?days=${this.#days}`)).funnels; } catch (error) { return run === this.#run && !this.dirty && this.#fail(error); }
        if (run !== this.#run) return;
        if (this.dirty) return this.#numbers(loaded);
        this.#funnels = loaded;
        if (!loaded.length) return this.#state('empty');
        this.#find('choice').replaceChildren(...loaded.map(funnel => new Option(funnel.name, funnel.id)));
        this.#state('work');
        this.#open((loaded.find(funnel => funnel.id === this.#funnel?.id) ?? loaded[0]).id, true);
    }

    /** Save the open funnel; field errors land on their steps. */
    async save() {
        if (this.saving || !this.#funnel) return;
        this.saving = true;
        this.#busy(true);
        try {
            const saved = (await this.#api.request(`${PATH}/${this.#funnel.id}?days=${this.#days}`, serialize(this.#funnel))).funnel;
            this.#funnels = this.#funnels.map(funnel => (funnel.id === saved.id ? saved : funnel));
            this.dirty = false;
            this.#errors = {};
            this.#open(saved.id, true);
            snackbar.show('Funnel gespeichert.', this.#find('status'));
        } catch (error) { this.#rejected(error); } finally { this.saving = false; this.#busy(false); }
    }

    /** Drop unsaved changes, so the next load starts fresh. */
    discard() {
        this.dirty = false;
        this.#errors = {};
    }

    /** Forget everything, for a new session. */
    reset() {
        ++this.#run;
        this.discard();
        this.#funnels = [];
        this.#funnel = null;
    }

    #find(name) {
        return this.#root.querySelector(`#funnel-${name}`);
    }

    #state(name) {
        for (const part of ['loading', 'error', 'empty', 'work']) this.#find(part).hidden = part !== name;
    }

    #fail(error) {
        this.#find('error-message').textContent = error.message || 'Die Funnels konnten nicht geladen werden.';
        this.#state('error');
    }

    #busy(flag) {
        this.#find('save').disabled = flag;
        this.#root.setAttribute('aria-busy', String(flag));
        if (flag) this.#status('Wird gespeichert …');
    }

    #rejected(error) {
        this.#errors = error.fields ?? {};
        const reload = error.status === 409 ? ' Lade die Seite neu, um den aktuellen Stand zu sehen.' : '';
        this.#draw(true);
        this.#status(`${error.message || 'Speichern fehlgeschlagen.'}${reload}`, true);
        this.#find('status').focus();
    }

    #numbers(loaded) {
        for (const funnel of this.#funnels) Object.assign(funnel, pick(loaded.find(other => other.id === funnel.id)));
        this.#draw(true);
    }

    #open(id, keep = false) {
        this.#funnel = this.#funnels.find(funnel => funnel.id === id);
        this.#find('choice').value = id;
        if (!keep || !nodeOf(this.#funnel, this.#selected)) this.#selected = '';
        if (!nodeOf(this.#funnel, this.#source)) this.#source = '';
        this.#hint = '';
        this.#draw(true);
    }

    #view() {
        const sum = totals(this.#funnel, this.#source);
        const booked = Object.entries(this.#funnel.booked ?? {}).reduce((all, [source, count]) => all + (!this.#source || source === this.#source ? count : 0), 0);
        return { totals: sum, booked, issues: issues(this.#funnel, this.#errors), bottleneck: bottleneck(this.#funnel, sum), selected: this.#selected, source: this.#source, days: this.#days, errors: this.#errors };
    }

    #draw(panel = false) {
        const view = this.#view();
        const free = addable(this.#funnel);
        this.#canvas.render(this.#funnel, view);
        renderSteps(this.#find('steps'), this.#funnel, view);
        for (const button of this.#find('add').querySelectorAll('[data-add]')) button.disabled = !free[button.dataset.add];
        this.#trace();
        this.#find('dirty').hidden = !this.dirty;
        this.#status(this.#hint);
        if (panel) this.#inspector.render(this.#funnel, nodeOf(this.#funnel, this.#selected), view);
    }

    #trace() {
        const sources = this.#funnel.nodes.filter(node => node.type === 'source');
        this.#find('trace').replaceChildren(new Option('Alle Quellen', ''), ...sources.map(node => new Option(node.title, node.id)));
        this.#find('trace').value = this.#source;
    }

    #status(text, failed = false) {
        this.#hint = failed ? '' : text;
        const found = issues(this.#funnel, this.#errors);
        const first = [...found.global, ...Object.values(found.byNode).flat()][0];
        const state = found.total === 0 ? 'Der Funnel ist vollständig.' : `${found.total} ${found.total === 1 ? 'Hinweis' : 'Hinweise'}: ${first}`;
        this.#find('status').textContent = text || state;
        this.#find('status').toggleAttribute('data-warning', failed || (!text && found.total > 0));
    }

    #select(id) {
        this.#selected = id;
        this.#draw(true);
        if (id && this.#find('canvas').offsetParent === null) this.#find('inspector').scrollIntoView({ block: 'start' });
    }

    #touch() {
        this.dirty = true;
        this.#find('dirty').hidden = false;
    }

    #edit(action, panel = true) {
        action();
        this.#touch();
        this.#draw(panel);
    }

    #connect(from, to) {
        this.#hint = '';
        this.#edit(() => this.#funnel.edges.push({ from, to }));
    }

    #remove(node) {
        if (!removeNode(this.#funnel, node)) return;
        this.#selected = '';
        if (this.#source === node.id) this.#source = '';
        this.#edit(() => {});
    }

    #add(type) {
        if (!type || !addable(this.#funnel)[type]) return;
        this.#edit(() => { this.#selected = addNode(this.#funnel, type).id; });
    }

    #change(node, key, value) {
        delete this.#errors[`${node.id}.${key}`];
        this.#edit(() => change(node, key, value), key === 'kind');
        if (this.#find('inspector-title')) this.#find('inspector-title').textContent = node.title;
    }
}

function pick(fresh) {
    return fresh ? { stats: fresh.stats, booked: fresh.booked, test: fresh.test } : {};
}

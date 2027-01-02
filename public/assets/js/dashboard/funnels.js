/** One funnel on one page: header, the path of Bausteine and the fields of the selected one. */
import { FunnelSave } from './funnel-save.js';
import { FunnelMoney } from './funnel-money-save.js';
import { FunnelPageEditor } from './funnel-page-editor.js';
import { button, el } from './funnel-dom.js';
import { dialogs } from './action-dialog.js';
import { renderPath } from './funnel-path-view.js';
import { NAMES, PAGE_ROLE, bausteine } from './funnel-path.js';
import { hooksOf } from './funnel-hooks.js';
import { isReadOnly, sectionsOf } from './funnel-sections.js';
import { composePanel } from './funnel-compose.js';
import { nodeOf } from './funnel-model.js';

/** What comes from the server and is never edited in the draft. */
const FRESH = ['version', 'published', 'name', 'pages', 'roles', 'media', 'stats', 'booked', 'clicks', 'hookStats', 'newsletter', 'emails', 'mailClicks', 'targets', 'transitions', 'economics'];

export class FunnelDetail {
    #root; #owner; #funnel = null; #record = null; #route = {}; #source = ''; #errors = {}; #added = ''; #slot; #templates = {};
    #saving = new FunnelSave(this);
    #money = new FunnelMoney(this);
    #editor = new FunnelPageEditor(() => this.#changed());

    draft = null;
    /** Whether the draft of the steps holds unsaved changes. */
    dirty = false;
    version = 0;

    constructor(root, owner) {
        this.#root = root;
        this.#owner = owner;
        this.#slot = this.get('form-slot');
        this.get('period').addEventListener('change', () => owner.period(Number(this.get('period').value)));
        this.get('untrace').addEventListener('click', () => this.trace(''));
        this.get('publish').addEventListener('change', () => this.#header('published', this.get('publish').checked));
        this.get('title-input').addEventListener('change', () => this.#header('heading', this.get('title-input').value));
        this.get('remove').addEventListener('click', () => this.form.remove());
        this.get('save-baustein').addEventListener('click', () => this.save());
        this.get('drop').addEventListener('click', () => this.#drop());
    }

    get saving() { return this.#saving.busy; }
    get owner() { return this.#owner; }
    get route() { return this.#route; }
    get editor() { return this.#editor; } get form() { return this.#owner.editor; }
    get unsaved() { return this.dirty || this.#editor.dirty || this.#money.changed; }

    /** Element `#funnel-<name>` of the view. */
    get(name) { return this.#root.querySelector(`#funnel-${name}`); }

    /** Draws a funnel for a route {id, step}; `record` is the funnel as the form edits it. */
    show(route, funnel, record, templates) {
        if (route.id !== this.#route.id) { this.#source = ''; this.#added = ''; this.discard(); }
        this.#route = route;
        [this.#funnel, this.#record, this.#templates] = [funnel, record, templates];
        this.version = funnel.version;
        if (!this.dirty || !this.draft) this.draft = structuredClone(funnel);
        else Object.assign(this.draft, Object.fromEntries(FRESH.map(key => [key, funnel[key]])));
        this.get('title-input').value = this.draft.name;
        this.get('publish').checked = this.draft.published;
        this.get('contacts').setAttribute('href', `#funnels/${this.draft.id}/contacts`);
        this.draw();
    }

    discard() {
        this.dirty = false;
        this.#editor.discard();
        this.#money.discard();
        this.#errors = {};
        this.draft = this.#funnel && structuredClone(this.#funnel);
    }

    reset() {
        this.#funnel = this.draft = null;
        this.#route = {};
        this.#source = '';
        this.dirty = false;
        this.#editor.discard();
        this.#money.discard();
    }

    save() { return this.#saving.save(); }
    stored(version) { this.version = this.draft.version = version; }
    refresh() { return this.#owner.refresh(); }

    /** Takes the stored costs and their numbers; unsaved changes of the funnel stay. */
    spent(id, economics) {
        if (this.#funnel?.id !== id) return;
        this.#funnel.economics = this.draft.economics = economics;
        this.#owner.spent(id, economics);
        this.draw();
    }

    /** Shows the errors of a refused draft; the tab of a refused variant opens. */
    rejected(errors) {
        this.#errors = errors;
        const index = Object.keys(errors).map(key => /^optin\.hooks\.(\d+)\./.exec(key)?.[1]).find(Boolean);
        const hook = index === undefined ? null : hooksOf(this.draft)[Number(index)];
        this.draw();
        if (hook) this.#editor.select(hook.id);
    }
    trace(id) { this.#source = id; this.draw(); }

    working(text) { this.report(text); this.get('save-baustein').disabled = true; }

    report(text, failed = false) {
        const result = this.get('result');
        result.textContent = text;
        result.className = failed ? 'field-error' : 'general-hint';
        result.setAttribute('role', failed ? 'alert' : 'status');
        this.get('save-baustein').disabled = this.saving;
    }

    edit(change, redraw = false) {
        change();
        this.dirty = true;
        this.#changed();
        if (redraw) this.draw(); else this.#path();
    }

    /** The open Baustein: the one of the route, else the first with a warning (an open goal can wait), else the form. */
    get selected() {
        const list = bausteine(this.draft, { added: this.#added });
        const found = list.find(item => item.key === this.#route.step);
        return (found ?? list.find(item => item.warning && item.key !== 'goal') ?? list.find(item => ['optin', 'sales'].includes(item.key))).key;
    }

    draw() {
        if (!this.draft) return;
        const key = this.selected;
        this.#path();
        const traced = nodeOf(this.draft, this.#source);
        this.get('traced').hidden = !traced;
        this.get('traced-name').textContent = traced ? `Alle Zahlen nur für die Quelle „${traced.title}“.` : '';
        this.#fields(key);
    }

    #path() {
        renderPath(this.get('path'), this.draft, { selected: this.selected, source: this.#source, added: this.#added, add: extra => this.#add(extra) });
    }

    #changed() { this.get('dirty').hidden = !(this.unsaved || this.form.dirty); }

    #fields(key) {
        const { panels, form } = sectionsOf(this.draft, key);
        const active = this.get('panel').contains?.(document.activeElement) ? document.activeElement.id : '';
        this.get('block-title').textContent = NAMES[key];
        const role = PAGE_ROLE[key];
        const context = this.#context();
        if (role) this.#editor.show(this.draft, role, this.#templates, context);
        context.variants = this.#editor.body;
        composePanel(this.get('panel'), { editor: this.#editor, slot: this.#slot, role, key, panels, form, context });
        this.form.parts(this.#record, form, this.#slot);
        this.get('drop').hidden = !['welcome', 'upsell', 'downsell'].includes(key);
        this.get('save-baustein').hidden = !role && !form.length && panels.every(([, build]) => isReadOnly(build));
        this.#changed();
        if (active) this.get('panel').querySelector(`#${CSS.escape(active)}`)?.focus({ preventScroll: true });
    }

    #context() {
        return { funnel: this.draft, errors: this.#errors, source: this.#source, api: this.#owner.api,
            edit: (change, redraw) => this.edit(change, redraw), redraw: () => this.draw(), trace: id => this.trace(id),
            money: () => this.#money.read(this.draft), saveMoney: () => this.#money.save(),
            touch: redraw => { this.#money.state.changed = true; if (redraw) this.draw(); } };
    }

    async #header(name, value) {
        this.form.set(name, value);
        if (!await this.save()) this.get('publish').checked = this.draft.published;
    }

    /** Optional pages are created at once with a free address; the offer after signing up is just its fields. */
    async #add(key) {
        if (key === 'welcome') { this.#added = key; return this.#owner.open(`#funnels/${this.draft.id}/${key}`); }
        if (!await this.#owner.allowLeave()) return;
        await this.#page(key, { version: this.version }, `#funnels/${this.draft.id}/${key}`);
    }

    async #drop() {
        const key = this.selected;
        if (!await dialogs.confirm(`„${NAMES[key]}“ entfernen? Die Inhalte gehen verloren.`)) return;
        this.discard();
        if (key !== 'welcome') return this.#page(`${key}/delete`, { version: this.version }, `#funnels/${this.draft.id}`);
        this.#added = '';
        this.edit(() => { nodeOf(this.draft, 'welcome').settings = { heading: '', text: '', label: '', url: '' }; });
        if (await this.save()) await this.#owner.open(`#funnels/${this.draft.id}`);
    }

    async #page(path, body, next) {
        this.working('Wird gespeichert …');
        try {
            await this.#owner.api.request(`/api/v1/admin/funnels/${this.draft.id}/pages/${path}`, body);
            this.report('');
            await this.#owner.refresh();
            await this.#owner.open(next);
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await this.#owner.api.session().catch(() => {});
            this.report(error.message || 'Speichern fehlgeschlagen.', true);
        }
    }
}

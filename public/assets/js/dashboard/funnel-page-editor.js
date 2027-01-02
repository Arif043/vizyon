/** The page of one Baustein: template, address and search engine texts once, its fields per variant below. */
import { uploadPayload } from './element-values.js';
import { button, el, field, link } from './funnel-dom.js';
import { hookFields } from './funnel-hook-fields.js';
import { MAX_HOOKS, addHook, hooksOf, removeHook } from './funnel-hooks.js';
import { NAMES } from './funnel-names.js';
import { FunnelPageFields } from './funnel-page-fields.js';
import { VARIANT_ROLES, entryRole, templateChoices, templateKey } from './funnel-page-values.js';
import { variantTabs } from './funnel-variant-tabs.js';

const PREFIX = 'funnel-page';

export class FunnelPageEditor {
    #head; #body; #funnel = null; #templates = {}; #role = ''; #key = ''; #hook = ''; #ctx = null; #errors = {};
    #fields = new FunnelPageFields();

    /** The edited page; null while no page is shown. */
    value = null;
    dirty = false;

    /** `changed` is called after every edit. */
    constructor(changed) {
        this.#head = el('div', 'funnel-page-editor');
        this.#body = el('div', 'funnel-page-editor');
        this.changed = changed;
    }

    /** What is the same for all variants. */
    get head() { return this.#head; }
    /** The variant tabs and the fields of the page. */
    get body() { return this.#body; }
    get role() { return this.#role; }
    /** True when deviations belong to a variant that the server does not know yet. */
    get needsDraft() {
        return Boolean(this.value) && hooksOf(this.#funnel).some(hook => hook.fresh && Object.keys(this.value.variants[hook.id] ?? {}).length > 0);
    }

    /** Shows the page of a station; typed values stay while the same page is open. `ctx` edits the draft. */
    show(funnel, role, templates, ctx = { errors: {} }) {
        const key = `${funnel.id}/${role}`;
        const page = funnel.pages.find(item => item.role === role);
        if (key !== this.#key) this.discard();
        [this.#funnel, this.#role, this.#templates, this.#key, this.#ctx] = [funnel, role, templates, key, ctx];
        if (!this.dirty) this.value = page ? structuredClone({ template: page.template, path: page.path, seoTitle: page.seoTitle, seoDescription: page.seoDescription, values: page.values, variants: page.variants || {} }) : null;
        if (Array.isArray(this.value?.variants)) this.value.variants = {};
        this.draw();
    }

    discard() {
        [this.dirty, this.value, this.#errors, this.#key] = [false, null, {}, ''];
        this.#fields.clear();
    }

    /** The body of the save request. */
    payload(version) {
        return uploadPayload({ version, ...this.value });
    }

    errors(fields) {
        this.#errors = fields;
        const first = Object.keys(fields).map(key => /^variants\.([a-f0-9]{8})\./.exec(key)?.[1] ?? (key.startsWith('values.') ? 'standard' : '')).find(Boolean);
        if (first) this.#hook = first === 'standard' ? '' : first;
        if (this.value) this.draw();
    }

    /** Opens the tab of a variant and moves the focus onto it. */
    select(id) {
        this.#hook = id;
        this.draw();
        this.#focusTab(id);
    }

    draw() {
        this.#fields.clear();
        if (!this.value) {
            this.#head.replaceChildren(el('p', 'cms-notice', 'Diese Seite gibt es noch nicht. Speichern legt sie an.'));
            this.#body.replaceChildren();
            return;
        }
        this.value.template = templateKey(this.#templates, this.#role, this.value.template);
        const page = this.#funnel.pages.find(item => item.role === this.#role);
        const variants = VARIANT_ROLES.includes(this.#role);
        this.#head.replaceChildren(this.#template(), this.#path(), ...(variants ? [] : this.#view(page)), this.#seo());
        this.#body.replaceChildren(...(variants ? this.#variants(page) : [this.#content('', '')]));
    }

    #edit(change, redraw = false) {
        change();
        this.dirty = true;
        this.changed();
        if (redraw) this.draw();
    }

    #template() {
        return field(`${PREFIX}-template`, 'Vorlage', { kind: 'select', value: this.value.template, choices: templateChoices(this.#templates, this.#role),
            error: this.#errors.template, change: key => this.#edit(() => { this.value.template = key; }, true) });
    }

    #path() {
        return field(`${PREFIX}-path`, 'Adresse', { value: this.value.path, error: this.#errors.path,
            hint: 'Zum Beispiel /checkliste: Kleinbuchstaben, Ziffern und Bindestriche.', change: path => this.#edit(() => { this.value.path = path.trim(); }) });
    }

    #view(page, hook = '') {
        if (!page?.url || (!this.#funnel.published && this.#role !== 'thanks')) return [];
        const view = el('a', 'button button-secondary funnel-view', 'Seite ansehen');
        view.setAttribute('href', hook ? `${page.url}?h=${hook}` : page.url);
        view.setAttribute('target', '_blank');
        view.setAttribute('rel', 'noopener');
        return [view];
    }

    #variants(page) {
        const hooks = hooksOf(this.#funnel);
        const index = Math.max(0, hooks.findIndex(hook => hook.id === this.#hook));
        const hook = hooks[index];
        const entry = this.#role === entryRole(this.#funnel);
        const add = entry && hooks.length < MAX_HOOKS ? () => this.#add() : null;
        const panel = el('div', 'funnel-variant-panel');
        panel.id = 'funnel-variant-panel';
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', `funnel-tab-${hook.id}`);
        panel.append(...(entry ? this.#master(hook, index) : this.#elsewhere()), ...(hook.fresh ? [] : this.#view(page, hook.id)),
            el('h4', 'funnel-subheading', index ? 'Felder, wie diese Variante sie zeigt' : 'Felder der Seite'),
            this.#content(index ? hook.id : '', hooks[0].id));
        return [variantTabs(hooks, hook.id, { select: id => this.select(id), add }), panel];
    }

    #master(hook, index) {
        const ctx = { ...this.#ctx, funnel: this.#funnel, renamed: item => this.#rename(item) };
        const fields = hookFields(ctx, hook, index, () => this.#remove(hook.id, index));
        const pages = this.#funnel.pages.map(page => (page.role === this.#role ? this.value : page));
        const same = index && !hook.fresh && !pages.some(page => Object.keys(page.variants?.[hook.id] ?? {}).length);
        return [...fields, ...(same ? [el('p', 'general-hint', 'Diese Variante weicht auf keiner Seite ab: Nur der Text draußen ist anders.')] : [])];
    }

    #elsewhere() {
        const role = entryRole(this.#funnel);
        return [el('p', 'general-hint', `Text draußen und Link: in der ${NAMES[role]}.`),
            link(`Zur ${NAMES[role]}`, `#funnels/${this.#funnel.id}/${role}`, 'button button-secondary')];
    }

    #content(variant, standardId) {
        return this.#fields.render({ definitions: this.#templates[this.value.template].elements, value: this.value, media: this.#funnel.media,
            errors: this.#errors, variant, standardId, changed: () => this.#edit(() => {}), redraw: () => this.draw() });
    }

    #add() {
        let added = null;
        this.#ctx.edit(() => { added = addHook(this.#funnel); this.#hook = added.id; }, true);
        this.#focusTab(added.id);
    }

    #remove(id, index) {
        const previous = hooksOf(this.#funnel)[index - 1].id;
        delete this.value.variants[id];
        this.#ctx.edit(() => { removeHook(this.#funnel, id); this.#hook = previous; }, true);
        this.#focusTab(previous);
    }

    #rename(hook) {
        const tab = this.#body.querySelector?.(`#funnel-tab-${hook.id}`);
        if (tab) tab.textContent = hook.name;
    }

    #focusTab(id) {
        this.#body.querySelector?.(`#funnel-tab-${id}`)?.focus();
    }

    #seo() {
        const box = el('details', 'funnel-details');
        box.open = Boolean(this.#errors.seoTitle || this.#errors.seoDescription);
        const input = (key, label, kind) => field(`${PREFIX}-${key}`, label, { kind, value: this.value[key], error: this.#errors[key],
            change: text => this.#edit(() => { this.value[key] = text; }) });
        box.append(el('summary', 'button button-secondary', 'Suchmaschinen'), input('seoTitle', 'Seitentitel (leer: die Überschrift)'), input('seoDescription', 'Seitenbeschreibung', 'long'));
        return box;
    }
}

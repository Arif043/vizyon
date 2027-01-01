/** The page of one Baustein: template, address, the fields of the template, deviations per hook and search engine texts. */
import { ElementForm } from './element-form.js';
import { elementValues, hydrateElements, uploadPayload } from './element-values.js';
import { el, field } from './funnel-dom.js';
import { hooksOf } from './funnel-hooks.js';
import { deviations, overlay, templateChoices, templateKey } from './funnel-page-values.js';

const PREFIX = 'funnel-page';

export class FunnelPageEditor {
    #root; #funnel = null; #templates = {}; #role = ''; #key = ''; #hook = ''; #form = null; #errors = {};

    /** The edited page; null while no page is shown. */
    value = null;
    dirty = false;

    /** `changed` is called after every edit. */
    constructor(changed) {
        this.#root = el('div', 'funnel-page-editor');
        this.changed = changed;
    }

    get element() { return this.#root; }
    get role() { return this.#role; }

    /** Shows the page of a station; typed values stay while the same page is open. */
    show(funnel, role, templates, hook = '') {
        const key = `${funnel.id}/${role}`;
        const page = funnel.pages.find(item => item.role === role);
        if (key !== this.#key) this.discard();
        [this.#funnel, this.#role, this.#templates, this.#key] = [funnel, role, templates, key];
        if (hook) this.#hook = hook;
        if (!this.dirty) this.value = page ? structuredClone({ template: page.template, path: page.path, seoTitle: page.seoTitle, seoDescription: page.seoDescription, values: page.values, variants: page.variants || {} }) : null;
        if (Array.isArray(this.value?.variants)) this.value.variants = {};
        this.draw();
    }

    discard() {
        [this.dirty, this.value, this.#errors, this.#hook, this.#key] = [false, null, {}, '', ''];
        this.#form?.clear();
    }

    /** The body of the save request. */
    payload(version) {
        return uploadPayload({ version, ...this.value });
    }

    errors(fields) {
        this.#errors = fields;
        if (this.value) this.draw();
    }

    draw() {
        if (!this.value) { this.#root.replaceChildren(el('p', 'cms-notice', 'Diese Seite gibt es noch nicht. Speichern legt sie an.')); return; }
        this.value.template = templateKey(this.#templates, this.#role, this.value.template);
        const page = this.#funnel.pages.find(item => item.role === this.#role);
        this.#root.replaceChildren(this.#template(), this.#path(page), ...this.#variantChoice(), this.#fields(), this.#seo());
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

    #path(page) {
        const box = field(`${PREFIX}-path`, 'Adresse', { value: this.value.path, error: this.#errors.path,
            hint: 'Zum Beispiel /checkliste: Kleinbuchstaben, Ziffern und Bindestriche.', change: path => this.#edit(() => { this.value.path = path.trim(); }) });
        if (!page?.url || (!this.#funnel.published && this.#role !== 'thanks')) return box;
        const view = el('a', 'funnel-quiet-link', 'Seite ansehen');
        view.setAttribute('href', this.#hook ? `${page.url}?h=${this.#hook}` : page.url);
        view.setAttribute('target', '_blank');
        view.setAttribute('rel', 'noopener');
        box.append(view);
        return box;
    }

    #variantChoice() {
        const hooks = hooksOf(this.#funnel).slice(1).filter(hook => !hook.fresh);
        if (!hooks.some(hook => hook.id === this.#hook)) this.#hook = '';
        if (!hooks.length) return [];
        const choices = [['', 'Die Seite (für alle Aufhänger)'], ...hooks.map(hook => [hook.id, `Abweichung für „${hook.name}“`])];
        return [field(`${PREFIX}-hook`, 'Inhalte bearbeiten für', { kind: 'select', value: this.#hook, choices,
            hint: this.#hook ? 'Gespeichert wird nur, was sich von der Seite unterscheidet. Ein leeres Feld zeigt den Wert der Seite.' : '',
            change: hook => { this.#hook = hook; this.draw(); } })];
    }

    #fields() {
        const box = el('div', 'funnel-page-fields');
        const parts = [['status', 'p', 'general-hint'], ['readonly', 'p', 'general-hint'], ['errors', 'ul', 'field-error'], ['fields', 'fieldset', 'element-fields']]
            .map(([name, tag, className]) => Object.assign(el(tag, className), { id: `${PREFIX}-${name}` }));
        parts[1].hidden = true;
        box.append(...parts);
        const definitions = this.#templates[this.value.template].elements;
        this.#form = new ElementForm(box, () => this.#read(), PREFIX);
        const shown = this.#hook ? overlay(this.value.values, this.value.variants[this.#hook]) : this.value.values;
        this.#form.render(definitions, true, shown, this.#funnel.media);
        for (const type of ['input', 'change']) box.addEventListener(type, () => this.#read());
        this.#form.errors(this.#fieldErrors());
        return box;
    }

    /** Server errors "values.<f>" or "variants.<hook>.<f>" as the paths the element form knows. */
    #fieldErrors() {
        const prefix = this.#hook ? `variants.${this.#hook}.` : 'values.';
        return Object.fromEntries(Object.entries(this.#errors).filter(([key]) => key.startsWith(prefix)).map(([key, text]) => [`elements.${key.slice(prefix.length)}`, text]));
    }

    #read() {
        if (!this.#form?.state) return;
        const values = { ...elementValues(this.#templates[this.value.template].elements, this.#form.state) };
        this.#edit(() => {
            if (!this.#hook) this.value.values = values;
            else this.value.variants = { ...this.value.variants, [this.#hook]: deviations(this.value.values, values) };
        });
    }

    #seo() {
        const box = el('details', 'funnel-details');
        box.open = Boolean(this.#errors.seoTitle || this.#errors.seoDescription);
        const input = (key, label, kind) => field(`${PREFIX}-${key}`, label, { kind, value: this.value[key], error: this.#errors[key],
            change: text => this.#edit(() => { this.value[key] = text; }) });
        box.append(el('summary', '', 'Suchmaschinen'), input('seoTitle', 'Seitentitel (leer: die Überschrift)'), input('seoDescription', 'Seitenbeschreibung', 'long'));
        return box;
    }
}

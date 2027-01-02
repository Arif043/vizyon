/** The fields of a page template; in a variant every field says whether it is inherited and can be reset. */
import { ElementForm } from './element-form.js';
import { elementValues, hydrateElements } from './element-values.js';
import { button, el } from './funnel-dom.js';
import { overlay, variantValues } from './funnel-page-values.js';

const PREFIX = 'funnel-page';

export class FunnelPageFields {
    #form = null; #box = null; #options = null; #standard = {}; #initial = {}; #marks = [];

    /**
     * Options: definitions, value (the edited page), media, errors, variant (hook id, "" for the standard),
     * standardId (hook id of the standard), changed() and redraw().
     */
    render(options) {
        this.#options = options;
        const { definitions, value, media, variant, standardId } = options;
        this.#box = this.#frame();
        this.#form = new ElementForm(this.#box, () => this.#read(), PREFIX);
        this.#form.drawn = () => this.#mark();
        const shown = overlay(value.values, value.variants[variant || standardId]);
        this.#form.render(definitions, true, shown, media);
        this.#standard = elementValues(definitions, hydrateElements(definitions, value.values, media));
        this.#initial = elementValues(definitions, this.#form.state);
        for (const type of ['input', 'change']) this.#box.addEventListener(type, () => this.#read());
        this.#form.errors(this.#errors());
        return this.#box;
    }

    clear() {
        this.#form?.clear();
        this.#form = null;
    }

    /** Focuses the first control of a field. */
    focus(key) {
        this.#marks.find(mark => mark.key === key)?.node.querySelector?.('input, textarea, select')?.focus();
    }

    #frame() {
        const box = el('div', 'funnel-page-fields');
        const parts = [['status', 'p', 'general-hint'], ['readonly', 'p', 'general-hint'], ['errors', 'ul', 'field-error'], ['fields', 'fieldset', 'element-fields']]
            .map(([name, tag, className]) => Object.assign(el(tag, className), { id: `${PREFIX}-${name}` }));
        parts[1].hidden = true;
        box.append(...parts);
        return box;
    }

    /** Server errors "values.<f>" or "variants.<hook>.<f>" as the paths the element form knows. */
    #errors() {
        const prefix = this.#options.variant ? `variants.${this.#options.variant}.` : 'values.';
        return Object.fromEntries(Object.entries(this.#options.errors).filter(([key]) => key.startsWith(prefix))
            .map(([key, text]) => [`elements.${key.slice(prefix.length)}`, text]));
    }

    #read() {
        if (!this.#form?.state) return;
        const { definitions, value, variant, standardId, changed } = this.#options;
        const edited = { ...elementValues(definitions, this.#form.state) };
        if (!variant) {
            value.values = edited;
            delete value.variants[standardId]; // The standard is the page itself.
        } else value.variants = { ...value.variants, [variant]: variantValues(this.#standard, this.#initial, edited, value.variants[variant]) };
        changed();
        this.#update();
    }

    /** The form draws one node per field behind its legend. */
    #mark() {
        this.#marks = [];
        if (!this.#options.variant) return;
        const keys = Object.keys(this.#options.definitions);
        const nodes = [...this.#form.get('fields').children].slice(-keys.length);
        this.#marks = keys.map((key, index) => this.#decorate(key, nodes[index]));
        this.#update();
    }

    #decorate(key, node) {
        const state = el('span', 'campaign-state');
        const reset = button('Zurück zum Standard', 'button button-secondary', () => this.#reset(key));
        reset.id = `${PREFIX}-reset-${key}`;
        reset.setAttribute('aria-label', `„${this.#options.definitions[key].label}“ zurück zum Standard`);
        const line = el('div', 'funnel-inherit');
        line.append(state, reset);
        node.append(line);
        return { key, node, state, reset };
    }

    #update() {
        const deviating = this.#options.value.variants[this.#options.variant] ?? {};
        for (const { key, node, state, reset } of this.#marks) {
            const own = key in deviating;
            node.dataset.variant = own ? 'own' : 'inherited';
            state.textContent = own ? 'Abweichung' : 'wie Standard';
            reset.hidden = !own;
        }
    }

    #reset(key) {
        const { value, variant, changed, redraw } = this.#options;
        delete value.variants[variant]?.[key];
        changed();
        redraw();
        this.focus(key);
    }
}

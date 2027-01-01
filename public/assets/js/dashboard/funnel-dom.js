/** Small DOM builders of the funnel views; only text content, never HTML. */

const format = new Intl.NumberFormat('de-DE');

/** A number as the dashboard writes it. */
export const number = value => format.format(value);

/** Element with class and text. */
export function el(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== '') node.textContent = text;
    return node;
}

/** A button that runs an action. */
export function button(text, className, action) {
    const node = el('button', className, text);
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
}

/** A link inside the area; the shell takes over the click. */
export function link(text, hash, className = '') {
    const node = el('a', className, text);
    node.setAttribute('href', hash);
    node.setAttribute('data-download-link', '');
    return node;
}

/**
 * A labelled control with optional hint and error. Options: value, kind ("text", "long", "number", "date", "select"),
 * choices ([value, text]), error, hint and change(value).
 */
export function field(id, label, options = {}) {
    const wrap = el('div', 'campaign-field');
    const input = control(options);
    input.id = id;
    input.value = String(options.value ?? '');
    if (options.change) input.addEventListener(options.kind === 'select' ? 'change' : 'input', () => options.change(input.value));
    const caption = el('label', '', label);
    caption.htmlFor = id;
    wrap.append(caption, input, ...notes(input, options));
    return wrap;
}

function control({ kind = 'text', choices = [] }) {
    if (kind === 'select') {
        const select = el('select');
        select.append(...choices.map(([value, text]) => Object.assign(el('option', '', text), { value })));
        return select;
    }
    if (kind === 'long') return Object.assign(el('textarea'), { rows: 4 });
    return Object.assign(el('input'), kind === 'number' ? { type: 'number', min: '0', max: '90' } : { type: kind === 'date' ? 'date' : 'text' });
}

function notes(input, { hint, error }) {
    const found = [];
    if (hint) found.push(Object.assign(el('p', 'general-hint', hint), { id: `${input.id}-hint` }));
    if (error) {
        found.push(Object.assign(el('p', 'field-error', error), { id: `${input.id}-error` }));
        input.setAttribute('aria-invalid', 'true');
    }
    if (found.length) input.setAttribute('aria-describedby', found.map(item => item.id).join(' '));
    return found;
}

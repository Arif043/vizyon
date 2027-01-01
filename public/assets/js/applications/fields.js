/** The controls of the application form; only text content, never HTML. */
import { node } from '../downloads/view.js';

/** A labelled control with its own error line; returns the wrapper, the input and the error element. */
export function field(id, text, tag = 'input', attributes = {}) {
    const wrapper = node('div', '', 'download-offer-field');
    const label = node('label', text);
    const input = Object.assign(document.createElement(tag), attributes, { id });
    const error = node('p', '', 'download-offers-error');
    error.id = `${id}-error`;
    error.hidden = true;
    label.htmlFor = id;
    input.setAttribute('aria-describedby', error.id);
    wrapper.append(label, input, error);
    return { wrapper, input, error };
}

/** The control of one question: a line of text, a number or a selection. */
export function question(item) {
    const id = `application-question-${item.id}`;
    const label = item.required ? item.label : `${item.label} (optional)`;
    if (item.kind === 'choice') {
        const control = field(id, label, 'select', { required: item.required });
        control.input.append(...['', ...item.options].map(value => Object.assign(node('option', value || 'Bitte wählen'), { value })));
        return control;
    }
    if (item.kind === 'number') return field(id, label, 'input', { inputMode: 'decimal', required: item.required, maxLength: 20 });
    return field(id, label, 'textarea', { rows: 3, required: item.required, maxLength: 2000 });
}

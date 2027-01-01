/** Editor of one question of an application: wording, kind, answers and the rule "fits when". */
import { button, el, field } from './funnel-dom.js';

export const MAX_QUESTIONS = 12;

const KINDS = [['text', 'Text'], ['choice', 'Auswahl'], ['number', 'Zahl']];

export const newQuestion = (random = Math.random) => ({ id: Math.floor(random() * 0xffffffff).toString(16).padStart(8, '0'), label: '', kind: 'text', required: true, options: [], fit: [], min: null, max: null });

const lines = value => value.split('\n').map(line => line.trim()).filter(Boolean);

export function questionEditor(ctx, item, index) {
    const application = ctx.funnel.application;
    const set = (key, value, redraw = false) => ctx.edit(() => { item[key] = value; }, redraw);
    const input = (key, label, options = {}) => field(`funnel-question-${item.id}-${key}`, label, {
        value: item[key] ?? '', error: ctx.errors[`apply.questions.${index}.${key}`], change: value => set(key, value), ...options,
    });
    const box = el('fieldset', 'funnel-question');
    box.append(el('legend', '', `Frage ${index + 1}`), input('label', 'Frage'),
        input('kind', 'Art', { kind: 'select', choices: KINDS, change: value => set('kind', value, true) }), ...rules(item, input, set));
    const required = el('label', 'campaign-choice');
    const check = Object.assign(el('input'), { type: 'checkbox', checked: item.required !== false });
    check.addEventListener('change', () => set('required', check.checked));
    required.append(check, el('span', '', 'Pflichtfeld'));
    const move = by => ctx.edit(() => {
        const list = [...application.questions];
        [list[index], list[index + by]] = [list[index + by], list[index]];
        application.questions = list;
    }, true);
    const up = button('Nach oben', 'button button-secondary', () => move(-1));
    up.disabled = index === 0;
    const remove = button('Frage entfernen', 'button button-secondary', () => ctx.edit(() => { application.questions = application.questions.filter(other => other !== item); }, true));
    const actions = el('div', 'campaign-actions');
    actions.append(up, remove);
    box.append(required, actions);
    return box;
}

function rules(item, input, set) {
    if (item.kind === 'choice') {
        return [input('options', 'Antworten, eine je Zeile', { kind: 'long', value: item.options.join('\n'), change: value => set('options', lines(value)) }),
            input('fit', 'Geeignet bei diesen Antworten (optional)', { kind: 'long', value: item.fit.join('\n'), hint: 'Eine je Zeile, genau wie oben. Leer: keine Regel.', change: value => set('fit', lines(value)) })];
    }
    if (item.kind === 'number') {
        return [input('min', 'Geeignet ab (optional)'), input('max', 'Geeignet bis (optional)')];
    }
    return [];
}

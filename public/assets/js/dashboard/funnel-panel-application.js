/** Panels of an application funnel: the application with its questions and the preparation page. */
import { button, el, field } from './funnel-dom.js';
import { questionEditor, newQuestion, MAX_QUESTIONS } from './funnel-questions.js';
import { applicationsPanel } from './funnel-panel-applications.js';

const set = (ctx, key, value, redraw = false) => ctx.edit(() => { ctx.funnel.application[key] = value; }, redraw);

const text = (ctx, step, key, label, kind = 'text') => field(`funnel-field-${step}-${key}`, label, {
    kind, value: ctx.funnel.application[key], error: ctx.errors[`${step}.${key}`], change: value => set(ctx, key, value),
});

/** Which page of "Inhalt" shows this step; without one Vizyon's built-in page or block is used. */
function pageSelect(ctx, step, fallback) {
    const pages = ctx.funnel.application.pages ?? {};
    const choices = ctx.funnel.pageChoices ?? [];
    const select = field(`funnel-field-${step}-page`, 'Seite wählen', {
        kind: 'select', value: pages[step] ?? '', error: ctx.errors[`${step}.page`],
        choices: [['', fallback], ...choices.map(page => [page.key, `${page.label} (${page.path})`])],
        hint: 'Eine Seite aus „Inhalt“. Das Website-Template muss den Funnel-Baustein einbinden.',
        change: value => set(ctx, 'pages', { ...pages, [step]: value }, true),
    });
    const page = choices.find(choice => choice.key === pages[step]);
    if (!page) return [select];
    const edit = el('a', 'button button-secondary', 'Seite bearbeiten');
    edit.setAttribute('href', `#content/${page.key}`);
    return [select, el('p', 'general-hint', `Pfad: ${page.path}`), edit];
}

function applyPanel(ctx) {
    const application = ctx.funnel.application;
    const add = button('Frage hinzufügen', 'button button-secondary', () => ctx.edit(() => { application.questions = [...application.questions, newQuestion()]; }, true));
    add.disabled = application.questions.length >= MAX_QUESTIONS;
    const builtIn = application.pages?.apply ? [] : [el('p', 'general-hint', `Eingebaute Seite: /apply/${ctx.funnel.id}`)];
    const empty = application.questions.length ? [] : [el('p', 'funnel-issue', 'Noch keine Frage. Füge mindestens eine hinzu.')];
    const problem = ctx.errors['apply.questions'] ? [el('p', 'field-error', ctx.errors['apply.questions'])] : [];
    return [el('p', 'general-hint', 'Hier qualifiziert sich der Interessent selbst. Wer alle Regeln erfüllt, gilt als geeignet.'),
        ...pageSelect(ctx, 'apply', 'Eingebaute Seite'), ...builtIn,
        el('h4', '', 'Fragen'), ...empty, ...problem, ...application.questions.map((item, index) => questionEditor(ctx, item, index)), add,
        el('h4', '', 'Wenn jemand nicht geeignet ist'),
        field('funnel-field-apply-unfit', 'Gespräch', {
            kind: 'select', value: application.unfitBooks ? 'book' : 'reject',
            choices: [['reject', 'Freundliche Absage zeigen'], ['book', 'Trotzdem buchen lassen']],
            change: value => set(ctx, 'unfitBooks', value === 'book', true),
        }),
        ...(application.unfitBooks ? [] : [text(ctx, 'apply', 'rejectHeading', 'Überschrift der Absage'), text(ctx, 'apply', 'rejectText', 'Text der Absage', 'long')])];
}

function preparePanel(ctx) {
    const application = ctx.funnel.application;
    const services = [['0', 'Alle Terminarten zur Wahl'], ...(application.services ?? []).map(type => [String(type.id), type.name])];
    const appointments = application.appointments
        ? [field('funnel-field-prepare-service', 'Terminart für das Gespräch', { kind: 'select', value: String(application.service), choices: services, change: value => set(ctx, 'service', Number(value)) })]
        : [el('p', 'funnel-issue', 'Das Termin-Modul ist nicht aktiv: Nach der Bewerbung kann niemand buchen.')];
    return [el('p', 'general-hint', 'Erscheint direkt nach der Bewerbung, mit der Terminbuchung darunter.'),
        ...pageSelect(ctx, 'prepare', 'Direkt unter der Bewerbung'),
        text(ctx, 'prepare', 'prepareHeading', 'Überschrift'), text(ctx, 'prepare', 'prepareText', 'Was vor dem Gespräch zu tun ist', 'long'), ...appointments];
}

/** Panel titles and builders by step key. */
export const APPLICATION_PANELS = { apply: ['Bewerbung', applyPanel], prepare: ['Vorbereitung', preparePanel], call: ['Gespräch', applicationsPanel] };

import { elementNode } from './element-core.js';

const stepTexts = ['heading', 'text', 'label', 'url'];
/** Five e-mails in the order of a story: set the stage, the conflict, the insight, the hidden benefit, the invitation. */
const skeleton = [
    [0, 'Deine Datei: {title}', 'Hallo,\n\nschön, dass du „{title}“ geladen hast. Kurz zu mir: [wer du bist und warum du darüber schreibst].\n\nMorgen erzähle ich dir, woran es bei den meisten scheitert.'],
    [1, 'Woran es bei den meisten scheitert', 'Hallo,\n\n[die Ausgangslage: ein Problem, das dein Leser kennt, an einem echten Fall erzählt].\n\nWie es ausging, liest du in der nächsten E-Mail.'],
    [3, 'Der Moment, in dem es klick gemacht hat', 'Hallo,\n\n[die Einsicht: was sich geändert hat und warum es danach leichter ging].'],
    [5, 'Was dabei nebenbei passiert ist', 'Hallo,\n\n[ein Nutzen, mit dem niemand gerechnet hat: Zeit, Ruhe, weniger Fehler].'],
    [7, 'Sollen wir uns das bei dir ansehen?', 'Hallo,\n\n[die Einladung: was im Gespräch passiert, für wen es passt und der Link zur Buchung].'],
];

/** The funnel parts of an offer's form: the next step after the download and the follow-up e-mails; errors arrive as "nextStep.<field>" and "series.…". */
export class OfferFunnel {
    constructor(get, changed = () => {}) {
        this.get = get; this.changed = changed; this.mails = []; this.count = 0;
        get('next-enabled').addEventListener('change', () => this.toggle());
        get('series-enabled').addEventListener('change', () => this.toggle());
        get('series-add').addEventListener('click', () => { this.add({ day: this.nextDay(), subject: '', body: '' }, true).subject.focus(); this.changed(); });
        get('series-template').addEventListener('click', () => { skeleton.forEach(([day, subject, body]) => this.add({ day, subject, body }, false)); this.changed(); });
    }
    fill(offer) {
        const step = offer?.nextStep ?? {}; const series = offer?.series ?? {};
        this.get('next-enabled').checked = step.enabled === true;
        for (const key of stepTexts) this.get(`next-${key}`).value = step[key] ?? '';
        this.get('series-enabled').checked = series.enabled === true; this.get('series-stopOnBooking').checked = series.stopOnBooking !== false;
        this.mails = []; this.get('series-mails').replaceChildren();
        for (const mail of series.mails ?? []) this.add(mail, false);
        this.errors(); this.toggle();
    }
    toggle() {
        this.get('next-fields').hidden = !this.get('next-enabled').checked; this.get('series-fields').hidden = !this.get('series-enabled').checked;
        this.get('series-template').hidden = this.mails.length > 0; this.get('series-add').hidden = this.mails.length >= 10;
    }
    nextDay() { return this.mails.length ? Math.min(90, Number(this.mails.at(-1).day.value || 0) + 2) : 0; }
    /** One e-mail of the series: a foldable entry with day, subject and text. */
    add(mail, open) {
        const id = `download-series-${++this.count}`; const root = elementNode('details', '', 'download-series-mail'); root.open = open;
        const summary = elementNode('summary'); const entry = { root, summary, errors: {} };
        const field = (key, label, tag, help = '') => {
            const wrapper = elementNode('div', '', 'campaign-field'); const input = document.createElement(tag); input.id = `${id}-${key}`;
            const caption = elementNode('label', label); caption.htmlFor = input.id; const error = elementNode('p', '', 'field-error'); error.id = `${id}-${key}-error`; error.hidden = true;
            input.setAttribute('aria-describedby', error.id); input.addEventListener('input', () => this.title(entry));
            wrapper.append(caption, input, ...(help ? [elementNode('p', help, 'general-hint')] : []), error); entry[key] = input; entry.errors[key] = error; return wrapper;
        };
        const day = field('day', 'Tag · Pflichtfeld', 'input', '0 = gleich nach dem Download. Jede E-Mail später als die davor; gesendet wird im Abstand der Tage.');
        Object.assign(entry.day, { type: 'number', min: 0, max: 90, step: 1, inputMode: 'numeric', value: String(mail.day) });
        const subject = field('subject', 'Betreff · Pflichtfeld', 'input'); Object.assign(entry.subject, { type: 'text', maxLength: 200, value: mail.subject });
        const body = field('body', 'Text · Pflichtfeld', 'textarea', '{title} wird zum Titel der Datei. Adressen mit https:// werden zu Links. Abmeldelink und Fußzeile kommen automatisch dazu.');
        Object.assign(entry.body, { rows: 8, maxLength: 5000, value: mail.body });
        const remove = elementNode('button', 'E-Mail entfernen', 'button button-quiet'); remove.type = 'button';
        remove.addEventListener('click', () => { this.mails = this.mails.filter(item => item !== entry); this.get('series-mails').replaceChildren(...this.mails.map(item => item.root)); this.toggle(); this.changed(); });
        root.append(summary, day, subject, body, remove); this.mails.push(entry); this.get('series-mails').append(root); this.title(entry); this.toggle();
        return entry;
    }
    title(entry) { entry.summary.textContent = `Tag ${entry.day.value || '?'} · ${entry.subject.value.trim() || 'Ohne Betreff'}`; }
    /** Next step and series as the server reads them; texts stay saved while a part is switched off. */
    payload() {
        return {
            nextStep: Object.fromEntries([['enabled', this.get('next-enabled').checked], ...stepTexts.map(key => [key, this.get(`next-${key}`).value])]),
            series: { enabled: this.get('series-enabled').checked, stopOnBooking: this.get('series-stopOnBooking').checked,
                mails: this.mails.map(entry => ({ day: entry.day.value === '' ? null : Number(entry.day.value), subject: entry.subject.value, body: entry.body.value })) },
        };
    }
    errors(messages = {}) {
        const show = (error, input, message) => {
            error.textContent = message || ''; error.hidden = !message;
            if (message) input?.setAttribute('aria-invalid', 'true'); else input?.removeAttribute('aria-invalid');
        };
        for (const key of ['enabled', ...stepTexts]) show(this.get(`next-${key}-error`), this.get(`next-${key}`), messages[`nextStep.${key}`]);
        show(this.get('series-enabled-error'), this.get('series-enabled'), messages['series.enabled']); show(this.get('series-mails-error'), null, messages['series.mails']);
        this.mails.forEach((entry, index) => {
            for (const key of ['day', 'subject', 'body']) show(entry.errors[key], entry[key], messages[`series.mails.${index}.${key}`]);
            if (['day', 'subject', 'body'].some(key => messages[`series.mails.${index}.${key}`])) entry.root.open = true;
        });
        if (stepTexts.some(key => messages[`nextStep.${key}`])) this.get('next-enabled').checked = true;
        if (Object.keys(messages).some(key => key.startsWith('series.mails'))) this.get('series-enabled').checked = true;
        this.toggle();
    }
}

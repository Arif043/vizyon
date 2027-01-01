/** "Gespräch": the applications with answers, fit, status and order value; loading, error, empty and list. */
import { button, el, field } from './funnel-dom.js';

const STATUSES = [['new', 'Neu'], ['scheduled', 'Gespräch geplant'], ['won', 'Gewonnen'], ['lost', 'Verloren']];
const BASE = '/api/v1/admin/applications';
const date = value => new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));

export function applicationsPanel(ctx) {
    const root = el('div', 'funnel-applications');
    load(ctx, root);
    const exportLink = el('a', 'button button-secondary', 'Als CSV exportieren');
    exportLink.setAttribute('href', `${ctx.api.basePath ?? ''}${BASE}/export?funnel=${ctx.funnel.id}`);
    return [el('p', 'general-hint', 'Gewonnene Bewerbungen mit Auftragswert zählen im Ergebnis als echter Umsatz.'), root, exportLink];
}
applicationsPanel.readOnly = true;

/** Fills the container with the list of the funnel. */
export async function load(ctx, root) {
    root.replaceChildren(Object.assign(el('p', 'general-hint', 'Bewerbungen werden geladen …'), { role: 'status' }));
    try {
        const { applications } = await ctx.api.request(`${BASE}?funnel=${ctx.funnel.id}`);
        if (!applications.length) {
            const next = el('a', 'button button-secondary', 'Fragen ansehen');
            next.setAttribute('href', `#funnels/${ctx.funnel.id}/apply`);
            next.setAttribute('data-download-link', '');
            return root.replaceChildren(el('p', '', 'Noch keine Bewerbung. Bringe Besucher auf die Seite mit der Fallstudie.'), next);
        }
        root.replaceChildren(...applications.map(item => entry(ctx, root, item)));
    } catch (error) {
        const alert = el('p', 'field-error', error.message || 'Die Bewerbungen konnten nicht geladen werden.');
        alert.setAttribute('role', 'alert');
        root.replaceChildren(alert, button('Erneut versuchen', 'button button-secondary', () => load(ctx, root)));
    }
}

function entry(ctx, root, item) {
    const box = el('details', 'funnel-application');
    const summary = el('summary');
    const status = STATUSES.find(([value]) => value === item.status)?.[1] ?? item.status;
    summary.append(el('strong', '', item.name), el('span', 'campaign-state', item.fit ? 'geeignet' : 'nicht geeignet'), el('span', 'campaign-state', status), el('span', 'campaign-meta', date(item.createdAt)));
    const answers = el('dl');
    for (const answer of item.answers) answers.append(el('dt', '', answer.label), el('dd', '', answer.value || '–'));
    const contact = el('p', 'general-hint', [item.email, item.phone, item.bookedAt ? `Termin gebucht am ${date(item.bookedAt)}` : ''].filter(Boolean).join(' · '));
    box.append(summary, contact, answers, ...decision(ctx, root, item));
    return box;
}

function decision(ctx, root, item) {
    const draft = { status: item.status, value: item.value ?? '' };
    const message = el('p', 'field-error');
    message.setAttribute('role', 'alert');
    const send = async (path, body) => {
        try { await ctx.api.request(`${BASE}/${item.id}${path}`, body); await load(ctx, root); }
        catch (error) { message.textContent = error.fields?.value ?? error.message ?? 'Speichern fehlgeschlagen.'; }
    };
    const status = field(`funnel-application-${item.id}-status`, 'Status', { kind: 'select', value: item.status, choices: STATUSES, change: value => { draft.status = value; } });
    const value = field(`funnel-application-${item.id}-value`, 'Auftragswert in Euro', { value: item.value ?? '', change: input => { draft.value = input; } });
    const actions = el('div', 'campaign-actions');
    const remove = button('Löschen', 'button button-secondary', () => {
        if (remove.dataset.confirm) return send('/delete', {});
        remove.dataset.confirm = 'yes';
        remove.textContent = 'Endgültig löschen?';
    });
    actions.append(button('Status speichern', 'button button-primary', () => send('', draft)), remove);
    return [status, value, actions, message];
}

/** Saving the draft of a funnel: button, feedback, unsaved notice and field errors. */
import { button, el } from './funnel-dom.js';
import { serialize } from './funnel-model.js';
import { snackbar } from './snackbar.js';

export class FunnelSave {
    #view; #message = ''; #failed = false;

    /** Whether a save is on its way. */
    busy = false;

    /** Bind to the funnel view. */
    constructor(view) {
        this.#view = view;
    }

    /** Save button, unsaved notice and the last result, at the end of a panel. */
    actions() {
        const view = this.#view;
        const row = el('div', 'campaign-actions');
        const save = button('Speichern', 'button button-primary', () => this.save());
        save.disabled = this.busy;
        const note = el('p', 'general-hint', 'Ungespeicherte Änderungen.');
        note.id = 'funnel-dirty';
        note.hidden = !view.dirty;
        const result = el('p', this.#failed ? 'field-error' : 'general-hint', this.#message);
        result.id = 'funnel-result';
        result.tabIndex = -1;
        result.setAttribute('role', this.#failed ? 'alert' : 'status');
        row.append(save, note, result);
        this.#message = '';
        this.#failed = false;
        return [row];
    }

    /** Sends the draft; field errors land on their controls, other problems beside the button. */
    async save() {
        const view = this.#view;
        const draft = view.draft;
        if (this.busy || !draft) return;
        this.busy = true;
        const owner = view.owner;
        try {
            const answer = (await owner.api.request(`/api/v1/admin/funnels/${draft.id}?days=${owner.days}`, serialize(draft))).funnel;
            const saved = { ...answer, newsletter: draft.newsletter, emails: draft.emails, targets: draft.targets };
            this.#message = 'Gespeichert.';
            this.busy = false;
            view.saved(saved);
            owner.stored(saved);
            snackbar.show('Funnel gespeichert.');
        } catch (error) {
            this.busy = false;
            if (error.code === 'invalid_csrf_token') await owner.api.session().catch(() => {});
            const reload = error.status === 409 ? ' Lade die Seite neu, um den aktuellen Stand zu sehen.' : '';
            this.#message = `${error.message || 'Speichern fehlgeschlagen.'}${reload}`;
            this.#failed = true;
            view.rejected(error.fields ?? {});
            view.get('result')?.focus?.();
        }
    }
}

/** Saving the draft of a funnel: button, feedback, unsaved notice and field errors. */
import { uploadPayload } from './element-values.js';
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
        const owner = view.owner;
        try {
            const body = uploadPayload(serialize(draft));
            this.busy = true;
            const uploading = body instanceof FormData;
            if (uploading) this.#uploading();
            const answer = (await owner.api.request(`/api/v1/admin/funnels/${draft.id}?days=${owner.days}`, body, {}, uploading ? 300000 : undefined)).funnel;
            const saved = { ...answer, newsletter: draft.newsletter, emails: draft.emails, targets: draft.targets };
            this.#message = 'Gespeichert.';
            this.#idle();
            view.saved(saved);
            owner.stored(saved);
            snackbar.show('Funnel gespeichert.');
        } catch (error) {
            this.#idle();
            if (error.code === 'invalid_csrf_token') await owner.api.session().catch(() => {});
            const reload = error.status === 409 ? ' Lade die Seite neu, um den aktuellen Stand zu sehen.' : '';
            this.#message = `${error.message || 'Speichern fehlgeschlagen.'}${reload}`;
            this.#failed = true;
            view.rejected(error.fields ?? {});
            view.get('result')?.focus?.();
        }
    }

    /** Says what happens and locks the panel, so nothing typed during a long upload gets lost. */
    #uploading() {
        this.#message = 'Dateien werden hochgeladen und verarbeitet. Das kann einen Moment dauern.';
        this.#view.draw();
        const panel = this.#view.get('panel');
        if (panel) panel.inert = true;
    }

    #idle() {
        this.busy = false;
        const panel = this.#view.get('panel');
        if (panel) panel.inert = false;
    }
}

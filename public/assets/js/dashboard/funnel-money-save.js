/** The draft of value and costs and how it is sent; kept apart from the draft of the chain. */
import { draftOf } from './funnel-panel-costs.js';
import { snackbar } from './snackbar.js';

export class FunnelMoney {
    #view;

    /** {id, draft, errors, message, failed, busy, changed}, or null while nothing was opened. */
    state = null;

    /** Bind to the funnel view. */
    constructor(view) {
        this.#view = view;
    }

    /** Whether the form holds unsaved entries. */
    get changed() { return this.state?.changed === true; }

    /** Forget the form. */
    discard() { this.state = null; }

    /** The state of the shown funnel; untouched entries follow the stored ones. */
    read(funnel) {
        const old = this.state?.id === funnel.id ? this.state : null;
        if (!old || (!old.changed && old.draft.revision !== funnel.economics.revision)) {
            this.state = { id: funnel.id, draft: draftOf(funnel.economics), errors: {}, message: '', failed: false, busy: false, changed: false };
        }
        return this.state;
    }

    /** Sends the entries; field errors land on their controls. */
    async save() {
        const state = this.state;
        const view = this.#view;
        const { owner } = view;
        if (!state || state.busy) return;
        Object.assign(state, { busy: true, failed: false, message: '' });
        view.draw();
        try {
            const answer = await owner.api.request(`/api/v1/admin/funnels/${state.id}/economics?days=${owner.days}`, state.draft);
            Object.assign(state, { draft: draftOf(answer.economics), errors: {}, message: 'Gespeichert.', busy: false, changed: false });
            view.spent(state.id, answer.economics);
            snackbar.show('Kosten gespeichert.');
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await owner.api.session().catch(() => {});
            const reload = error.status === 409 ? ' Lade die Seite neu, um den aktuellen Stand zu sehen.' : '';
            Object.assign(state, { errors: error.fields ?? {}, message: `${error.message || 'Speichern fehlgeschlagen.'}${reload}`, failed: true, busy: false });
            view.draw();
        }
    }
}

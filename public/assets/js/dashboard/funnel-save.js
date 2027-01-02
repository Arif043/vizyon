/** Saves what changed of the open Baustein: its page, the funnel's draft and its form, one after the other. */
import { uploadPayload } from './element-values.js';
import { serialize } from './funnel-model.js';
import { snackbar } from './snackbar.js';

export class FunnelSave {
    #view;

    /** Whether a save is on its way. */
    busy = false;

    constructor(view) {
        this.#view = view;
    }

    /** True when something was stored. Field errors land on their controls, other problems beside the button. */
    async save() {
        const view = this.#view;
        if (this.busy || !view.draft) return false;
        const saved = { count: 0 };
        let stage = 'page';
        // A new variant must exist before the page can keep what it shows differently.
        const draftFirst = view.dirty && view.editor.dirty && view.editor.needsDraft === true;
        this.busy = true;
        view.working('Wird gespeichert …');
        try {
            if (draftFirst) {
                stage = 'draft';
                await this.#draft(saved);
                stage = 'page';
            }
            if (view.editor.dirty) await this.#page(saved);
            stage = 'draft';
            if (view.dirty) await this.#draft(saved);
            stage = 'form';
            if (view.form.dirty) await this.#form(saved);
            this.busy = false;
            await view.refresh();
            view.report('Gespeichert.');
            snackbar.show('Funnel gespeichert.');
            return true;
        } catch (error) {
            this.busy = false;
            await this.#failed(error, stage, saved.count);
            return false;
        }
    }

    async #send(path, body) {
        const upload = body instanceof FormData;
        return this.#view.owner.api.request(`/api/v1/admin/funnels/${path}`, body, {}, upload ? 300000 : undefined);
    }

    async #page(saved) {
        const view = this.#view;
        const answer = await this.#send(`${view.draft.id}/pages/${view.editor.role}?days=${view.owner.days}`, view.editor.payload(view.version));
        view.stored(answer.funnel.version);
        view.editor.dirty = false;
        saved.count += 1;
    }

    async #draft(saved) {
        const view = this.#view;
        const body = uploadPayload(serialize({ ...view.draft, version: view.version }));
        const answer = await this.#send(`${view.draft.id}?days=${view.owner.days}`, body);
        view.stored(answer.funnel.version);
        view.dirty = false;
        saved.count += 1;
    }

    async #form(saved) {
        const view = this.#view;
        const data = await this.#send(`settings/${view.draft.id}`, view.form.payload(view.version));
        view.stored(data.funnels.find(funnel => funnel.id === view.draft.id).version);
        view.form.dirty = false;
        saved.count += 1;
    }

    async #failed(error, stage, count) {
        const view = this.#view;
        if (error.code === 'invalid_csrf_token') await view.owner.api.session().catch(() => {});
        if (count) await view.refresh();
        const fields = error.fields ?? {};
        if (stage === 'page') view.editor.errors(fields);
        else if (stage === 'draft') view.rejected(fields);
        else view.form.errors(fields);
        const reload = error.status === 409 ? ' Lade die Seite neu, um den aktuellen Stand zu sehen.' : '';
        view.report(`${fields.published || error.message || 'Speichern fehlgeschlagen.'}${reload}`, true);
    }
}

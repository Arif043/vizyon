import { commentItem, actionButton } from '../comments/view.js';
import { dialogs } from './action-dialog.js';
import { snackbar } from './snackbar.js';

/** Keeps moderation feedback and pending requests separate from unsaved editor content. */
export class CommentModeration {
    constructor(editor) {
        this.editor = editor; this.browser = editor.browser; this.offset = 0; this.sequence = 0;
        this.get('retry').addEventListener('click', () => this.retry?.());
        this.get('settings').addEventListener('submit', event => { event.preventDefault(); this.saveSettings(); });
        this.get('mode').addEventListener('change', () => { this.policyDirty = this.browser.dirty = true; this.get('success').hidden = true; });
        this.get('filter').addEventListener('change', () => { this.offset = 0; this.load(); });
        for (const [name, delta] of [['previous', -50], ['next', 50]]) this.get(name).addEventListener('click', () => {
            this.offset = Math.max(0, this.offset + delta); this.load();
        });
    }
    get(name) { return this.browser.get(`comments-${name}`); }
    close() {
        ++this.sequence; this.data = null; this.policyDirty = false;
        this.get('panel').hidden = true;
    }
    open(page, post) {
        ++this.sequence; this.page = page; this.post = post; this.offset = 0;
        this.data = null; this.get('filter').value = '';
        this.get('panel').hidden = false;
        this.get('back').href = this.editor.hash(page);
        this.get('list').replaceChildren(); this.get('success').hidden = true;
        return this.load();
    }
    path(suffix = '', filters = {}) { return this.editor.path(this.page, `/${this.post.id}/comments${suffix}`, filters); }
    async load() {
        if (this.busy) return false;
        const sequence = ++this.sequence; const generation = this.browser.generation;
        this.begin('Kommentare werden geladen …'); this.retry = () => this.load();
        try {
            const status = this.get('filter').value;
            const data = await this.browser.api.request(this.path('', { offset: this.offset, ...(status ? { status } : {}) }));
            if (sequence !== this.sequence || generation !== this.browser.generation) return false;
            this.data = data; this.render(data); return true;
        } catch (error) {
            if (sequence === this.sequence && generation === this.browser.generation) this.error(error);
            return false;
        } finally { if (sequence === this.sequence && generation === this.browser.generation) this.finish(); }
    }
    render(data) {
        this.get('settings').hidden = data.canConfigure === false;
        if (!this.policyDirty) this.get('mode').value = data.commentMode || 'moderated';
        this.get('disabled').hidden = data.enabled;
        this.get('disabled').textContent = 'Die Kommentarfunktion ist für diesen Beitrag deaktiviert. Vorhandene Kommentare bleiben verwaltbar.';
        this.get('empty').hidden = data.comments.length !== 0;
        this.get('count').textContent = `${data.total} Kommentare in dieser Auswahl`;
        this.get('previous').hidden = this.offset === 0;
        this.get('next').hidden = this.offset + data.limit >= data.total;
        this.get('list').replaceChildren();
        for (const comment of data.comments) {
            const { item, article } = commentItem(comment); const status = document.createElement('p');
            status.className = 'general-hint'; status.textContent = { pending: 'Wartet auf Freigabe', approved: 'Freigegeben', hidden: 'Ausgeblendet' }[comment.status];
            const actions = document.createElement('div'); actions.className = 'preferences-actions';
            if (comment.status !== 'approved') actions.append(actionButton('Freigeben', () => this.act(comment, 'approve')));
            if (comment.status !== 'hidden') actions.append(actionButton('Ausblenden', () => this.act(comment, 'hide')));
            actions.append(actionButton('Löschen', () => this.act(comment, 'delete')));
            article.append(status, actions); this.get('list').append(item);
        }
    }
    async saveSettings() {
        const browser = this.browser;
        if (this.loading || this.busy || browser.saving || !this.data || this.data.canConfigure === false) return;
        const generation = browser.generation;
        const payload = { commentMode: this.get('mode').value, version: this.data.postVersion, schemaHash: this.data.schemaHash };
        this.busy = browser.saving = true; this.begin('Kommentarfunktion wird gespeichert …'); this.retry = () => this.saveSettings();
        try {
            const data = await browser.api.request(this.path('/settings'), payload);
            if (generation !== browser.generation) return;
            this.policyDirty = browser.dirty = false; this.data = data; this.offset = 0; this.get('filter').value = '';
            this.render(data); this.get('success').textContent = 'Kommentarfunktion gespeichert. Die Einstellung gilt ab sofort.';
            this.get('success').hidden = false;
            snackbar.show('Kommentarfunktion gespeichert.', this.get('success'));
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
            if (generation === browser.generation) this.error(error);
        } finally { this.busy = browser.saving = false; if (generation === browser.generation) this.finish(); }
    }
    async act(comment, action) {
        const browser = this.browser;
        if (this.busy || browser.saving || !this.data) return;
        const generation = browser.generation;
        if (action === 'delete' && (!await dialogs.confirm('Diesen Kommentar endgültig löschen?') || this.busy || browser.saving || generation !== browser.generation)) return;
        this.busy = browser.saving = true; this.editor.access(true);
        this.begin('Kommentar wird aktualisiert …'); this.retry = () => this.act(comment, action);
        try {
            await browser.api.request(this.path(`/${comment.id}/${action}`), { version: comment.version, schemaHash: this.data.schemaHash });
            if (generation !== browser.generation) return;
            this.busy = false; this.retry = () => this.load();
            snackbar.show({ approve: 'Kommentar freigegeben.', hide: 'Kommentar ausgeblendet.', delete: 'Kommentar gelöscht.' }[action], this.get('success'));
            if (await this.load()) { this.get('success').textContent = 'Kommentar aktualisiert.'; this.get('success').hidden = false; }
        } catch (error) {
            if (error.code === 'invalid_csrf_token') await browser.api.session().catch(() => {});
            if (generation === browser.generation) this.error(error);
        } finally {
            this.busy = browser.saving = false;
            if (generation === browser.generation) { this.finish(); this.editor.access(false); }
        }
    }
    begin(message) {
        this.loading = true;
        this.get('loading').textContent = message; this.get('loading').hidden = false;
        this.get('error').hidden = true; this.get('success').hidden = true;
        this.get('panel').setAttribute('aria-busy', 'true');
        this.access();
    }
    finish() {
        this.loading = false;
        this.get('loading').hidden = true; this.get('panel').setAttribute('aria-busy', 'false');
        this.access();
    }
    access() {
        for (const control of this.get('panel').querySelectorAll('button, select')) control.disabled = !!(this.loading || this.busy || this.browser.saving);
        this.get('mode').disabled = this.get('settings-save').disabled = !!(this.loading || this.busy || this.browser.saving || !this.data || this.data.canConfigure === false);
    }
    error(error) {
        this.get('error-message').textContent = error.message; this.get('error').hidden = false;
        if ([403, 404, 409].includes(error.status)) this.retry = () => this.load();
        this.get('error').focus();
    }
}

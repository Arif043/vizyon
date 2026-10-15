/** Theme-controlled asynchronous decisions; never falls back to browser alert/confirm/prompt. */
export class ActionDialog {
    constructor(root) {
        this.root = root; this.pending = null;
        this.get = name => root.querySelector(`#action-dialog-${name}`);
        this.get('form').addEventListener('submit', event => { event.preventDefault(); this.finish(this.input ? this.get('input').value : true); });
        this.get('cancel').addEventListener('click', () => this.finish(null));
        root.addEventListener('cancel', event => { event.preventDefault(); this.finish(null); });
        root.addEventListener('close', () => { if (!root.open) this.finish(null); });
        root.closest('[data-dashboard]')?.addEventListener('pageleave', () => this.finish(null), { once: true });
    }
    request(message, input = false, initial = '') {
        if (this.pending) return Promise.resolve(input ? null : false);
        this.input = input; this.trigger = document.activeElement;
        this.get('title').textContent = input ? 'Link einfügen' : 'Bitte bestätigen';
        this.get('message').textContent = message;
        this.get('field').hidden = !input; this.get('input').disabled = !input;
        this.get('input').value = input ? initial : '';
        this.get('accept').textContent = input ? 'Übernehmen' : 'Bestätigen';
        return new Promise(resolve => {
            this.pending = resolve;
            this.root.showModal(); (input ? this.get('input') : this.get('cancel')).focus();
        });
    }
    finish(value) {
        if (!this.pending) return;
        const resolve = this.pending; const input = this.input; const trigger = this.trigger;
        this.pending = null; this.get('input').value = '';
        if (this.root.open) this.root.close();
        if (trigger?.isConnected) trigger.focus();
        resolve(input ? value : value === true);
    }
}

let current;
function request(message, input, initial) {
    const root = document.querySelector('#action-dialog');
    if (!root) return Promise.resolve(input ? null : false);
    if (current?.root !== root) current = new ActionDialog(root);
    return current.request(message, input, initial);
}
export const dialogs = {
    confirm: message => request(message, false, ''),
    prompt: (message, initial = '') => request(message, true, initial),
};

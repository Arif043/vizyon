import { SettingsSection } from './settings-section.js';

/** Publishes a single website-wide Markdown document through the shared settings lifecycle. */
export class LlmsSettings extends SettingsSection {
    constructor(root, api) {
        super(root, api, 'llms', '/api/v1/admin/settings/llms');
        this.get('content').addEventListener('input', () => {
            this.clearErrors();
            this.get('error').hidden = this.get('success').hidden = true;
        });
    }

    read() { return this.api.request(this.route); }

    render(data) {
        this.get('content').value = data.content;
        this.get('empty').hidden = data.published;
        this.get('public').hidden = !data.published;
        this.get('public-link').href = data.url;
        this.successMessage = data.published ? 'llms.txt veröffentlicht.' : 'llms.txt ist ausgeblendet.';
        this.get('success').textContent = this.successMessage;
    }

    payload() { return { content: this.get('content').value }; }
}

import { elementNode } from './element-core.js';

/**
 * Zielseiten as an explicit choice: "Alle Seiten" or a checkbox selection. An empty list keeps
 * meaning "all pages" on the server, so "selected" with nothing ticked is rejected locally.
 */
export class CampaignTargets {
    constructor(get) {
        this.get = get; this.boxes = [];
        for (const scope of ['all', 'some']) get(`scope-${scope}`).addEventListener('change', () => this.sync());
    }
    render(pages, selected = []) {
        this.boxes = Object.entries(pages).map(([key, page]) => this.box(key, page.label, selected.includes(key)));
        this.get('page-options').replaceChildren(...this.boxes.map(box => box.label));
        this.get('scope-all').checked = selected.length === 0;
        this.get('scope-some').checked = selected.length > 0;
        this.sync();
    }
    box(key, text, checked) {
        const label = elementNode('label', '', 'campaign-choice'); const input = elementNode('input');
        input.type = 'checkbox'; input.value = key; input.checked = checked; input.id = `campaign-page-${key}`;
        label.append(input, elementNode('span', text));
        return { key, input, label };
    }
    sync() { this.get('page-options').hidden = !this.get('scope-some').checked; }
    value() {
        if (!this.get('scope-some').checked) return [];
        const keys = this.boxes.filter(box => box.input.checked).map(box => box.key);
        if (keys.length) return keys;
        throw Object.assign(new Error('Bitte die Zielseiten prüfen.'),
            { status: 422, fields: { pageKeys: 'Mindestens eine Seite ankreuzen oder „Alle Seiten“ wählen.' } });
    }
}

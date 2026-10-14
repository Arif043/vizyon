import { elementNode, elementError } from './element-core.js';

/** Keeps selected files in browser memory; no original or derivative is uploaded by form preview. */
export class ElementMedia {
    constructor(editor) { this.editor = editor; }
    render(host, definition, entry) {
        const series = definition.type === 'image_series'; const video = definition.type === 'video';
        const { input, error } = this.editor.fields.field(host, entry, 'file', series ? 'Bilder auswählen' : 'Datei auswählen', {
            type: 'file', multiple: series, accept: video ? 'video/mp4,video/quicktime,video/webm' : 'image/png,image/jpeg,image/webp',
            help: `${definition.help || ''} ${video ? 'MP4, MOV oder WebM, maximal 100 MB.' : 'PNG, JPEG oder WebP, maximal 20 MB pro Bild.'} Dateien bleiben lokal.` });
        input.addEventListener('change', () => this.select(definition, entry, input, error));
        if (series) this.series(host, definition, entry);
        else {
            const selected = elementNode('p', entry.file ? `Lokal ausgewählt: ${entry.file.name}` : 'Noch keine Datei ausgewählt.', 'general-hint');
            host.append(selected);
            if (entry.file) host.append(this.editor.button('Dateiauswahl entfernen', () => { entry.file = null; this.editor.changed(); this.editor.redraw(`element-${entry.id}-file`); }));
            if (!video && !definition.decorative) this.alt(host, entry);
        }
    }
    select(definition, entry, input, error) {
        if (!this.editor.canEdit) return;
        const files = [...input.files]; const message = this.validate(definition, files, entry);
        if (message) { this.editor.fields.error(input, error, message); input.value = ''; return; }
        if (!files.length) return;
        if (definition.type === 'image_series') entry.items.push(...files.map(file => ({ id: crypto.randomUUID(), file, alt: '' })));
        else entry.file = files[0];
        this.editor.changed(); this.editor.redraw(`element-${entry.id}-file`);
    }
    validate(definition, files, entry) {
        const video = definition.type === 'video';
        const maximum = definition.type === 'image_series' ? 20 * 1024 * 1024 : definition.validation?.maxBytes ?? (video ? 100 : 20) * 1024 * 1024;
        if (files.some(file => file.size < 1 || file.size > maximum)) return `Bitte Dateien mit maximal ${Math.round(maximum / 1024 / 1024)} MB auswählen.`;
        const allowed = video ? ['video/mp4', 'video/quicktime', 'video/webm'] : ['image/png', 'image/jpeg', 'image/webp'];
        if (files.some(file => !allowed.includes(file.type))) return 'Bitte eines der angegebenen Dateiformate auswählen.';
        if (definition.type === 'image_series' && entry.items.length + files.length > (definition.validation?.maxItems ?? 100)) return `Maximal ${definition.validation?.maxItems ?? 100} Bilder erlaubt.`;
        return '';
    }
    alt(host, entry) {
        this.editor.fields.field(host, entry, 'alt', 'Alternativtext', { maxLength: 10000,
            help: 'Beschreibe den Bildinhalt. Für die spätere Veröffentlichung erforderlich.', validate: value => elementError({ type: 'text' }, value) });
    }
    series(host, definition, entry) {
        if (!entry.items.length) host.append(elementNode('p', 'Noch keine Bilder ausgewählt. Wähle Bilder für die Serie aus.', 'general-hint'));
        const list = elementNode('ol', '', 'element-instances'); host.append(list);
        entry.items.forEach((item, index) => {
            const row = elementNode('li', '', 'element-instance');
            row.append(elementNode('p', `${index + 1}. ${item.file.name}`));
            if (!definition.decorative) this.alt(row, item);
            row.append(this.editor.actions(entry.items, item, { sortable: true, allowDelete: true })); list.append(row);
        });
    }
}

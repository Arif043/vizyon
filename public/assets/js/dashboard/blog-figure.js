/**
 * The post body's image block: <figure> with the picture and its caption. It is one unit in the text,
 * not editable character by character; its settings live in the image panel. The Delta value is
 * {mediaId | pending, alt, caption, size, width, height}; `pending` names a file not yet uploaded.
 */
export function registerFigure(Quill, source) {
    const BlockEmbed = Quill.import('blots/block/embed');
    class Figure extends BlockEmbed {
        static blotName = 'figure';
        static tagName = 'FIGURE';
        static className = 'blog-figure';
        static create(value) {
            const node = super.create();
            node.setAttribute('contenteditable', 'false'); node.tabIndex = 0; node.setAttribute('role', 'button');
            Figure.draw(node, value);
            return node;
        }
        static value(node) {
            try { return JSON.parse(node.dataset.value || '{}'); } catch { return {}; }
        }
        static draw(node, value) {
            node.dataset.value = JSON.stringify(value);
            node.classList.toggle('blog-figure-wide', value.size === 'wide');
            const image = document.createElement('img');
            image.src = Figure.source(value); image.alt = value.alt || '';
            const caption = document.createElement('figcaption');
            caption.textContent = value.caption || 'Bildunterschrift hinzufügen';
            caption.classList.toggle('blog-figure-empty', !value.caption);
            node.replaceChildren(image, caption);
            node.setAttribute('aria-label', `Bild${value.caption ? ` „${value.caption}“` : ''} bearbeiten`);
        }
    }
    Figure.source = source;
    Quill.register(Figure, true);
    return Figure;
}

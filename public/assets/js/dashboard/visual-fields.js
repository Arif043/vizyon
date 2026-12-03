/**
 * Field names of the visual editor: `section:elements.key[.instanceId.elements.key …]`, written by the
 * server into `data-vizyon-fields` (space-separated). The path equals the section editor's control path.
 */

/** @returns {{ section: string, path: string } | null} */
export function parseField(name) {
    const match = /^([a-z][a-z0-9_]{0,79}):(elements(?:\.[A-Za-z0-9_-]{1,80})+)$/.exec(name || '');
    return match ? { section: match[1], path: match[2] } : null;
}

/** All valid fields an element of the frame names. */
export function fieldsOf(element) {
    return (element?.getAttribute?.('data-vizyon-fields') || '').split(' ').map(parseField).filter(Boolean);
}

/** Definitions along a field path, outermost first; unknown parts end the chain. */
export function fieldDefinitions(definitions, path) {
    const chain = []; const parts = path.split('.');
    let level = definitions;
    for (let index = 1; index < parts.length && level; index += 1) {
        const definition = level[parts[index]];
        if (!definition) break;
        chain.push({ ...definition, label: definition.label || parts[index] });
        level = definition.type === 'container' ? definition.elements : null;
        index += definition.type === 'container' ? 2 : 0; // skip instance ID and "elements"
    }
    return chain;
}

/** Label chain of a field path, e.g. ["Leistungen", "Name"]. */
export function fieldLabels(definitions, path) { return fieldDefinitions(definitions, path).map(item => item.label); }

/** The block that shows one field: its group for links and media, else its labelled row. */
export function fieldBlock(control, definition) {
    const grouped = ['link', 'image', 'video', 'image_series'].includes(definition?.type);
    return control?.input.closest?.(grouped ? '.element-group' : '.general-field') || null;
}

const MARKS = ['data-visual-hidden', 'data-visual-path', 'data-visual-focus'];

/**
 * Hides everything in the form except one field block. The containers around it stay in the DOM
 * (state, IDs, labels) but are marked, so CSS can flatten their frames; the panel heading names them.
 */
export function isolateField(host, block) {
    showAllFields(host);
    host.setAttribute('data-visual-focused', ''); block.setAttribute('data-visual-focus', '');
    for (let node = block; node && node !== host && node.parentElement; node = node.parentElement) {
        for (const sibling of node.parentElement.children) if (sibling !== node && sibling.tagName !== 'LEGEND') sibling.setAttribute('data-visual-hidden', '');
        if (node !== block) node.setAttribute('data-visual-path', '');
        if (node.tagName === 'DETAILS') node.open = true;
    }
}

/** Shows every field again, framed as usual. */
export function showAllFields(host) {
    host.removeAttribute('data-visual-focused');
    for (const element of host.querySelectorAll(MARKS.map(name => `[${name}]`).join(', '))) for (const name of MARKS) element.removeAttribute(name);
}

/** The editor control for a field: exact path, a link's URL, or the first control inside it. */
export function findControl(controls, path) {
    if (controls.has(path)) return controls.get(path);
    if (controls.has(`${path}.url`)) return controls.get(`${path}.url`);
    for (const [key, control] of controls) if (key.startsWith(`${path}.`)) return control;
    return null;
}

/** Opens collapsed entries around a control, scrolls it into view and focuses it. */
export function revealControl(control) {
    for (let details = control.input.closest?.('details'); details; details = details.parentElement?.closest?.('details')) details.open = true;
    const calm = globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    control.input.scrollIntoView?.({ block: 'center', behavior: calm ? 'auto' : 'smooth' });
    control.input.focus?.({ preventScroll: true });
}

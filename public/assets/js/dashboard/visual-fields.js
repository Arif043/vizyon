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

/** Label chain of a field path, e.g. ["Leistungen", "Name"]; unknown parts end the chain. */
export function fieldLabels(definitions, path) {
    const labels = []; const parts = path.split('.');
    let level = definitions;
    for (let index = 1; index < parts.length && level; index += 1) {
        const definition = level[parts[index]];
        if (!definition) break;
        labels.push(definition.label || parts[index]);
        level = definition.type === 'container' ? definition.elements : null;
        index += definition.type === 'container' ? 2 : 0; // skip instance ID and "elements"
    }
    return labels;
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

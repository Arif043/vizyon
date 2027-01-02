/** Puts the fields of a Baustein together: head of the page, parts of the form, then the panels. */
import { el } from './funnel-dom.js';
import { NAMES } from './funnel-names.js';
import { variantsPanel } from './funnel-panel-variants.js';

/** The page's fields follow the head unless one of the panels places them. */
export function composePanel(host, { editor, slot, role, key, panels, form, context }) {
    const placed = panels.some(([, build]) => build === variantsPanel);
    const parts = panels.flatMap(([title, build]) => [...(title === NAMES[key] ? [] : [el('h4', 'funnel-subheading', title)]), ...build(context)]);
    slot.hidden = !form.length;
    host.replaceChildren(...(role ? [editor.head] : []), slot, ...(role && !placed ? [editor.body] : []), ...parts);
}

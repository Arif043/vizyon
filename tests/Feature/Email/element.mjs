/** A tiny DOM: enough for views that build nodes, set attributes and listen. */
export function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, dataset: {}, events: {}, hidden: false, textContent: '', value: '', disabled: false, className: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, getAttribute(key) { return this.attributes[key] ?? null; },
        toggleAttribute(key, on) { if (on) this.attributes[key] = ''; else delete this.attributes[key]; } };
}

/** Website languages as visible checkboxes, replacing a Ctrl/⌘ multi-select list. */
export class LanguageChoices {
    constructor(container, onChange = () => {}) {
        this.container = container;
        this.onChange = onChange;
        this.boxes = [];
    }

    /** Renders one checkbox per server-owned language choice. */
    fill(languages) {
        this.boxes = Object.entries(languages).map(([locale, text]) => this.box(locale, text));
        this.container.replaceChildren(...this.boxes.map(box => box.label));
    }

    box(locale, text) {
        const label = document.createElement('label');
        const input = document.createElement('input');
        const name = document.createElement('span');
        const code = document.createElement('span');
        label.className = 'language-choice';
        Object.assign(input, { type: 'checkbox', name: 'languages', value: locale, id: `presentation-language-${locale}` });
        name.textContent = text;
        code.textContent = locale;
        code.className = 'general-hint';
        input.addEventListener('change', () => this.onChange());
        label.append(input, name, code);
        return { locale, text, input, label };
    }

    /** Ticks exactly the given locales. */
    select(locales) { for (const box of this.boxes) box.input.checked = locales.includes(box.locale); }

    /** Selected locales in catalogue order. */
    value() { return this.checked().map(box => box.locale); }

    /** Selected locales with their display names, for the default-language select. */
    labels() { return Object.fromEntries(this.checked().map(box => [box.locale, box.text])); }

    checked() { return this.boxes.filter(box => box.input.checked); }
}

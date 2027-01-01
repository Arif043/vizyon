/** Text-only DOM construction shared by generated form controls. */
export function elementNode(tag, text = '', className = '') {
    const node = document.createElement(tag); node.textContent = text; node.className = className; return node;
}

/** Creates bounded, browser-local input state; IDs never depend on list positions. */
export function elementState(definitions, budget = { count: 0 }) {
    const result = Object.create(null);
    for (const [key, definition] of Object.entries(definitions)) {
        if (++budget.count > 500) throw new Error('Maximal 500 Formularfelder gleichzeitig. Bitte zuerst andere Instanzen entfernen.');
        const entry = { id: crypto.randomUUID(), value: '', alt: '', file: null, items: [] };
        if (['image', 'video'].includes(definition.type)) entry.mobile = { id: crypto.randomUUID(), alt: '', file: null };
        if (definition.type === 'container') {
            const seeds = definition.repeatable ? definition.initialInstances || [] : ['single'];
            entry.instances = seeds.map(seed => {
                if (++budget.count > 500) throw new Error('Maximal 500 Formularfelder und Instanzen gleichzeitig.');
                return { id: crypto.randomUUID(), seed, fields: elementState(definition.elements, budget) };
            });
        }
        result[key] = entry;
    }
    return result;
}

export function stateSize(state) {
    return Object.values(state).reduce((size, entry) => size + 1 + (entry.items?.length || 0) + (entry.instances || []).reduce((total, instance) => total + 1 + stateSize(instance.fields), 0), 0);
}

/** Checks draft scalar values without treating optional empty drafts as published content. */
export function elementError(definition, value) {
    const rules = definition.validation || {};
    if (value === '') return '';
    if (definition.type === 'number') {
        const number = Number(value);
        if (!Number.isFinite(number)) return 'Bitte eine gültige Zahl eingeben.';
        if (rules.integer && !Number.isInteger(number)) return 'Bitte eine ganze Zahl eingeben.';
        if (rules.minimum !== undefined && number < rules.minimum) return `Mindestens ${rules.minimum} erlaubt.`;
        if (rules.maximum !== undefined && number > rules.maximum) return `Höchstens ${rules.maximum} erlaubt.`;
    }
    if (definition.type === 'date') {
        const date = new Date(`${value}T00:00:00.000Z`);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value) || value.startsWith('0000') || Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== value) return 'Bitte ein gültiges Datum eingeben.';
        if (rules.minimum && value < rules.minimum) return `Frühestens ${rules.minimum}.`;
        if (rules.maximum && value > rules.maximum) return `Spätestens ${rules.maximum}.`;
    }
    if (definition.type !== 'text') return '';
    const length = [...value].length;
    if (length > (rules.maxLength ?? 10000)) return `Maximal ${rules.maxLength ?? 10000} Zeichen erlaubt.`;
    if (length < (rules.minLength ?? 0)) return `Mindestens ${rules.minLength} Zeichen erforderlich.`;
    const controls = definition.multiline ? /[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u : /[<>\p{C}]/u;
    if (controls.test(value)) return 'Bitte Klartext ohne HTML und unzulässige Steuerzeichen eingeben.';
    if (rules.allowedValues && !rules.allowedValues.includes(value)) return 'Bitte einen angebotenen Wert auswählen.';
    if (rules.format === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return 'Bitte eine gültige E-Mail-Adresse eingeben.';
    if (rules.format === 'phone' && (!/^\+?[0-9 ()/\-]+$/.test(value) || !/\d/.test(value))) return 'Bitte eine gültige Telefonnummer eingeben.';
    if (rules.format === 'color' && !/^#[\da-f]{6}$/i.test(value)) return 'Bitte eine Farbe im Format #RRGGBB eingeben.';
    if (rules.format === 'download' && !/^[a-f0-9]{32}(:[a-f0-9]{8})?$/.test(value)) return 'Bitte eine Datei aus der Liste wählen.';
    return '';
}

export function linkError(definition, value) {
    if (!value) return '';
    if (value.length > 2048 || /[\p{C}<>\\]/u.test(value)) return 'Bitte eine gültige URL ohne Steuerzeichen eingeben.';
    const rules = definition.validation || {};
    let decoded;
    try { decoded = decodeURIComponent(value); } catch { return 'Bitte eine gültige URL eingeben.'; }
    if (/[\p{C}\\]/u.test(decoded)) return 'Diese URL ist nicht erlaubt.';
    if (value.startsWith('/')) {
        if (rules.allowRelative === false || decoded.startsWith('//') || decoded.split(/[/?#]/).some(part => part === '..' || part === '.')) return 'Dieser interne Pfad ist nicht erlaubt.';
        return '';
    }
    try {
        const url = new URL(value);
        if (!(rules.schemes || ['https', 'http', 'mailto', 'tel']).includes(url.protocol.slice(0, -1)) || url.username || url.password) return 'Dieses URL-Schema ist nicht erlaubt.';
    } catch { return 'Bitte eine vollständige URL oder einen internen Pfad ab / eingeben.'; }
    return '';
}

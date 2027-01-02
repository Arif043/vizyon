/** Products of sales funnels: choose one for a step, create, change and delete them. */
import { button, el, field } from './funnel-dom.js';

const BASE = '/api/v1/admin/sales/products';
export const euro = cents => new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(cents / 100);

/** Select for the product of a step (`key` in funnel.sale). */
export function productSelect(ctx, step, key, label, none) {
    const sale = ctx.funnel.sale;
    return field(`funnel-field-${step}-${key}`, label, {
        kind: 'select', value: String(sale[key] ?? 0), error: ctx.errors[`sale.${key}`],
        choices: [['0', none], ...sale.products.map(item => [String(item.id), `${item.name} · ${euro(item.cents)}`])],
        change: value => ctx.edit(() => { sale[key] = Number(value); }, true),
    });
}

/** The folded editor for all products. */
export function productEditor(ctx) {
    const box = el('details', 'funnel-details');
    box.id = 'funnel-products';
    const empty = ctx.funnel.sale.products.length ? [] : [el('p', 'funnel-issue', 'Noch kein Produkt. Lege das erste an.')];
    box.open = empty.length > 0;
    box.append(el('summary', 'button button-secondary', 'Produkte verwalten'), ...empty, ...ctx.funnel.sale.products.map(item => product(ctx, item)), product(ctx, null));
    return box;
}

function product(ctx, item) {
    const id = item?.id ?? 'new';
    const draft = { name: item?.name ?? '', price: item ? (item.cents / 100).toFixed(2).replace('.', ',') : '', taxNote: item?.taxNote ?? '', description: item?.description ?? '', fileFunnel: item?.fileFunnel ?? '' };
    const box = el('details', 'funnel-application');
    const inputs = [['name', 'Name'], ['price', 'Preis in Euro'], ['taxNote', 'Steuerhinweis, z. B. inkl. 19 % MwSt.'], ['description', 'Beschreibung', 'long'], ['fileFunnel', 'Datei nach der Zahlung', 'select']]
        .map(([key, label, kind = 'text']) => field(`funnel-product-${id}-${key}`, label, {
            kind, value: draft[key], change: value => { draft[key] = value; },
            ...(kind === 'select' ? { choices: [['', 'Keine Datei'], ...ctx.funnel.sale.files.map(file => [file.id, file.name])], hint: 'Eine Datei aus deinen Funnels.' } : {}),
        }));
    const message = el('p', 'field-error');
    message.setAttribute('role', 'alert');
    const actions = el('div', 'campaign-actions');
    actions.append(button(item ? 'Produkt speichern' : 'Produkt anlegen', 'button button-secondary', () => save(ctx, item, draft, message)));
    if (item) actions.append(removal(ctx, item, message));
    box.append(el('summary', '', item ? `${item.name} · ${euro(item.cents)}` : 'Neues Produkt'), ...inputs, actions, message);
    return box;
}

const failure = error => Object.values(error.fields ?? {})[0] ?? error.message ?? 'Speichern fehlgeschlagen. Bitte erneut versuchen.';

/** Stores a product and updates the draft's list without marking the funnel as changed. */
export async function save(ctx, item, draft, message) {
    message.textContent = '';
    try {
        const { product: stored } = await ctx.api.request(item ? `${BASE}/${item.id}` : BASE, draft);
        const sale = ctx.funnel.sale;
        sale.products = [...sale.products.filter(other => other.id !== stored.id), stored].sort((a, b) => a.name.localeCompare(b.name));
        ctx.redraw();
    } catch (error) { message.textContent = failure(error); }
}

function removal(ctx, item, message) {
    const remove = button('Löschen', 'button button-secondary', async () => {
        if (!remove.dataset.confirm) {
            remove.dataset.confirm = 'yes';
            remove.textContent = 'Endgültig löschen?';
            return;
        }
        try {
            await ctx.api.request(`${BASE}/${item.id}/delete`, {});
            ctx.funnel.sale.products = ctx.funnel.sale.products.filter(other => other.id !== item.id);
            ctx.redraw();
        } catch (error) { message.textContent = failure(error); }
    });
    return remove;
}

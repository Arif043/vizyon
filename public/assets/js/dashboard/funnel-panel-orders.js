/** "Bestellungen": status, lines, source and hook of every order; loading, error, empty and list. */
import { button, el } from './funnel-dom.js';
import { hooksOf } from './funnel-hooks.js';
import { nodeOf } from './funnel-model.js';
import { euro } from './funnel-sale-products.js';

const BASE = '/api/v1/admin/sales/orders';
const STATUS = { open: 'offen', paid: 'bezahlt', refunded: 'erstattet' };
const KIND = { main: 'Bestellung', upsell: 'Upsell', downsell: 'Downsell' };
const date = value => new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));

export function ordersPanel(ctx) {
    const root = el('div', 'funnel-applications');
    load(ctx, root);
    const exportLink = el('a', 'button button-secondary', 'Als CSV exportieren');
    exportLink.setAttribute('href', `${ctx.api.basePath ?? ''}${BASE}/export?funnel=${ctx.funnel.id}`);
    return [el('p', 'general-hint', 'Bezahlt ist nur, was der Zahlungsanbieter bestätigt hat. Erstattungen machst du dort; sie erscheinen hier.'), root, exportLink];
}
ordersPanel.readOnly = true;

/** Fills the container with the orders of the funnel. */
export async function load(ctx, root) {
    root.replaceChildren(Object.assign(el('p', 'general-hint', 'Bestellungen werden geladen …'), { role: 'status' }));
    try {
        const { orders } = await ctx.api.request(`${BASE}?funnel=${ctx.funnel.id}`);
        if (!orders.length) {
            const next = el('a', 'button button-secondary', 'Verkaufsseite ansehen');
            next.setAttribute('href', `${ctx.api.basePath ?? ''}/buy/${ctx.funnel.id}`);
            next.setAttribute('target', '_blank');
            return root.replaceChildren(el('p', '', 'Noch keine Bestellung. Bringe Besucher auf die Verkaufsseite.'), next);
        }
        root.replaceChildren(...orders.map(order => entry(ctx, order)));
    } catch (error) {
        const alert = el('p', 'field-error', error.message || 'Die Bestellungen konnten nicht geladen werden.');
        alert.setAttribute('role', 'alert');
        root.replaceChildren(alert, button('Erneut versuchen', 'button button-secondary', () => load(ctx, root)));
    }
}

function entry(ctx, order) {
    const box = el('details', 'funnel-application');
    const summary = el('summary');
    summary.append(el('strong', '', order.name), el('span', 'campaign-state', STATUS[order.status] ?? order.status), el('span', 'campaign-meta', `${euro(order.cents)} · ${date(order.createdAt)}`));
    if (order.test) summary.append(el('span', 'campaign-state', 'Test'));
    const lines = el('ul');
    for (const item of order.items) lines.append(el('li', '', `${item.name} · ${euro(item.cents)}`));
    const source = nodeOf(ctx.funnel, order.origin)?.title ?? 'Direkt und andere Wege';
    const hook = hooksOf(ctx.funnel).find(item => item.id === order.hook)?.name ?? '–';
    const about = [`Nr. ${order.id}`, KIND[order.kind] ?? order.kind, order.parentId ? `zu Nr. ${order.parentId}` : '', order.email,
        `Quelle: ${source}`, `Aufhänger: ${hook}`, order.refunded ? `${euro(order.refunded)} erstattet` : ''].filter(Boolean).join(' · ');
    box.append(summary, el('p', 'general-hint', about), lines);
    return box;
}

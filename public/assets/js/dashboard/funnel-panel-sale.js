/** Panels of a sales funnel: sales page, order, upsell, downsell and thank-you page. */
import { el, field } from './funnel-dom.js';
import { productEditor, productSelect } from './funnel-sale-products.js';
import { ordersPanel } from './funnel-panel-orders.js';

const text = (ctx, step, key, label, kind = 'text', hint = '') => field(`funnel-field-${step}-${key}`, label, {
    kind, hint, value: ctx.funnel.sale[key], error: ctx.errors[`sale.${key}`], change: value => ctx.edit(() => { ctx.funnel.sale[key] = value; }),
});

const note = content => el('p', 'general-hint', content);

/** What the payment provider is able to do right now. */
function payment(state) {
    if (state.simulated) return el('p', 'funnel-issue', 'Testmodus ohne Zahlungsanbieter: Bestellungen werden auf einer gekennzeichneten Testseite „bezahlt“.');
    if (!state.ready) return el('p', 'funnel-issue', 'Zahlungen sind nicht eingerichtet: STRIPE_SECRET_KEY und STRIPE_WEBHOOK_SECRET fehlen. Niemand kann bestellen.');
    return note(state.test ? 'Stripe im Testmodus.' : 'Stripe ist eingerichtet.');
}

function orderPanel(ctx) {
    return [payment(ctx.funnel.sale.payment), productSelect(ctx, 'order', 'product', 'Produkt', 'Bitte wählen'),
        productSelect(ctx, 'order', 'bumpProduct', 'Zusatzangebot als Häkchen (optional)', 'Keines'),
        text(ctx, 'order', 'bumpText', 'Ein Satz zum Zusatzangebot', 'long'),
        el('h4', '', 'Pflichtangaben'),
        note('Vizyon prüft nicht, ob sie rechtlich genügen. Das klärst du selbst.'),
        text(ctx, 'order', 'orderButton', 'Beschriftung des Bestell-Buttons'),
        text(ctx, 'order', 'termsUrl', 'Link zu den AGB'), text(ctx, 'order', 'revocationUrl', 'Link zur Widerrufsbelehrung'), text(ctx, 'order', 'privacyUrl', 'Link zur Datenschutzerklärung'),
        text(ctx, 'order', 'waiverText', 'Pflicht-Häkchen, z. B. zum Erlöschen des Widerrufsrechts bei digitalen Inhalten', 'long', 'Leer: kein Häkchen.'),
        productEditor(ctx)];
}

const extraPanel = (step, intro) => ctx => [note(intro), productSelect(ctx, step, `${step}Product`, 'Produkt', 'Bitte wählen'), productEditor(ctx)];

export const SALE_PANELS = {
    order: ['Produkt und Bestellung', orderPanel],
    upsell: ['Angebot', extraPanel('upsell', 'Direkt nach der Zahlung: ein weiteres Angebot. Annehmen ist eine neue Bezahlung.')],
    downsell: ['Angebot', extraPanel('downsell', 'Nur für Käufer, die den Upsell abgelehnt haben.')],
    orders: ['Bestellungen', ordersPanel],
};

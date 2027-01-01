/** The cards of a sales funnel between the sources and the follow-up, with the book's guide values. */
import { totals } from './funnel-flow.js';
import { number } from './funnel-dom.js';

/** Low end of the guide values in percent. */
export const GUIDES = { sales: [1, '1–5'], order: [10, '10–15'], bump: [20, '20'], upsell: [3, '3–15'], downsell: [3, '3–15'] };
/** A card is only marked weak once this many people saw the step. */
const ENOUGH = 50;

/** "12 % (Richtwert …)" and whether it lies below the guide value. */
export function share(part, whole, key) {
    if (!whole) return { text: `Richtwert ${GUIDES[key][1]} %`, weak: false, rate: null };
    const rate = Math.round(part / whole * 1000) / 10;
    return { text: `${number(rate)} % (Richtwert ${GUIDES[key][1]} %)`, weak: whole >= ENOUGH && rate < GUIDES[key][0], rate };
}

/** Sales page, order, upsell, downsell, thank-you page and orders; `step` builds one card. */
export function saleSteps(funnel, source, step) {
    const sum = totals(funnel, source);
    const count = key => sum[key] ?? 0;
    const sale = funnel.sale;
    const product = id => sale.products.find(item => item.id === id);
    const card = (key, title, figure, lines, result) => ({
        ...step(key, title, figure, lines),
        weak: result?.weak ? `Engpass: nur ${number(result.rate)} % (Richtwert ${GUIDES[key === 'form' ? 'sales' : key][1]} %).` : '',
    });
    const sales = share(count('sale'), count('optin'), 'sales');
    const order = share(count('sale'), count('order'), 'order');
    const extra = (key, title) => {
        const chosen = product(sale[`${key}Product`]);
        if (!chosen) return card(key, title, '–', ['Kein Produkt gewählt: Die Seite entfällt.']);
        const result = share(count(key), count(`${key}View`), key);
        return card(key, title, `${number(count(key))} angenommen`, [chosen.name, `${number(count(`${key}View`))} gesehen · ${result.text}`], result);
    };
    const bump = share(count('bump'), count('sale'), 'bump');
    return [
        card('form', 'Verkaufsseite', `${number(count('optin'))} Aufrufe`, [`Kaufen: ${sales.text}`], sales),
        card('order', 'Bestellung', `${number(count('sale'))} bezahlt`, [
            product(sale.product)?.name ?? 'Noch kein Produkt. Wähle eines.',
            `${number(count('order'))} Aufrufe der Bestellmaske · ${order.text}`,
            ...(sale.bumpProduct ? [`Zusatzangebot: ${bump.text}`] : ['Kein Zusatzangebot.']),
        ], order),
        extra('upsell', 'Upsell'),
        extra('downsell', 'Downsell (nach „Nein“)'),
        card('thanks', 'Dankeseite', `${number(count('sale'))} Käufer`, ['Zugang zu den Dateien und nächster Funnel']),
        card('orders', 'Bestellungen', 'Liste ansehen', ['Status, Positionen, Quelle und Export']),
    ];
}

import test from 'node:test';
import assert from 'node:assert/strict';
import { share, saleSteps } from '../public/assets/js/dashboard/funnel-chain-sale.js';
import { panelOf, issues } from '../public/assets/js/dashboard/funnel-issues.js';
import { serialize } from '../public/assets/js/dashboard/funnel-model.js';
import { downloadRoute } from '../public/assets/js/dashboard/download-routes.js';

const sale = { product: 1, bumpProduct: 0, upsellProduct: 2, downsellProduct: 0, termsUrl: '', revocationUrl: '', privacyUrl: '',
    products: [{ id: 1, name: 'Audit' }, { id: 2, name: 'Plus' }], files: [], payment: { ready: true } };

test('guide values mark a step weak only with enough visitors', () => {
    assert.equal(share(0, 10, 'sales').weak, false);
    assert.equal(share(0, 100, 'sales').weak, true);
    assert.equal(share(2, 10, 'bump').rate, 20);
});

test('a sales funnel has its own cards', () => {
    const step = (key, title, figure, lines = []) => ({ key, title, figure, lines });
    const funnel = { sale, nodes: [], stats: { other: { optin: 100, order: 20, sale: 2, upsellView: 2, upsell: 1 } } };
    const cards = saleSteps(funnel, '', step);
    assert.deepEqual(cards.map(card => card.key), ['form', 'order', 'upsell', 'downsell', 'thanks', 'orders']);
    assert.equal(cards[2].figure, '1 angenommen');
    assert.match(cards[3].lines[0], /entfällt/);
});

test('errors open the right panel, missing links are reported and server facts are not sent back', () => {
    assert.equal(panelOf('sale.upsellText'), 'upsell');
    assert.equal(panelOf('sale.salesHeading'), 'form');
    assert.equal(panelOf('sale.termsUrl'), 'order');
    const funnel = { sale, nodes: [], edges: [], version: 1, newsletter: {} };
    assert.ok(issues(funnel).some(item => item.step === 'order' && /Pflichtangaben/.test(item.text)));
    const sent = serialize(funnel);
    assert.equal(sent.sale.products, undefined);
    assert.equal(sent.sale.payment, undefined);
});

test('a new sales funnel has its own address', () => {
    assert.equal(downloadRoute('#funnels/new/sale').kind, 'sale');
});

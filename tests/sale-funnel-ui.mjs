import test from 'node:test';
import assert from 'node:assert/strict';
import { judge, stations } from '../public/assets/js/dashboard/funnel-stations.js';
import { groups } from '../public/assets/js/dashboard/funnel-rows.js';
import { panelOf, issues } from '../public/assets/js/dashboard/funnel-issues.js';
import { serialize } from '../public/assets/js/dashboard/funnel-model.js';
import { downloadRoute } from '../public/assets/js/dashboard/download-routes.js';

const sale = { product: 1, bumpProduct: 0, upsellProduct: 2, downsellProduct: 0, termsUrl: '', revocationUrl: '', privacyUrl: '',
    products: [{ id: 1, name: 'Audit' }, { id: 2, name: 'Plus' }], files: [], payment: { ready: true } };

test('guide values judge a step only with enough people', () => {
    assert.equal(judge(0, 29, 'sales').state, '');
    assert.equal(judge(0, 30, 'sales').state, 'weak');
    assert.equal(judge(20, 100, 'bump').state, 'good');
    assert.equal(judge(2, 10, 'bump').rate, 20);
});

test('a sales funnel has its own stations and rows', () => {
    const funnel = { sale, nodes: [], edges: [], stats: { other: { optin: 100, order: 20, sale: 2, upsell: 1 } } };
    const list = stations(funnel);
    assert.deepEqual(list.map(item => item.key), ['visitors', 'order', 'sale', 'upsell']);
    assert.deepEqual([list[3].rate, list[3].before], [50, 2]);
    assert.deepEqual([list[2].also.key, list[2].also.rate], ['sales', 2]);
    const rows = groups(funnel).flatMap(group => group.rows);
    assert.deepEqual(rows.map(row => row.key), ['form', 'order', 'upsell', 'downsell', 'thanks', 'orders', 'followup', 'after']);
    assert.equal(rows[3].note, 'aus');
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

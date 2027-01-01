import test from 'node:test';
import assert from 'node:assert/strict';
import { judge, stations } from '../public/assets/js/dashboard/funnel-stations.js';
import { bausteine } from '../public/assets/js/dashboard/funnel-path.js';
import { panelOf, issues } from '../public/assets/js/dashboard/funnel-issues.js';
import { serialize } from '../public/assets/js/dashboard/funnel-model.js';
import { funnelRoute } from '../public/assets/js/dashboard/funnel-routes.js';

const sale = { product: 1, bumpProduct: 0, upsellProduct: 2, downsellProduct: 0, termsUrl: '', revocationUrl: '', privacyUrl: '',
    products: [{ id: 1, name: 'Audit' }, { id: 2, name: 'Plus' }], files: [], payment: { ready: true } };

test('guide values judge a step only with enough people', () => {
    assert.equal(judge(0, 29, 'sales').state, '');
    assert.equal(judge(0, 30, 'sales').state, 'weak');
    assert.equal(judge(20, 100, 'bump').state, 'good');
    assert.equal(judge(2, 10, 'bump').rate, 20);
});

test('a sales funnel has its own stations and Bausteine', () => {
    const pages = [{ role: 'sales', path: '/angebot', missing: [] }, { role: 'upsell', path: '/plus', missing: ['Überschrift fehlt'] }];
    const funnel = { sale, pages, nodes: [], edges: [], stats: { other: { optin: 100, order: 20, sale: 2, upsell: 1 } } };
    const list = stations(funnel);
    assert.deepEqual(list.map(item => item.key), ['visitors', 'order', 'sale', 'upsell']);
    assert.deepEqual([list[3].rate, list[3].before], [50, 2]);
    assert.deepEqual([list[2].also.key, list[2].also.rate], ['sales', 2]);
    const path = bausteine(funnel);
    assert.deepEqual(path.map(item => item.key), ['hooks', 'sales', 'upsell', 'confirm', 'followup', 'goal']);
    assert.deepEqual([path[2].text, path[2].warning, path[2].optional], ['Überschrift fehlt', true, true]);
});

test('errors open the right panel, missing links are reported and server facts are not sent back', () => {
    assert.equal(panelOf('sale.upsellText'), 'upsell');
    assert.equal(panelOf('sale.termsUrl'), 'order');
    const funnel = { sale, nodes: [], edges: [], version: 1, newsletter: {} };
    assert.ok(issues(funnel).some(item => item.step === 'order' && /Pflichtangaben/.test(item.text)));
    const sent = serialize(funnel);
    assert.equal(sent.sale.products, undefined);
    assert.equal(sent.sale.payment, undefined);
});

test('a new sales funnel has its own address', () => {
    assert.equal(funnelRoute('#funnels/new/sale').kind, 'sale');
});

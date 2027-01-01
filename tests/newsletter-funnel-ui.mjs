import { test } from 'node:test';
import assert from 'node:assert/strict';

function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, dataset: {}, hidden: false, value: '', checked: false, textContent: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, focus() { this.focused = true; }, closest() { return null; } };
}
globalThis.document = { createElement: element };
globalThis.location = { hash: '' };

const { PublicDownloads } = await import('../public/assets/js/downloads/public.js');
const { DownloadConfirm } = await import('../public/assets/js/downloads/confirm.js');
const { edgeStat } = await import('../public/assets/js/dashboard/funnel-flow.js');
const { downloadRoute } = await import('../public/assets/js/dashboard/downloads.js');

function root(data = {}) {
    const nodes = {}; const node = element('section'); Object.assign(node.dataset, data);
    node.querySelector = selector => nodes[/"([^"]+)"/.exec(selector)[1]] ??= element();
    return { node, get: name => node.querySelector(`[data-download="${name}"]`) };
}
const find = (tree, match) => { if (match(tree)) return tree; for (const child of tree.children || []) { const hit = find(child, match); if (hit) return hit; } return null; };
const texts = tree => [tree.textContent, ...(tree.children || []).map(texts)].join(' ');
const signUp = { id: 'a'.repeat(32), title: 'Wochenbrief', requiresEmail: true, newsletterOnly: true, newsletterExchange: true, consentText: 'Hinweis', newsletterText: 'Ja', file: null };
const file = { ...signUp, id: 'b'.repeat(32), title: 'Liste', newsletterOnly: false, newsletterExchange: false, file: { name: 'liste.pdf', size: 10 } };
const welcome = { heading: 'Noch zwei Minuten?', text: '', label: 'Ansehen', url: '/angebot' };

test('download lists leave sign-ups out; the newsletter block shows them', async () => {
    const api = { basePath: '', request: async () => ({ offers: [signUp, file] }) };
    const downloads = root(); await new PublicDownloads(downloads.node, api).load();
    assert.equal(downloads.get('list').children.length, 1); assert.match(texts(downloads.get('list')), /Liste/);
    const newsletter = root({ kind: 'newsletter' }); await new PublicDownloads(newsletter.node, api).load();
    assert.equal(newsletter.get('list').children.length, 1); assert.doesNotMatch(texts(newsletter.get('list')), /Datei|Download|Liste/);
});

test('after sending, the form shows the offer and counts its first click only', async () => {
    const signals = []; const widget = root({ kind: 'newsletter' });
    const api = { basePath: '/cms', request: async (path, payload) => (payload ? { sent: true, welcome } : { offers: [signUp] }) };
    await new PublicDownloads(widget.node, api, url => signals.push(url)).load();
    const form = find(widget.get('list').children[0], item => item.tagName === 'FORM');
    find(form, item => item.id === `download-${signUp.id}-email`).value = 'anna@example.org';
    find(form, item => item.id === `download-${signUp.id}-newsletter`).checked = true;
    await form.events.submit({ preventDefault() {} });
    const link = find(widget.get('list'), item => item.tagName === 'A' && item.textContent === 'Ansehen');
    assert.equal(link.href, '/cms/angebot'); signals.length = 0;
    link.events.click(); link.events.click();
    assert.deepEqual(signals, [`/cms/api/v1/downloads/${signUp.id}/welcome`]);
});

test('the link page of a sign-up confirms without saving a file', async () => {
    const page = root(); const saved = [];
    globalThis.fetch = async () => ({ ok: true, blob: async () => 'json' });
    const ui = new DownloadConfirm(page.node, 'T'.repeat(43), { basePath: '', request: async () => ({ title: 'Wochenbrief', newsletterOnly: true, file: null }) }, (...args) => saved.push(args));
    await ui.load();
    assert.equal(page.get('download').textContent, 'Anmeldung bestätigen'); assert.equal(page.get('heading').textContent, 'Deine Newsletter-Anmeldung');
    await page.get('download').events.click();
    assert.equal(saved.length, 0); assert.equal(page.get('done').hidden, false); assert.equal(page.get('download').hidden, true);
});

test('the diagram shows clicks after signing up as a share of those who signed up', () => {
    const funnel = { nodes: [{ id: 'optin', type: 'optin' }, { id: 'welcome', type: 'welcome' }], edges: [] };
    assert.deepEqual(edgeStat(funnel, { optin: 100, confirm: 20, welcome: 5 }, { from: 'optin', to: 'welcome' }), { count: 5, rate: 25, lost: 0, benchmark: null, before: 20, branch: true });
    assert.deepEqual(downloadRoute('#downloads/newsletter'), { tab: 'offers', id: 'newsletter' });
});

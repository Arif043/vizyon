import { test } from 'node:test';
import assert from 'node:assert/strict';

/** A tiny DOM: enough for text-only widgets that keep references to the nodes they build. */
function element(tag = 'div') {
    return { tagName: tag.toUpperCase(), children: [], attributes: {}, events: {}, dataset: {}, hidden: false, value: '', checked: false, textContent: '',
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        addEventListener(key, callback) { this.events[key] = callback; }, setAttribute(key, value) { this.attributes[key] = String(value); },
        removeAttribute(key) { delete this.attributes[key]; }, getAttribute(key) { return this.attributes[key] ?? null; },
        focus() { this.focused = true; }, closest() { return null; } };
}
globalThis.document = { createElement: element, referrer: 'https://www.linkedin.com/feed/' };
globalThis.location = { hash: '', search: '?utm_campaign=Checkliste-Q1', pathname: '/de/blog/automatisieren', hostname: 'www.example.org' };

const { PublicDownloads } = await import('../public/assets/js/downloads/public.js');
const { DownloadConfirm } = await import('../public/assets/js/downloads/confirm.js');
const { DownloadUnsubscribe } = await import('../public/assets/js/downloads/unsubscribe.js');
const { origin } = await import('../public/assets/js/downloads/funnel.js');

function root(data = {}) {
    const nodes = {}; const node = element('section'); Object.assign(node.dataset, data);
    node.querySelector = selector => { const name = /"([^"]+)"/.exec(selector)[1]; return nodes[name] ??= element(); };
    return { node, get: name => node.querySelector(`[data-download="${name}"]`) };
}
const find = (tree, hit) => { if (hit(tree)) return tree; for (const child of tree.children || []) { const found = find(child, hit); if (found) return found; } return null; };
const step = { heading: 'Sollen wir uns deinen Ablauf ansehen?', text: '30 Minuten, kostenlos.', label: 'Erstgespräch buchen', url: '/termin' };
const gated = { id: 'a'.repeat(32), title: 'Checkliste', description: '', requiresEmail: true, consentText: 'Hinweis', newsletterText: '', nextStep: null, file: { name: 'liste.pdf', size: 1258291 } };
const free = { ...gated, id: 'b'.repeat(32), requiresEmail: false, nextStep: step };

test('the origin comes from campaign parameters, else from the referring website, never from the own site', () => {
    assert.deepEqual(origin('bbbbbbb2'), { source: 'linkedin.com', campaign: 'Checkliste-Q1', entryPath: '/de/blog/automatisieren', hook: 'bbbbbbb2' });
    assert.equal(origin('', { search: '?utm_source=Newsletter', pathname: '/', hostname: 'example.org' }, 'https://google.com/').source, 'newsletter');
    assert.deepEqual(origin('<x>', { search: '', pathname: '/de', hostname: 'example.org' }, 'https://www.example.org/de/blog'), { source: '', campaign: '', entryPath: '/de', hook: '' });
    assert.equal(origin('', { search: '', pathname: '/' }, 'kein-link').source, '');
});

test('a form on screen is counted once with the hook of the page, and the request carries the origin', async () => {
    const signals = []; const sent = []; const widget = root({ hook: 'bbbbbbb2' });
    const api = { basePath: '/cms', request: async (path, payload) => { if (!payload) return { offers: [gated, free] }; sent.push(payload); return { sent: true }; } };
    await new PublicDownloads(widget.node, api, (url, body) => signals.push([url, body])).load();
    assert.deepEqual(signals, [[`/cms/api/v1/downloads/${gated.id}/views`, { source: 'linkedin.com', campaign: 'Checkliste-Q1', entryPath: '/de/blog/automatisieren', hook: 'bbbbbbb2' }]], 'Only forms are counted, free files are not; the view carries the origin, so every source of the funnel is counted on its own.');
    const form = find(widget.get('list').children[0], node => node.tagName === 'FORM');
    find(form, node => node.id === `download-${gated.id}-email`).value = 'anna@example.org'; find(form, node => node.id === `download-${gated.id}-consent`).checked = true;
    await form.events.submit({ preventDefault() {} });
    assert.deepEqual(sent[0].origin, { source: 'linkedin.com', campaign: 'Checkliste-Q1', entryPath: '/de/blog/automatisieren', hook: 'bbbbbbb2' });
});

test('a free file shows its next step once the link was used', async () => {
    const widget = root();
    await new PublicDownloads(widget.node, { basePath: '', request: async () => ({ offers: [free] }) }, () => {}).load();
    const item = widget.get('list').children[0]; const block = find(item, node => node.className === 'download-next-step');
    assert.equal(block.hidden, true); find(item, node => node.tagName === 'A').events.click();
    assert.equal(block.hidden, false); assert.equal(find(block, node => node.tagName === 'A' ).href, '/termin');
    assert.equal(find(block, node => node.tagName === 'H4').textContent, step.heading);
});

test('the link page offers the next step after the download and counts the click', async () => {
    const token = 'T'.repeat(43); const page = root(); const signals = [];
    globalThis.fetch = async () => ({ ok: true, blob: async () => 'bytes' });
    const ui = new DownloadConfirm(page.node, token, { basePath: '/cms', request: async () => ({ title: 'Checkliste', file: gated.file, nextStep: step }) }, () => {}, url => signals.push(url));
    await ui.load(); assert.equal(page.get('next').hidden, true, 'Before the download the page shows only the file.');
    await page.get('download').events.click();
    const link = find(page.get('next').children[0], node => node.tagName === 'A');
    assert.equal(page.get('next').hidden, false); assert.equal(link.textContent, 'Erstgespräch buchen');
    assert.equal(link.href, '/cms/termin', 'Site paths get the base path.');
    link.events.click(); assert.deepEqual(signals, [`/cms/api/v1/downloads/links/${token}/next`]);
    ui.reset(); assert.equal(page.get('next').hidden, true);
});

test('a link page without next step stays as it was', async () => {
    const page = root(); globalThis.fetch = async () => ({ ok: true, blob: async () => 'bytes' });
    const ui = new DownloadConfirm(page.node, 'T'.repeat(43), { basePath: '', request: async () => ({ title: 'Checkliste', file: gated.file, nextStep: null }) }, () => {}, () => {});
    await ui.load(); await page.get('download').events.click();
    assert.equal(page.get('next').hidden, true); assert.deepEqual(page.get('next').children, []);
});

test('the unsubscribe page asks first, then confirms, and explains broken links', async () => {
    const token = 'U'.repeat(43); const page = root(); const calls = []; let unsubscribed = false;
    const api = { request: async (path, payload) => { calls.push([path, payload === undefined ? 'GET' : 'POST']); if (payload) unsubscribed = true; return { title: 'Checkliste', email: 'a***@example.org', unsubscribed }; } };
    const ui = new DownloadUnsubscribe(page.node, token, api); await ui.load();
    assert.match(page.get('summary').textContent, /a\*\*\*@example\.org bekommt E-Mails zu „Checkliste“/); assert.equal(page.get('details').hidden, false); assert.equal(page.get('done').hidden, true);
    await page.get('confirm').events.click();
    assert.deepEqual(calls, [[`/api/v1/downloads/unsubscribe/${token}`, 'GET'], [`/api/v1/downloads/unsubscribe/${token}`, 'POST']]);
    assert.equal(page.get('details').hidden, true); assert.equal(page.get('done').hidden, false);
    const broken = root(); await new DownloadUnsubscribe(broken.node, 'kurz', api).load();
    assert.equal(broken.get('error').hidden, false); assert.equal(broken.get('retry').hidden, true);
    const failing = root(); await new DownloadUnsubscribe(failing.node, token, { request: async () => { throw Object.assign(new Error('Serverfehler'), { status: 500 }); } }).load();
    assert.equal(failing.get('error').hidden, false); assert.equal(failing.get('retry').hidden, false);
});

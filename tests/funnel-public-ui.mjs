import { test } from 'node:test';
import assert from 'node:assert/strict';
import { find, free, gated, root } from './Feature/Funnel/dom.mjs';

const { PublicFunnels } = await import('../public/assets/js/downloads/public.js');
const { FunnelConfirm } = await import('../public/assets/js/downloads/confirm.js');

test('the website lists offers of its language: free files link directly, others get the request form', async () => {
    const paths = []; const widget = root('download', { locale: 'en-GB' });
    const ui = new PublicFunnels(widget.node, { basePath: '/cms', request: async path => { paths.push(path); return { funnels: [gated, free] }; } });
    await ui.load();
    assert.deepEqual(paths, ['/api/v1/funnels?locale=en-GB']);
    assert.equal(widget.get('list').hidden, false); assert.equal(widget.get('empty').hidden, true); assert.equal(widget.get('loading').hidden, true);
    const [first, second] = widget.get('list').children;
    assert.ok(find(first, item => item.tagName === 'FORM'));
    const link = find(second, item => item.tagName === 'A'); assert.equal(link.href, `/cms/api/v1/downloads/${free.id}/file`);
    assert.match(find(first, item => item.className === 'download-offer-hint').textContent, /^PDF · 1\.2 MB$/);
});

test('data-offer, as website templates write it, limits the list to that funnel', async () => {
    const widget = root('download', { offer: free.id });
    await new PublicFunnels(widget.node, { basePath: '', request: async () => ({ funnels: [gated, free] }) }).load();
    assert.equal(widget.get('list').children.length, 1);
    assert.equal(find(widget.get('list'), item => item.tagName === 'FORM'), null);
});

test('loading errors offer a retry and an empty list says so', async () => {
    let fail = true; const widget = root('download');
    const ui = new PublicFunnels(widget.node, { basePath: '', request: async () => { if (fail) throw new Error('Netz weg'); return { funnels: [] }; } });
    await ui.load(); assert.equal(widget.get('error').hidden, false); assert.equal(widget.get('error-message').textContent, 'Netz weg');
    fail = false; await widget.get('retry').events.click();
    assert.equal(widget.get('error').hidden, true); assert.equal(widget.get('empty').hidden, false);
});

test('the request form checks consent, reuses its request identity after a failure and then confirms', async () => {
    const sent = []; let fail = true; const widget = root('download');
    const api = { basePath: '', request: async (path, payload) => {
        if (!payload) return { funnels: [gated] };
        sent.push([path, payload]); if (fail) { fail = false; throw Object.assign(new Error('Serverfehler'), { status: 500 }); } return { sent: true };
    } };
    await new PublicFunnels(widget.node, api).load();
    const item = widget.get('list').children[0]; const form = find(item, node => node.tagName === 'FORM');
    const email = find(form, node => node.id === `download-${gated.id}-email`); const consent = find(form, node => node.id === `download-${gated.id}-consent`);
    email.value = 'anna@example.org'; await form.events.submit({ preventDefault() {} });
    assert.equal(sent.length, 0, 'Without consent nothing is sent.'); assert.equal(consent.attributes['aria-invalid'], 'true');
    consent.checked = true; await form.events.submit({ preventDefault() {} });
    const problem = find(item, node => node.attributes.role === 'alert'); assert.equal(problem.hidden, false);
    await find(problem, node => node.tagName === 'BUTTON').events.click();
    assert.equal(sent.length, 2); assert.equal(sent[0][0], `/api/v1/funnels/${gated.id}/requests`);
    assert.match(sent[0][1].requestId, /^[a-f0-9]{32}$/); assert.equal(sent[1][1].requestId, sent[0][1].requestId);
    assert.deepEqual({ ...sent[1][1], requestId: '' }, { email: 'anna@example.org', consent: true, newsletter: false, requestId: '', website: '', origin: { source: '', campaign: '', entryPath: '', hook: '' } });
    assert.equal(form.hidden, true); assert.match(find(item, node => node.className === 'download-offer-success').children[1].textContent, /anna@example\.org/);
});

test('the link page shows the offer and downloads only on an explicit click', async () => {
    const token = 'T'.repeat(43); const page = root('download'); const requests = []; const saved = [];
    globalThis.fetch = async (url, options) => { requests.push([url, options.method]); return { ok: true, blob: async () => 'bytes' }; };
    const ui = new FunnelConfirm(page.node, token, { basePath: '/cms', request: async path => { requests.push([path, 'GET']); return { title: 'Checkliste', file: gated.file }; } }, (blob, name) => saved.push([blob, name]));
    await ui.load();
    assert.equal(page.get('title').textContent, 'Checkliste'); assert.deepEqual(requests, [[`/api/v1/funnels/links/${token}`, 'GET']]);
    await page.get('download').events.click();
    assert.deepEqual(requests[1], [`/cms/api/v1/funnels/links/${token}`, 'POST']); assert.deepEqual(saved, [['bytes', 'liste.pdf']]);
    assert.equal(page.get('done').hidden, false);
});

test('a broken or expired link explains itself without a pointless retry', async () => {
    const page = root('download');
    await new FunnelConfirm(page.node, 'kurz', { request: async () => ({}) }).load();
    assert.equal(page.get('error').hidden, false); assert.equal(page.get('retry').hidden, true);
});

test('a newsletter exchange asks for the sign-up as its one required checkbox', async () => {
    const sent = []; const widget = root('download'); const exchange = { ...gated, newsletterExchange: true, newsletterText: 'Ja, Newsletter und Ratgeber als Dankeschön.' };
    const api = { basePath: '', request: async (path, payload) => { if (!payload) return { funnels: [exchange] }; sent.push(payload); return { sent: true }; } };
    await new PublicFunnels(widget.node, api).load();
    const item = widget.get('list').children[0]; const form = find(item, node => node.tagName === 'FORM');
    assert.equal(find(form, node => node.id === `download-${gated.id}-consent`), null, 'The privacy notice is text, not a checkbox.');
    assert.ok(find(form, node => node.textContent === 'Hinweis'));
    assert.equal(find(form, node => node.tagName === 'BUTTON').textContent, 'Anmelden und Link anfordern');
    const newsletter = find(form, node => node.id === `download-${gated.id}-newsletter`); assert.equal(newsletter.required, true);
    find(form, node => node.id === `download-${gated.id}-email`).value = 'anna@example.org';
    await form.events.submit({ preventDefault() {} }); assert.equal(sent.length, 0); assert.equal(newsletter.attributes['aria-invalid'], 'true');
    newsletter.checked = true; await form.events.submit({ preventDefault() {} });
    assert.equal(sent.length, 1); assert.equal(sent[0].newsletter, true);
});

test('the website shows a preview image above the offer, decorative without alt text', async () => {
    const widget = root('download', { locale: 'de-DE' }); const withPreview = { ...gated, preview: { path: '/media/' + 'c'.repeat(32) + '/file', width: 600, height: 800, alt: 'Erste Seite' } };
    const ui = new PublicFunnels(widget.node, { basePath: '/cms', request: async () => ({ funnels: [withPreview, { ...free, preview: null }] }) });
    await ui.load();
    const [first, second] = widget.get('list').children;
    const image = first.children[0];
    assert.equal(image.tagName, 'IMG'); assert.equal(image.src, `/cms/media/${'c'.repeat(32)}/file`); assert.equal(image.alt, 'Erste Seite');
    assert.equal(image.width, 600); assert.equal(image.height, 800); assert.equal(image.loading, 'lazy');
    assert.equal(first.children[1].tagName, 'H3'); assert.equal(second.children[0].tagName, 'H3');
});

import assert from 'node:assert/strict';

// Real template/modules with a mock write API; never changes saved website values.
const endpoint = process.env.BROWSER_CDP_URL; const origin = process.env.GENERAL_TEST_ORIGIN || 'http://localhost:8889';
if (!endpoint) throw new Error('Set BROWSER_CDP_URL to an isolated Chrome debugging endpoint.');
const target = (await (await fetch(endpoint + '/json/list')).json()).find(item => item.type === 'page');
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
let sequence = 0; const pending = new Map();
socket.addEventListener('message', event => {
    const result = JSON.parse(event.data); const operation = pending.get(result.id);
    if (!operation) return;
    pending.delete(result.id); result.error ? operation.reject(new Error(JSON.stringify(result.error))) : operation.resolve(result.result);
});
const call = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence; pending.set(id, { resolve, reject }); socket.send(JSON.stringify({ id, method, params }));
});
async function evaluate(expression) {
    const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
    return result.result.value;
}
async function ready(expression) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('General content UI did not become ready.');
}
try {
    await call('Network.enable'); await call('Network.setBlockedURLs', { urls: ['*api/v1/statistics/collect*', '*api/v1/admin/general/content*'] });
    await call('Page.navigate', { url: origin + '/admin?ui-test=' + Date.now() + '#general' });
    await ready(`!!document.querySelector('#dashboard-guest:not([hidden])')`);
    const result = await evaluate(`(async () => {
        const { GeneralContent } = await import('/assets/vizyon/js/dashboard/general-content.js');
        const original = document.querySelector('#general-content'); const root = original.cloneNode(true); original.replaceWith(root);
        for (let node = root; node; node = node.parentElement) node.hidden = false;
        for (const id of ['dashboard-guest', 'dashboard-error', 'dashboard-loading']) document.getElementById(id).hidden = true;
        let writes = 0;
        const data = { schemaHash: 'test', locale: 'de-DE', canEdit: true, values: { version: 0 }, media: [], definitions: {
            contact: { type: 'container', label: 'Kontaktdaten', order: 0, elements: {
                email: { type: 'text', label: 'Kontakt-E-Mail', order: 0, validation: { format: 'email' } },
                phone: { type: 'text', label: 'Telefonnummer', order: 1, validation: { format: 'phone' } } } } },
            elements: { contact: { id: 'contact1', elements: { email: '', phone: '' } } } };
        const api = { contentLocale: 'de-DE', basePath: '', request: async (url, form) => {
            if (form) { writes++; data.elements = JSON.parse(form.get('payload')).elements; data.values.version++; }
            return data;
        } };
        const ui = new GeneralContent(root, api); await ui.load();
        const email = root.querySelector('input[type=email]'); email.value = 'ungültig'; email.dispatchEvent(new Event('input', { bubbles: true }));
        root.querySelector('form').requestSubmit();
        if (writes || ui.get('error').hidden || email.getAttribute('aria-invalid') !== 'true') throw new Error('Invalid inputs must produce linked errors before writing.');
        email.value = 'kontakt@example.test'; email.dispatchEvent(new Event('input', { bubbles: true }));
        root.querySelector('input[type=tel]').value = '+49 123 456'; root.querySelector('input[type=tel]').dispatchEvent(new Event('input', { bubbles: true }));
        root.querySelector('form').requestSubmit(); while (ui.saving) await new Promise(resolve => setTimeout(resolve, 0));
        window.generalContentTest = ui;
        return { writes, success: !ui.get('success').hidden, value: root.querySelector('input[type=email]').value, dirty: ui.dirty };
    })()`);
    assert.equal(result.writes, 1); assert.equal(result.success, true); assert.equal(result.value, 'kontakt@example.test'); assert.equal(result.dirty, false);
    for (const [width, height] of [[320, 900], [375, 900], [768, 900], [1440, 900], [812, 375]]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: innerWidth, scroll: document.documentElement.scrollWidth,
            controls: [...document.querySelectorAll('#general-content input, #general-content form button')].map(element => ({ width: element.getBoundingClientRect().width, height: element.getBoundingClientRect().height })) })`);
        assert.equal(layout.width, width); assert.ok(layout.scroll <= layout.width);
        assert.ok(layout.controls.every(control => control.width >= 48 && control.height >= 48));
    }
    await evaluate(`(async () => {
        const ui = window.generalContentTest;
        ui.api.request = async () => { throw Object.assign(new Error('Konflikt'), { status: 409 }); };
        await ui.save(); if (ui.get('reload').hidden) throw new Error('Conflicts must offer deliberate reload.');
        ui.reset(); if (!ui.get('form').hidden) throw new Error('Logout must clear rendered custom content.');
    })()`);
    console.log('Real DOM: general contact controls, inline validation, AJAX save, conflicts, reset and responsive layouts passed (mock writes only).');
} finally { socket.close(); }

import assert from 'node:assert/strict';

// Optional real-browser test. Use an isolated Chrome profile, never the user's browser session.
const endpoint = process.env.QUILL_CDP_URL;
if (!endpoint) throw new Error('Set QUILL_CDP_URL to an isolated headless Chrome debugging endpoint.');
const origin = process.env.QUILL_TEST_ORIGIN || 'http://localhost:8889';
const targets = await (await fetch(endpoint + '/json/list')).json();
const target = targets.find(item => item.type === 'page');
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.addEventListener('open', resolve, { once: true }); socket.addEventListener('error', reject, { once: true }); });
const pending = new Map(); let sequence = 0;
socket.addEventListener('message', event => {
    const data = JSON.parse(event.data); const operation = pending.get(data.id);
    if (!operation) return;
    pending.delete(data.id); data.error ? operation.reject(new Error(JSON.stringify(data.error))) : operation.resolve(data.result);
});
function call(method, params = {}) {
    return new Promise((resolve, reject) => {
        const id = ++sequence; pending.set(id, { resolve, reject }); socket.send(JSON.stringify({ id, method, params }));
    });
}
async function evaluate(expression) {
    const result = await call('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
    return result.result.value;
}
try {
    await call('Page.navigate', { url: origin + '/admin' });
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate('!!document.querySelector("#dashboard-guest:not([hidden])")')) break;
        await new Promise(resolve => setTimeout(resolve, 100));
    }
    const report = await evaluate(`(async () => {
        const root = document.querySelector('#content-browser');
        const browser = { root, get: id => root.querySelector('#content-' + id), error: error => { throw error; } };
        const { BlogRichText } = await import(root.dataset.assetsPath + '/js/dashboard/blog-richtext.js');
        const { ElementForm } = await import(root.dataset.assetsPath + '/js/dashboard/element-form.js');
        for (let node = root; node; node = node.parentElement) node.hidden = false;
        browser.get('blog').hidden = false; browser.get('blog-form').hidden = false;
        browser.get('blog-fields').disabled = false;
        browser.get('blog-custom').hidden = false;
        const fields = new ElementForm(root, () => {}, 'content-blog-element');
        fields.render({ own: { type: 'text', label: 'Aus der Config', order: 0 } }, true, { own: 'Eigener Wert' });
        if (fields.controls.get('elements.own').input.value !== 'Eigener Wert' || document.getElementById('content-blog-title')) throw new Error('Blog custom fields must come exclusively from the config.');
        let changes = 0; const rich = new BlogRichText(browser, () => changes++);
        await rich.render({ body: 'Hallo Welt' }, () => true); rich.access(true);
        rich.quill.setSelection(0, 5, 'silent');
        root.querySelector('.ql-bold').click();
        const bold = rich.payload();
        const pressed = root.querySelector('.ql-bold').getAttribute('aria-pressed');
        rich.quill.setText('Eins\\nZwei\\n', 'silent');
        rich.quill.formatLine(0, 10, 'list', 'bullet', 'user');
        const list = rich.payload();
        rich.access(false); const before = JSON.stringify(rich.payload());
        rich.quill.insertText(0, 'Forbidden', 'user');
        const readonly = before === JSON.stringify(rich.payload()) && [...root.querySelectorAll('#content-blog-toolbar button')].every(button => button.disabled);
        await rich.render({ bodyDelta: bold.bodyDelta }, () => true);
        const restored = rich.payload();
        await rich.render({ body: 'Neuer Beitrag' }, () => true);
        rich.quill.history.undo();
        window.quillTestRich = rich;
        return { version: Quill.version, bold, list, pressed, changes, readonly, restored, undoText: rich.payload().body };
    })()`);
    assert.equal(report.version, '2.0.3');
    assert.equal(report.bold.bodyDelta.ops[0].attributes.bold, true);
    assert.equal(report.pressed, 'true');
    assert.ok(report.list.bodyDelta.ops.some(op => op.attributes?.list === 'bullet'));
    assert.equal(report.readonly, true);
    assert.deepEqual(report.restored, report.bold);
    assert.equal(report.undoText, 'Neuer Beitrag');
    assert.ok(report.changes > 0);
    for (const width of [375, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
            targets: [...document.querySelectorAll('#content-blog-toolbar button')].map(button => ({ width: button.getBoundingClientRect().width, height: button.getBoundingClientRect().height })) })`);
        assert.ok(layout.scroll <= layout.width, 'Editor must not introduce horizontal overflow.');
        assert.ok(layout.targets.every(target => target.width >= 48 && target.height >= 48), 'Toolbar touch targets must be at least 48 CSS pixels.');
    }
    console.log('Real Quill 2.0.3: toolbar formatting, Delta round-trip, readonly, undo isolation and responsive layout passed.');
} finally { socket.close(); }

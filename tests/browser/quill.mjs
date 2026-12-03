import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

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
        const toolbar = root.querySelector('#content-blog-toolbar');
        if (![...toolbar.querySelectorAll('button')].every(button => button.querySelector('svg') && button.getAttribute('aria-label'))) throw new Error('Toolbar needs labelled Quill icons.');
        const header = toolbar.querySelector('select.ql-header');
        rich.quill.setSelection(0, 0, 'silent'); header.value = '2';
        header.dispatchEvent(new Event('change', { bubbles: true }));
        if (!rich.payload().bodyDelta.ops.some(op => op.attributes?.header === 2)) throw new Error('Paragraph selector must format text.');
        header.value = ''; header.dispatchEvent(new Event('change', { bubbles: true }));
        if (rich.payload().bodyDelta.ops.some(op => op.attributes?.header)) throw new Error('Normal must clear the heading.');
        rich.quill.setSelection(0, 5, 'silent');
        root.querySelector('.ql-bold').click();
        const bold = rich.payload();
        const pressed = root.querySelector('.ql-bold').getAttribute('aria-pressed');
        rich.quill.setText('Eins\\nZwei\\n', 'silent');
        rich.quill.formatLine(0, 10, 'list', 'bullet', 'user');
        const list = rich.payload();
        rich.access(false); const before = JSON.stringify(rich.payload());
        rich.quill.insertText(0, 'Forbidden', 'user');
        const readonly = before === JSON.stringify(rich.payload()) && [...root.querySelectorAll('#content-blog-toolbar button, #content-blog-toolbar select')].every(button => button.disabled);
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
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
            targets: [...document.querySelectorAll('#content-blog-toolbar button')].map(button => ({ width: button.getBoundingClientRect().width, height: button.getBoundingClientRect().height })) })`);
        assert.ok(layout.scroll <= layout.width, 'Editor must not introduce horizontal overflow.');
        assert.ok(layout.targets.every(target => target.width >= 48 && target.height >= 48), 'Toolbar touch targets must be at least 48 CSS pixels.');
    }
    if (process.env.QUILL_SCREENSHOT) {
        await call('Emulation.setDeviceMetricsOverride', { width: 793, height: 440, deviceScaleFactor: 1, mobile: false });
        const clip = await evaluate(`(() => {
            const rich = window.quillTestRich; rich.access(true);
            rich.quill.setContents({ ops: [
                { insert: 'Quill Rich Text Editor' }, { insert: '\\n', attributes: { header: 2 } },
                { insert: 'Schreibe deine Beiträge mit einer klaren, übersichtlichen Werkzeugleiste. ' },
                { insert: 'Formatiere deinen Text', attributes: { bold: true } },
                { insert: ', füge Links hinzu und strukturiere deine Inhalte mit Überschriften und Listen.\\n' }
            ] }, 'silent');
            const shell = document.querySelector('.blog-editor-shell');
            document.body.replaceChildren(shell); window.scrollTo(0, 0);
            const rect = shell.getBoundingClientRect();
            return { x: rect.x, y: rect.y, width: rect.width, height: rect.height, scale: 1 };
        })()`);
        const screenshot = await call('Page.captureScreenshot', { format: 'png', clip, captureBeyondViewport: true });
        await writeFile(process.env.QUILL_SCREENSHOT, Buffer.from(screenshot.data, 'base64'));
    }
    if (!process.env.QUILL_SCREENSHOT) {
        const publication = await evaluate(`(async () => {
            const old = document.querySelector('#content-browser'); const root = old.cloneNode(true); old.replaceWith(root);
            const { ContentBrowser } = await import(root.dataset.assetsPath + '/js/dashboard/content.js');
            const page = { key: 'journal', label: 'Journal', locale: 'de-DE', canEdit: true, languageAvailable: true,
                schemaHash: 'browser-test', sections: [], blog: { topic: 'garden', label: 'Blog', elements: {} } };
            let post = { id: 'a'.repeat(32), version: 1, body: 'Gespeicherter Text', elements: {}, status: 'draft' };
            const api = { basePath: '', contentLocale: 'de-DE', request: async (url, payload) => {
                if (payload) {
                    if (payload.version !== post.version) throw new Error('Wrong version');
                    post = { ...post, version: post.version + 1, status: url.includes('/unpublish?') ? 'draft' : 'published' };
                }
                return url.startsWith('/api/v1/posts/') ? { ...page, post } : page;
            } };
            const browser = new ContentBrowser(root, api); window.confirm = () => true;
            await browser.load('#content/journal/blog/posts/' + post.id);
            if (browser.get('blog-publish').hidden) throw new Error('Publish action missing');
            browser.get('blog-publish').click();
            while (browser.saving) await new Promise(resolve => setTimeout(resolve, 0));
            if (browser.get('blog-unpublish').hidden || browser.get('success').textContent !== 'Beitrag veröffentlicht.') throw new Error('Publication feedback missing');
            browser.get('blog-unpublish').click();
            while (browser.saving) await new Promise(resolve => setTimeout(resolve, 0));
            if (!browser.get('blog-unpublish').hidden || browser.blog.post.status !== 'draft') throw new Error('Withdrawal failed');
            return browser.blog.richText.payload().body;
        })()`);
        assert.equal(publication, 'Gespeicherter Text');
        console.log('Real DOM: publication/withdrawal buttons, AJAX version tokens and status feedback passed (mock API, no database writes).');
    }
    console.log('Real Quill 2.0.3: toolbar formatting, Delta round-trip, readonly, undo isolation and responsive layout passed.');
} finally { socket.close(); }

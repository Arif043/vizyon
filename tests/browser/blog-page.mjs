import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// Read-only smoke test against a published post, using an isolated browser profile.
const endpoint = process.env.BROWSER_CDP_URL;
const path = process.env.BLOG_TEST_PATH;
if (!endpoint || !path) throw new Error('Set BROWSER_CDP_URL and BLOG_TEST_PATH to a published example post.');
const origin = process.env.BLOG_TEST_ORIGIN || 'http://localhost:8889';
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
async function loaded(expected) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate(`location.pathname === ${JSON.stringify(expected)} && document.readyState === 'complete' && !!document.querySelector('main h1')`)) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Post navigation did not complete.');
}
try {
    await call('Page.navigate', { url: origin + path }); await loaded(path);
    const detail = await evaluate(`({ title: document.querySelector('main h1').textContent,
        canonical: new URL(document.querySelector('link[rel=canonical]').href).pathname,
        body: document.querySelectorAll('main .blog-text').length, back: new URL(document.querySelector('.blog-post-back').href).pathname })`);
    assert.ok(detail.title.trim()); assert.equal(detail.canonical, path); assert.equal(detail.body, 1);
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
            target: document.querySelector('.blog-post-back').getBoundingClientRect().height })`);
        assert.ok(layout.scroll <= layout.width, 'Post pages must not overflow horizontally.'); assert.ok(layout.target >= 48);
    }
    if (process.env.BLOG_SCREENSHOT) {
        const screenshot = await call('Page.captureScreenshot', { format: 'png' });
        await writeFile(process.env.BLOG_SCREENSHOT, Buffer.from(screenshot.data, 'base64'));
    }
    await evaluate(`document.querySelector('.blog-post-back').click()`); await loaded(detail.back);
    assert.equal(await evaluate(`!![...document.querySelectorAll('main article a')].find(link => new URL(link.href).pathname === ${JSON.stringify(path)})`), true);
    await evaluate(`[...document.querySelectorAll('main article a')].find(link => new URL(link.href).pathname === ${JSON.stringify(path)}).click()`);
    await loaded(path);
    assert.equal(await evaluate(`document.querySelector('main h1').textContent`), detail.title);
    console.log('Published blog page: canonical URL, responsive layout, topic backlink and overview-to-post navigation passed (read-only).');
} finally { socket.close(); }

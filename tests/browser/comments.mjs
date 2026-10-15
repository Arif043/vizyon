import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';

// Uses real templates/modules with a mock write API: never submits comments to the user's DB.
const endpoint = process.env.BROWSER_CDP_URL; const path = process.env.BLOG_TEST_PATH;
if (!endpoint || !path) throw new Error('Set BROWSER_CDP_URL and BLOG_TEST_PATH to a published example post with comments enabled.');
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
async function ready(expression) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Comment UI did not become ready.');
}
try {
    await call('Page.navigate', { url: origin + path });
    await ready(`!!document.querySelector('[data-public-comments] [data-comment=fields]:not(:disabled)')`);
    const publicResult = await evaluate(`(async () => {
        const original = document.querySelector('[data-public-comments]'); const root = original.cloneNode(true); original.replaceWith(root);
        const { PublicComments } = await import('/assets/vizyon/js/comments/public.js');
        let writes = 0; const ids = [];
        const api = { request: async (url, payload) => {
            if (payload) {
                ids.push(payload.requestId); writes++;
                if (writes === 1) throw Object.assign(new Error('Testfeldfehler'), { status: 422, fields: { body: 'Text prüfen' } });
                return { submitted: true };
            }
            return { enabled: true, comments: [], total: 0, offset: 0, limit: 50 };
        } };
        const ui = new PublicComments(root, api); await ui.load();
        ui.get('authorName').value = 'Testbesucher'; ui.get('body').value = 'Mein Testkommentar';
        ui.get('form').requestSubmit(); while (ui.busy) await new Promise(resolve => setTimeout(resolve, 0));
        if (ui.get('body').value !== 'Mein Testkommentar' || ui.get('body').getAttribute('aria-invalid') !== 'true') throw new Error('Field errors must preserve visitor input.');
        ui.get('retry').click(); while (ui.busy) await new Promise(resolve => setTimeout(resolve, 0));
        window.commentTestPublic = ui;
        return { writes, sameId: ids[0] === ids[1], success: !ui.get('success').hidden, pendingVisible: ui.get('list').children.length };
    })()`);
    assert.equal(publicResult.writes, 2); assert.equal(publicResult.sameId, true);
    assert.equal(publicResult.success, true); assert.equal(publicResult.pendingVisible, 0);
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
            target: document.querySelector('[data-comment=submit]').getBoundingClientRect().height })`);
        assert.ok(layout.scroll <= layout.width); assert.ok(layout.target >= 48);
    }
    await call('Page.navigate', { url: origin + '/admin' });
    await ready(`!!document.querySelector('#dashboard-guest:not([hidden])')`);
    const moderated = await evaluate(`(async () => {
        const original = document.querySelector('#content-browser'); const root = original.cloneNode(true); original.replaceWith(root);
        for (let node = root; node; node = node.parentElement) node.hidden = false;
        const { ContentBrowser } = await import('/assets/vizyon/js/dashboard/content.js');
        const id = 'a'.repeat(32); const page = { key: 'journal', label: 'Blog', locale: 'de-DE', canEdit: false,
            schemaHash: 'test', sections: [], blog: { topic: 'garden', commentsEnabled: true, elements: {} } };
        const post = { id, version: 1, body: 'Unveränderter Beitrag', elements: {}, commentCount: 1 };
        let comment = { id: 'b'.repeat(32), authorName: '<literal>', body: '<literal>', createdAt: new Date().toISOString(), status: 'pending', version: 1 };
        let writes = 0;
        const api = { contentLocale: 'de-DE', basePath: '', request: async (url, payload) => {
            if (!url.includes('/comments')) return url.includes('/blog/') ? { ...page, post } : page;
            if (payload) {
                writes++; if (payload.version !== comment.version) throw new Error('Wrong moderation version');
                comment = { ...comment, status: url.includes('/approve?') ? 'approved' : 'hidden', version: comment.version + 1 };
                return { comment };
            }
            return { enabled: true, schemaHash: 'test', comments: [comment], total: 1, offset: 0, limit: 50 };
        } };
        const browser = new ContentBrowser(root, api); await browser.load('#content/journal/blog/posts/' + id);
        await browser.blog.comments.load();
        const button = [...root.querySelectorAll('#content-comments-list button')].find(item => item.textContent === 'Freigeben');
        button.click(); while (browser.saving) await new Promise(resolve => setTimeout(resolve, 0));
        return { writes, readonly: browser.get('blog-fields').disabled,
            status: browser.get('comments-list').textContent.includes('Freigegeben'),
            literal: browser.get('comments-list').querySelector('.comment-text').textContent };
    })()`);
    assert.equal(moderated.writes, 1); assert.equal(moderated.readonly, true);
    assert.equal(moderated.status, true); assert.equal(moderated.literal, '<literal>');
    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const layout = await evaluate(`({ viewport: innerWidth, width: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
            targets: [...document.querySelectorAll('#content-comments-list button')].map(button => ({ width: button.getBoundingClientRect().width, height: button.getBoundingClientRect().height })) })`);
        assert.equal(layout.viewport, width); assert.ok(layout.scroll <= layout.width);
        assert.ok(layout.targets.every(target => target.width >= 48 && target.height >= 48));
    }
    if (process.env.COMMENTS_SCREENSHOT) {
        const clip = await evaluate(`(() => { const rect = document.querySelector('#content-comments-panel').getBoundingClientRect();
            return { x: rect.x + scrollX, y: rect.y + scrollY, width: rect.width, height: rect.height, scale: 1 }; })()`);
        const screenshot = await call('Page.captureScreenshot', { format: 'png', clip, captureBeyondViewport: true });
        await writeFile(process.env.COMMENTS_SCREENSHOT, Buffer.from(screenshot.data, 'base64'));
    }
    console.log('Real DOM: optional visitor form, preserved field errors, idempotent retry, pending privacy, responsive layout and moderator approval passed (mock writes only).');
} finally { socket.close(); }

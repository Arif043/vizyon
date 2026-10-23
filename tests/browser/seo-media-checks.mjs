import assert from 'node:assert/strict';
import { writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/** Exercises real native inputs and local editing against the isolated general-dialog fixture. */
export async function seoMediaChecks({ call, evaluate, wait, fixture, root }) {
    await call('Emulation.setDeviceMetricsOverride', { width: 375, height: 900, deviceScaleFactor: 1, mobile: false });
    await evaluate('document.getElementById("seo-open").click()');
    await wait('document.getElementById("seo-dialog").open && document.getElementById("seo-loading").hidden');
    assert.equal(await evaluate('document.getElementById("seo-preview-picker-label").textContent'), 'Datei ersetzen');
    assert.equal(await evaluate('getComputedStyle(document.getElementById("seo-preview")).opacity'), '0');
    await wait('document.querySelector("#seo-preview-thumbnail img")?.naturalWidth > 0');
    await evaluate(`(async () => {
        const file=new File([await (await fetch('/seo-image.png')).blob()], 'neu.png', {type:'image/png'});
        const transfer=new DataTransfer(); transfer.items.add(file);
        const input=document.getElementById('seo-preview'); input.files=transfer.files;
        input.dispatchEvent(new Event('change', {bubbles:true}));
    })()`);
    await wait('document.querySelector("#seo-preview-thumbnail img").naturalWidth > 0');
    assert.match(await evaluate('document.getElementById("seo-preview-selected").textContent'), /neu\.png/);
    assert.equal(await evaluate('document.getElementById("seo-preview-current").hidden'), true);
    assert.equal(await evaluate('document.getElementById("seo-preview-empty").hidden'), true);

    await evaluate('document.getElementById("seo-preview-edit").click()');
    await wait('document.getElementById("image-editor").open && !document.getElementById("image-editor-apply").disabled');
    await evaluate('document.getElementById("image-editor-apply").click()');
    await wait('!document.getElementById("image-editor").open');
    await wait('document.getElementById("seo-preview-selected").textContent.includes(document.getElementById("seo-preview").files[0].name)');
    assert.equal(fixture.writes, 0, 'Selecting and editing must not upload.');
    const selected = await evaluate('document.getElementById("seo-preview").files[0].name');
    const pendingUrl = await evaluate('document.querySelector("#seo-preview-thumbnail img").src');
    fixture.fail = true;
    await evaluate('document.getElementById("seo-save").click()');
    await wait('!document.getElementById("seo-error").hidden && document.getElementById("seo-loading").hidden');
    assert.equal(await evaluate('document.getElementById("seo-preview").files[0].name'), selected);
    assert.equal(await evaluate('document.querySelector("#seo-preview-thumbnail img").src'), pendingUrl);
    await evaluate('document.getElementById("seo-close").click(); document.getElementById("seo-open").click()');
    assert.equal(await evaluate('document.getElementById("seo-preview").files[0].name'), selected);
    fixture.fail = false;
    await evaluate('document.getElementById("seo-retry").click()');
    await wait('!document.getElementById("seo-success").hidden && document.getElementById("seo-loading").hidden');
    assert.equal(fixture.writes, 2); assert.match(fixture.payloads[1], /name="preview"; filename=/);
    assert.equal(await evaluate('document.getElementById("seo-preview").files.length'), 0);
    assert.equal(await evaluate('document.getElementById("seo-preview-picker-label").textContent'), 'Datei ersetzen');
    assert.match(await evaluate('document.getElementById("seo-preview-selected").textContent'), /Gespeichertes Bild/);
    await wait('document.querySelector("#seo-preview-thumbnail img").naturalWidth > 0');
    assert.match(await evaluate('document.querySelector("#seo-preview-thumbnail img").src'), /\/seo-saved\.png$/);
    await evaluate('document.getElementById("seo-remove-preview").click()');
    assert.equal(await evaluate('document.getElementById("seo-preview-thumbnail").hidden'), true);
    assert.equal(await evaluate('document.getElementById("seo-preview-picker-label").textContent'), 'Datei auswählen');
    await evaluate('document.getElementById("seo-remove-preview").click()');
    await wait('document.querySelector("#seo-preview-thumbnail img").naturalWidth > 0');

    for (const width of [320, 375, 768, 1440]) {
        await call('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        const metrics = await evaluate(`(() => { const dialog=document.getElementById('seo-dialog'); const input=document.getElementById('seo-preview');
            return {overflow:dialog.scrollWidth>dialog.clientWidth+1,touch:input.getBoundingClientRect().height}; })()`);
        assert.equal(metrics.overflow, false); assert.ok(metrics.touch >= 48);
    }
    await call('Emulation.setDeviceMetricsOverride', { width: 375, height: 900, deviceScaleFactor: 1, mobile: false });
    await evaluate('document.getElementById("seo-preview").closest(".general-field").scrollIntoView()');
    const screenshot = await call('Page.captureScreenshot', { format: 'png' });
    await writeFile(join(root, 'var/ui-tests/seo-media-375.png'), Buffer.from(screenshot.data, 'base64'));
    console.log('SEO image picker: saved/local previews, actual local editor, failure retention, retry/save, removal and 320–1440px layout passed.');
}

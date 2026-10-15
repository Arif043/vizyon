import { ImageWorker, disposeImages } from '/assets/js/images/worker-client.js';
import { editImage } from '/assets/js/images/editor.js';
import { GeneralSettings } from '/assets/js/dashboard/general.js';
import { SeoSettings } from '/assets/js/dashboard/seo.js';
import { ElementForm } from '/assets/js/dashboard/element-form.js';
import { demoImage } from '/image-demo.js';

const get = id => document.getElementById(id);
const check = (condition, message) => { if (!condition) throw new Error(message); };
const pause = () => new Promise(resolve => setTimeout(resolve, 10));
const socialPresets = ['clarendon', 'gingham', 'juno', 'lark', 'ludwig', 'valencia'];
async function until(condition) { const start = Date.now(); while (!condition()) { if (Date.now() - start > 5000) throw new Error('Timeout: ' + condition); await pause(); } }
const loaded = () => until(() => !get('image-editor-apply').disabled || !get('image-editor-error').hidden);
async function sample(type = 'image/png', width = 8, height = 4) {
    const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height;
    const context = canvas.getContext('2d'); context.fillStyle = '#ff0000'; context.fillRect(0, 0, width / 2, height);
    context.fillStyle = '#00ff00'; context.fillRect(width / 2, 0, width / 2, height);
    return new File([await new Promise(resolve => canvas.toBlob(resolve, type))], 'fixture.' + type.split('/')[1], { type });
}
async function size(file, width, height) {
    const bitmap = await createImageBitmap(file); check(bitmap.width === width && bitmap.height === height, `Unexpected ${bitmap.width}×${bitmap.height}`); bitmap.close();
}
function select(input, file) { const transfer = new DataTransfer(); transfer.items.add(file); input.files = transfer.files; input.dispatchEvent(new Event('change', { bubbles: true })); }
async function resize(width, height) {
    get('image-editor-width').value = width; get('image-editor-height').value = height;
    get('image-editor-resize').requestSubmit(); await until(() => get('image-editor').getAttribute('aria-busy') === 'false');
}
async function apply() { get('image-editor-apply').click(); await until(() => !get('image-editor').open); }
async function run() {
    const results = []; get('run-tests').disabled = true;
    const report = text => { results.push(text); get('result').textContent = results.join('\n'); };
    try {
        for (const type of ['image/png', 'image/jpeg', 'image/webp']) {
            const client = new ImageWorker(); let data = await client.request('load', { file: await sample(type) });
            check(data.width === 8 && data.height === 4, type + ' decoding'); disposeImages(data);
            for (const action of [{ type: 'crop', x: 0, y: 0, width: 4, height: 2 }, { type: 'rotate' }, { type: 'horizontal' }, { type: 'vertical' }, { type: 'resize', width: 4, height: 8 }]) {
                data = await client.request('edit', { action }); disposeImages(data);
            }
            await size((await client.request('export')).blob, 4, 8);
            disposeImages(await client.request('look', { look: { preset: 'mono', brightness: 10 } }));
            const filtered = await createImageBitmap((await client.request('export')).blob); const checkCanvas = document.createElement('canvas'); checkCanvas.width = 4; checkCanvas.height = 8;
            checkCanvas.getContext('2d').drawImage(filtered, 0, 0); filtered.close(); const filteredPixel = checkCanvas.getContext('2d').getImageData(0, 0, 1, 1).data;
            check(filteredPixel[0] === filteredPixel[1] && filteredPixel[1] === filteredPixel[2], 'Export includes real Jimp filters');
            data = await client.request('reset'); check(data.width === 8, 'reset'); disposeImages(data); client.stop();
        }
        const canvas = document.createElement('canvas'); canvas.width = 1600; canvas.height = 1000;
        const transparent = new ImageWorker(); const preview = await transparent.request('load', { file: await new Promise(resolve => canvas.toBlob(resolve)) });
        check(preview.width === 1600 && preview.preview.width === 1200, 'Only preview may be downscaled'); disposeImages(preview);
        const png = (await transparent.request('export')).blob; await size(png, 1600, 1000);
        const bitmap = await createImageBitmap(png); canvas.getContext('2d').drawImage(bitmap, 0, 0); bitmap.close();
        check(canvas.getContext('2d').getImageData(0, 0, 1, 1).data[3] === 0, 'PNG alpha must survive'); transparent.stop();
        report('✓ PNG, JPEG, WebP: echter Worker, alle Jimp-Werkzeuge, Export und Reset');
        const file = await sample(); await socialExportChecks(file);
        report('✓ Sechs Instagram-inspirierte Looks: echte Miniaturen, identische Vorschau-/Exportpixel');
        const result = editImage(file); await loaded();
        check(get('image-editor-error').hidden, get('image-editor-error-message').textContent);
        await gridChecks(); report('✓ Filterraster und mehrzeilige Korrekturen: kein horizontaler Überlauf, feste Vorschau/Regler, Tastaturfokus');
        await filterChecks();
        await resize(9000, 1); check(!get('image-editor-error').hidden && !get('image-editor-apply').disabled, 'Recoverable edit error');
        await resize(4, 2); check(get('image-editor-error').hidden, 'Error cleared'); await apply(); await size(await result, 4, 2);
        report('✓ Dialog: Vorschau, Größenänderung, Fehler/Korrektur und Übernehmen');
        const invalid = editImage(new File(['not an image'], 'invalid.png', { type: 'image/png' })); await loaded();
        check(!get('image-editor-error').hidden && !get('image-editor-empty').hidden && get('image-editor-apply').disabled, 'Invalid source states');
        get('image-editor-retry').click(); await until(() => get('image-editor').getAttribute('aria-busy') === 'false');
        get('image-editor-close').click(); check(await invalid === null, 'Cancel must return null');
        report('✓ Ungültige Datei: Fehler, Leerzustand, Wiederholen und Abbrechen');
        let writes = 0; let payload;
        const api = { request: async (url, body) => { writes++; payload = body; return { defaultTitle: 'Test', favicon: null, seo: {} }; } };
        const general = new GeneralSettings(get('general-settings'), api); general.setAccess(true); general.render({ defaultTitle: 'Test' });
        select(get('website-favicon'), file); get('favicon-edit').click(); await loaded(); get('image-editor-close').click(); await pause();
        check(get('website-favicon').files[0] === file && writes === 0, 'Cancel changed favicon');
        get('favicon-edit').click(); await loaded(); await resize(2, 2); await apply(); await pause();
        await size(get('website-favicon').files[0], 2, 2); check(writes === 0, 'Editor must not upload');
        await general.save(); check(writes === 1 && payload.get('favicon').type === 'image/png', 'Favicon multipart');
        report('✓ Favicon: Abbrechen unverändert, Bearbeitung lokal, Multipart erst beim Speichern (Mock)');
        const seo = new SeoSettings(get('general-settings'), api); seo.setAccess(true); seo.configure({ seo: {} }); seo.render({}); seo.loaded = true;
        await seo.open(); select(get('seo-logo'), file); get('seo-logo-edit').click(); await loaded();
        check(get('seo-dialog').open, 'Nested SEO modal remains'); await resize(3, 3); await apply(); await pause();
        await size(get('seo-logo').files[0], 3, 3); await seo.save(); check(writes === 2 && payload.get('logo').type === 'image/png', 'SEO multipart'); seo.close();
        report('✓ SEO: verschachtelter Dialog, Bildübernahme und bestehender Speicherweg');
        let changes = 0; const editor = new ElementForm(get('element-fixture'), () => changes++, 'test');
        const saved = URL.createObjectURL(file); const definitions = { photo: { type: 'image', label: 'Bild' }, gallery: { type: 'image_series', label: 'Galerie' } };
        editor.render(definitions, true, { photo: { mediaId: 'm1', alt: 'Bildtext' }, gallery: [{ id: 'stable-id', mediaId: 'm1', alt: 'Galerietext' }] }, [{ id: 'm1', url: saved }]);
        get('test-fields').querySelectorAll('button')[0].click(); await loaded(); await resize(4, 2); await apply(); await pause();
        check(changes === 1 && editor.state.photo.alt === 'Bildtext' && editor.state.photo.mediaId === 'm1', 'Saved image edit retains metadata');
        const gallery = [...get('test-fields').querySelectorAll('button')].filter(button => button.textContent === 'Bild bearbeiten')[1]; gallery.click(); await loaded(); await resize(2, 2); await apply(); await pause();
        check(editor.state.gallery.items[0].id === 'stable-id' && editor.state.gallery.items[0].alt === 'Galerietext', 'Gallery identity/alt');
        const form = editor.payload({ values: { version: 1 }, schemaHash: 'test' }); check(form.get('f0') instanceof File && form.get('f1') instanceof File && writes === 2, 'Atomic payload without uploading'); URL.revokeObjectURL(saved);
        report('✓ Gespeicherte Bilder und Bilderserien: IDs/Alternativtexte erhalten, gemeinsamer Upload-Payload');
        await layoutChecks(); report('✓ Hochformat, Querformat, Panorama und kleine Bilder: vollständig im Vorschaufenster, ohne Werkzeug-Überlagerung');
        report('PASS: Alle Browserprüfungen bestanden. Keine echten Daten gespeichert.');
    } catch (error) { get('result').textContent += '\nFAIL: ' + error.stack; }
    finally { get('run-tests').disabled = false; }
}
async function layoutChecks() {
    const large = document.documentElement.classList.contains('large-text');
    for (const [width, height, enlarged] of [[702, 1223, false], [1223, 702, false], [2400, 200, false], [32, 32, false], [702, 1223, true]]) {
        document.documentElement.classList.toggle('large-text', enlarged);
        const result = editImage(await sample('image/png', width, height)); await loaded(); await new Promise(requestAnimationFrame);
        const canvas = get('image-editor-canvas').getBoundingClientRect(); const frame = get('image-editor-preview').getBoundingClientRect(); const tools = get('image-editor-controls').getBoundingClientRect();
        check(canvas.width > 0 && canvas.height > 0 && canvas.top >= frame.top - 1 && canvas.bottom <= frame.bottom + 1 && canvas.left >= frame.left - 1 && canvas.right <= frame.right + 1, `Image ${width}×${height} (large text: ${enlarged}) escaped preview: ${JSON.stringify({ canvas, frame })}`);
        check(canvas.bottom <= tools.top + 1 || canvas.right <= tools.left + 1, 'Image overlaps controls');
        get('image-editor-close').click(); await result;
    }
    document.documentElement.classList.toggle('large-text', large);
}
async function filterChecks() {
    for (const key of socialPresets) {
        const button = document.querySelector(`[data-image-preset="${key}"]`); button.click();
        await until(() => !get('image-editor-apply').disabled);
        check(button.getAttribute('aria-pressed') === 'true' && get('image-editor-filter-name').textContent === button.textContent, key + ' selection');
        check(button.querySelector('canvas').width > 1, key + ' thumbnail');
    }
    const mono = document.querySelector('[data-image-preset="mono"]'); mono.click();
    await until(() => !get('image-editor-apply').disabled);
    let pixel = get('image-editor-canvas').getContext('2d').getImageData(0, 0, 1, 1).data;
    check(pixel[0] === pixel[1] && pixel[1] === pixel[2] && mono.getAttribute('aria-pressed') === 'true', 'Visible monochrome preview');
    get('image-editor-compare').click(); await until(() => get('image-editor-compare').getAttribute('aria-pressed') === 'true');
    check(get('image-editor-apply').disabled, 'Comparison cannot be exported accidentally');
    pixel = get('image-editor-canvas').getContext('2d').getImageData(0, 0, 1, 1).data; check(pixel[0] > pixel[1], 'Compare unfiltered pixels');
    get('image-editor-compare').click(); await until(() => !get('image-editor-apply').disabled);
    get('image-editor-tab-adjust').click(); const brightness = get('image-editor-brightness');
    for (const value of [10, 20, 30, -15, 5]) { brightness.value = value; brightness.dispatchEvent(new Event('input', { bubbles: true })); }
    check(get('image-editor-apply').disabled, 'Pending sliders block stale export'); await until(() => !get('image-editor-apply').disabled);
    check(get('image-editor-brightness-value').textContent === '5', 'Latest slider intent survives');
    get('image-editor-clear-look').click(); await until(() => !get('image-editor-apply').disabled);
    for (const [key, value] of [['warmth', 40], ['hue', 30], ['sharpness', 30], ['blur', 20], ['vignette', 40]]) {
        document.querySelector(`[data-image-adjust="${key}"]`).click(); const range = get('image-editor-' + key); check(range.getClientRects().length > 0, key + ' control visible');
        range.value = value; range.dispatchEvent(new Event('input', { bubbles: true })); await until(() => !get('image-editor-apply').disabled);
    }
    get('image-editor-clear-look').click(); await until(() => !get('image-editor-apply').disabled);
    get('image-editor-tab-format').click(); get('image-editor-crop-ratio').value = '1'; get('image-editor-crop-ratio').dispatchEvent(new Event('change'));
    check(get('image-editor-canvas').hasAttribute('data-cropping') && get('image-editor-apply').disabled, 'Interactive crop selection');
    get('image-editor-canvas').dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true, cancelable: true }));
    get('image-editor-crop-apply').click(); await until(() => !get('image-editor-apply').disabled);
    check(get('image-editor-width').value === get('image-editor-height').value, 'Square crop applied to actual pixels');
    get('image-editor-reset').click(); await until(() => !get('image-editor-apply').disabled);
    check(get('image-editor-width').value === '8' && get('image-editor-brightness').value === '0', 'Complete reset includes geometry/effects');
}
async function gridChecks() {
    const grid = document.querySelector('.image-editor-presets'); const buttons = [...grid.querySelectorAll('button')];
    const range = get('image-editor-intensity').getBoundingClientRect(); const preview = get('image-editor-preview').getBoundingClientRect();
    check(grid.scrollWidth <= grid.clientWidth, 'Filter grid has horizontal overflow');
    check(new Set(buttons.map(button => button.offsetTop)).size > 1, 'Filters must wrap into rows');
    check(buttons.every(button => button.querySelector('span').getBoundingClientRect().bottom <= button.getBoundingClientRect().bottom), 'Filter labels escape their grid row');
    buttons.at(-1).focus(); await new Promise(requestAnimationFrame);
    const last = buttons.at(-1).getBoundingClientRect(); const frame = grid.getBoundingClientRect();
    check(last.top >= frame.top && last.bottom <= frame.bottom, 'Keyboard focus must be fully visible inside the grid');
    check(get('image-editor-intensity').getBoundingClientRect().top === range.top && get('image-editor-preview').getBoundingClientRect().top === preview.top, 'Scrolling filters moved preview or intensity');
    check(frame.bottom <= range.top, 'Filter grid overlaps intensity');
    get('image-editor-tab-adjust').click(); const choice = document.querySelector('.image-editor-adjust-choice');
    check(choice.scrollWidth <= choice.clientWidth, 'Correction choices have horizontal overflow');
    const corrections = [...choice.querySelectorAll('button')]; corrections.at(-1).focus(); await new Promise(requestAnimationFrame);
    const selected = corrections.at(-1).getBoundingClientRect(); const bounds = choice.getBoundingClientRect();
    check(selected.top >= bounds.top && selected.bottom <= bounds.bottom, 'Correction keyboard focus must remain visible');
    get('image-editor-tab-filters').click(); buttons[0].focus();
}
async function socialExportChecks(file) {
    const client = new ImageWorker(); const canvas = document.createElement('canvas'); canvas.width = 8; canvas.height = 4;
    const context = canvas.getContext('2d');
    try {
        const loaded = await client.request('load', { file });
        check(loaded.presets.length === 18, 'All eighteen preset thumbnails are generated'); disposeImages(loaded);
        for (const preset of socialPresets) {
            const preview = await client.request('look', { look: { preset, intensity: 50 } });
            context.drawImage(preview.preview, 0, 0); const expected = context.getImageData(0, 0, 8, 4).data; disposeImages(preview);
            const output = await createImageBitmap((await client.request('export')).blob);
            context.drawImage(output, 0, 0); output.close(); const actual = context.getImageData(0, 0, 8, 4).data;
            check(actual.every((value, index) => value === expected[index]), preset + ' preview/export mismatch');
        }
    } finally { client.stop(); }
}
get('run-tests').addEventListener('click', run);
get('manual').addEventListener('click', async () => editImage(await demoImage(1200, 800)));
get('portrait').addEventListener('click', async () => editImage(await demoImage(702, 1223)));
get('large-text').addEventListener('click', () => document.documentElement.classList.toggle('large-text'));

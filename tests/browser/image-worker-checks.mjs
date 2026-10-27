import assert from 'node:assert/strict';

/** Runs the shipped, rebuilt worker in Chrome, not Node's source-module imports. */
export async function imageWorkerChecks(evaluate) {
    const result = await evaluate(`(async () => {
        const worker = new Worker('/assets/vendor/jimp/editor-worker.js', {type: 'module'});
        let sequence = 0, pending;
        worker.onmessage = ({data}) => {
            data.preview?.close(); data.presets?.forEach(item => item.preview.close());
            if (!pending || data.id !== pending.id) return;
            clearTimeout(pending.timeout);
            data.error ? pending.reject(new Error(data.error)) : pending.resolve(data);
            pending = null;
        };
        worker.onerror = event => pending?.reject(new Error(event.message));
        const send = (type, payload = {}) => new Promise((resolve, reject) => {
            const id = ++sequence, timeout = setTimeout(() => reject(new Error('Worker timed out: ' + type)), 12000);
            pending = {id, resolve, reject, timeout}; worker.postMessage({id, type, ...payload});
        });
        try {
            const {presets} = await import('/assets/js/images/presets.js');
            const canvas = new OffscreenCanvas(8, 6), context = canvas.getContext('2d');
            context.fillStyle = '#785028'; context.fillRect(0, 0, 8, 6);
            context.fillStyle = '#3090c0'; context.fillRect(2, 2, 4, 2);
            let formats = 0, filters = 0, edits = 0;
            for (const type of ['image/png', 'image/jpeg', 'image/webp']) {
                const file = await canvas.convertToBlob({type});
                if (file.type !== type) throw new Error('Missing browser codec: ' + type);
                const loaded = await send('load', {file});
                if (loaded.width !== 8 || loaded.height !== 6) throw new Error('Invalid loaded dimensions.');
                formats++;
                for (const preset of Object.keys(presets)) {
                    const output = await send('look', {look: {preset, intensity: 80, hue: 20, sharpness: 25, blur: 10}});
                    if (output.look.preset !== preset) throw new Error('Filter not applied: ' + preset);
                    filters++;
                }
                for (const action of [{type:'rotate'}, {type:'horizontal'}, {type:'vertical'},
                    {type:'crop',x:0,y:0,width:4,height:4}, {type:'resize',width:6,height:6}]) {
                    await send('edit', {action}); edits++;
                }
                const exported = await send('export');
                if (exported.blob.type !== 'image/png' || !exported.blob.size) throw new Error('Invalid export.');
                const bitmap = await createImageBitmap(exported.blob);
                if (bitmap.width !== 6 || bitmap.height !== 6) throw new Error('Invalid export dimensions.');
                bitmap.close();
            }
            let rejected = false;
            try { await send('edit', {action:{type:'resize',width:9000,height:1}}); }
            catch { rejected = true; }
            if (!rejected) throw new Error('Unsafe dimensions accepted.');
            const reset = await send('reset');
            if (reset.width !== 8 || reset.height !== 6) throw new Error('Worker did not recover after invalid edit.');
            return {formats, filters, edits, recovered:true};
        } finally { clearTimeout(pending?.timeout); worker.terminate(); }
    })()`);
    assert.deepEqual(result, {formats: 3, filters: 54, edits: 15, recovered: true});
    console.log('Rebuilt image worker: PNG/JPEG/WebP, all 18 looks, crop/resize/rotate/flip, export and error recovery passed.');
}

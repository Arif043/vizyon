import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { z } from 'zod';

test('every locked Zod dependency uses the patched v4 validator, not its legacy v3 entry point', async () => {
    const lock = JSON.parse(await readFile(new URL('../package-lock.json', import.meta.url), 'utf8'));
    const validators = Object.entries(lock.packages).filter(([path]) => /(?:^|\/)node_modules\/zod$/.test(path));
    assert.ok(validators.length > 0);
    for (const [path, metadata] of validators) {
        const [major, minor, patch] = metadata.version.split('.').map(Number);
        assert.ok(major === 4 && (minor > 6 || minor === 6 && patch >= 6), `${path} is not patched: ${metadata.version}`);
    }
    const require = createRequire(import.meta.url);
    assert.ok(!require.resolve('zod').includes('/v3/'));
    assert.equal(z.core?.version?.major, 4);
    const notices = await readFile(new URL('../public/assets/vendor/jimp/THIRD-PARTY-NOTICES.txt', import.meta.url), 'utf8');
    assert.ok(notices.includes(`zod@${validators[0][1].version} (`), 'Rebuild the browser worker after updating Zod.');
    assert.doesNotMatch(notices, /zod@3\./);
});

test('oversized constrained arrays fail before allocating per-element validation issues', () => {
    let visited = 0;
    const schema = z.array(z.unknown().superRefine(() => { visited++; })).max(5);
    const result = schema.safeParse(Array(10000).fill(null));
    assert.equal(result.success, false);
    assert.equal(visited, 0);
    assert.equal(result.error.issues.length, 1);
});

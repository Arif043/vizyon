import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, readFile, writeFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { pathToFileURL } from 'node:url';
import { join } from 'node:path';
import { buildStyles } from '../bin/build-css.mjs';

async function fixture(run) {
    const root = await mkdtemp(join(tmpdir(), 'vizyon-css-'));
    const sourceDirectory = pathToFileURL(join(root, 'sources') + '/');
    const outputDirectory = pathToFileURL(join(root, 'output') + '/');
    await mkdir(sourceDirectory);
    try { await run({ sourceDirectory, outputDirectory }); }
    finally { await rm(root, { recursive: true, force: true }); }
}

test('Lightning CSS minifies, prefixes for Safari and preserves theme variables and relative URLs', () => fixture(async options => {
    await writeFile(new URL('theme.css', options.sourceDirectory), `
        :root { --brand: #b91c1c; }
        .control { color: var(--brand); user-select: none; background-image: url(../images/logo.svg); }
    `);
    const result = await buildStyles(options);
    const css = await readFile(new URL('theme.css', options.outputDirectory), 'utf8');
    assert.equal(result.files, 1);
    assert.match(css, /-webkit-user-select:none/);
    assert.match(css, /var\(--brand\)/);
    assert.match(css, /\.\.\/images\/logo\.svg/);
    assert.doesNotMatch(css, /sourceMappingURL/);
    await buildStyles({ ...options, check: true });
}));

test('check mode detects missing and stale assets without creating or changing them', () => fixture(async options => {
    await writeFile(new URL('theme.css', options.sourceDirectory), '.a { color: red; }');
    await assert.rejects(buildStyles({ ...options, check: true }), /missing or outdated/);
    await assert.rejects(readdir(options.outputDirectory), { code: 'ENOENT' });
    await buildStyles(options);
    const original = await readFile(new URL('theme.css', options.outputDirectory));
    await writeFile(new URL('theme.css', options.sourceDirectory), '.a { color: blue; }');
    await assert.rejects(buildStyles({ ...options, check: true }), /missing or outdated/);
    assert.deepEqual(await readFile(new URL('theme.css', options.outputDirectory)), original);
}));

test('syntax errors do not partially replace existing stylesheets', () => fixture(async options => {
    await writeFile(new URL('a.css', options.sourceDirectory), '.a { color: red; }');
    await writeFile(new URL('z.css', options.sourceDirectory), '.z { color: red; }');
    await buildStyles(options);
    const original = await readFile(new URL('a.css', options.outputDirectory));
    await writeFile(new URL('a.css', options.sourceDirectory), '.a { color: blue; }');
    await writeFile(new URL('z.css', options.sourceDirectory), '.z] { color: red; }');
    await assert.rejects(buildStyles(options), /z\.css/);
    assert.deepEqual(await readFile(new URL('a.css', options.outputDirectory)), original);
}));

test('unexpected output files are reported instead of being deleted', () => fixture(async options => {
    await writeFile(new URL('theme.css', options.sourceDirectory), '.a { color: red; }');
    await mkdir(options.outputDirectory);
    await writeFile(new URL('foreign.css', options.outputDirectory), 'untouched');
    await assert.rejects(buildStyles(options), /Unexpected compiled CSS/);
    assert.equal(await readFile(new URL('foreign.css', options.outputDirectory), 'utf8'), 'untouched');
}));

test('versioned CSS is reproducible and up to date', async () => {
    const result = await buildStyles({ check: true });
    assert.ok(result.files >= 11);
    assert.ok(result.outputBytes < result.sourceBytes);
});

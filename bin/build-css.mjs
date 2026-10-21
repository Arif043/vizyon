import { transform, browserslistToTargets } from 'lightningcss';
import { mkdir, readFile, readdir, rename, writeFile, unlink } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

// Fixed minimum versions keep builds independent of changing browser usage data.
export const targets = browserslistToTargets([
    'chrome 109', 'edge 109', 'firefox 115', 'safari 15.6', 'ios_saf 15.6',
]);

/** Compile all styles before changing any output; check mode never writes files. */
export async function buildStyles({
    sourceDirectory = new URL('../resources/css/', import.meta.url),
    outputDirectory = new URL('../public/assets/css/', import.meta.url),
    check = false,
} = {}) {
    const entries = await readdir(sourceDirectory, { withFileTypes: true });
    const names = entries.filter(entry => entry.name.endsWith('.css')).map(entry => {
        if (!entry.isFile()) throw new Error(`Expected a regular CSS source: ${entry.name}`);
        return entry.name;
    }).sort();
    if (!names.length) throw new Error('No CSS sources found.');
    const compiled = await Promise.all(names.map(async name => {
        const source = await readFile(new URL(name, sourceDirectory));
        let result;
        try { result = transform({ filename: name, code: source, minify: true, targets, errorRecovery: false }); }
        catch (error) { throw new Error(`${name}${error.loc ? `:${error.loc.line}:${error.loc.column}` : ''}: ${error.message}`, { cause: error }); }
        if (result.warnings.length) throw new Error(`${name}: ${result.warnings.map(item => item.message).join('; ')}`);
        const banner = `/*! Generated from resources/css/${name} by npm run build:css. Do not edit. */\n`;
        return { name, sourceBytes: source.length, code: Buffer.concat([Buffer.from(banner), result.code]) };
    }));
    let existing = [];
    try { existing = await readdir(outputDirectory); } catch (error) { if (error.code !== 'ENOENT') throw error; }
    const extra = existing.filter(name => name.endsWith('.css') && !names.includes(name));
    if (extra.length) throw new Error(`Unexpected compiled CSS files (review before removing): ${extra.join(', ')}`);
    if (check) {
        for (const { name, code } of compiled) {
            let actual;
            try { actual = await readFile(new URL(name, outputDirectory)); } catch (error) { if (error.code !== 'ENOENT') throw error; }
            if (!actual?.equals(code)) throw new Error(`CSS missing or outdated: ${name}. Run npm run build:css.`);
        }
    } else {
        await mkdir(outputDirectory, { recursive: true });
        for (const { name, code } of compiled) {
            const output = new URL(name, outputDirectory);
            const temporary = new URL(`.${name}.${process.pid}.tmp`, outputDirectory);
            try { await writeFile(temporary, code); await rename(temporary, output); }
            finally { await unlink(temporary).catch(error => { if (error.code !== 'ENOENT') throw error; }); }
        }
    }
    return { files: names.length, sourceBytes: compiled.reduce((sum, item) => sum + item.sourceBytes, 0),
        outputBytes: compiled.reduce((sum, item) => sum + item.code.length, 0) };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    try {
        if (process.argv.slice(2).some(argument => argument !== '--check')) throw new Error('Usage: node bin/build-css.mjs [--check]');
        const check = process.argv.includes('--check');
        const result = await buildStyles({ check });
        console.log(`${check ? 'Verified' : 'Built'} ${result.files} stylesheets: ${result.sourceBytes} → ${result.outputBytes} bytes.`);
    } catch (error) { console.error(error.message); process.exitCode = 1; }
}

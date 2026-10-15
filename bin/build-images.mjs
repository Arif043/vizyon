import { build } from 'esbuild';
import { mkdir, copyFile, readFile, writeFile, readdir } from 'node:fs/promises';

const destination = new URL('../public/assets/vendor/jimp/', import.meta.url);
await mkdir(destination, { recursive: true });
const result = await build({ entryPoints: [new URL('../resources/images/worker.js', import.meta.url).pathname],
    absWorkingDir: new URL('../', import.meta.url).pathname, metafile: true,
    outfile: new URL('editor-worker.js', destination).pathname, bundle: true, minify: true,
    platform: 'browser', format: 'esm', target: 'es2022', legalComments: 'linked', logLevel: 'info',
    inject: [new URL('../resources/images/buffer.js', import.meta.url).pathname] });
await copyFile(new URL('../node_modules/jimp/LICENSE', import.meta.url), new URL('LICENSE', destination));
const packages = [...new Set(Object.keys(result.metafile.inputs).map(path => path.match(/node_modules\/((?:@[^/]+\/)?[^/]+)/)?.[1]).filter(Boolean))].sort();
const notices = [];
for (const name of packages) {
    const directory = new URL(`../node_modules/${name}/`, import.meta.url);
    const metadata = JSON.parse(await readFile(new URL('package.json', directory), 'utf8'));
    const files = (await readdir(directory)).filter(file => /^(license|copying|notice)(\.|$)/i.test(file)).sort();
    notices.push(`${name}@${metadata.version} (${metadata.license})\n${(await Promise.all(files.map(file => readFile(new URL(file, directory), 'utf8')))).join('\n')}`);
}
await writeFile(new URL('THIRD-PARTY-NOTICES.txt', destination), notices.join('\n\n--------------------\n\n'));

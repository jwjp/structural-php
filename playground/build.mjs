// Builds the static site in dist/: the page, PHP compiled to WebAssembly, and the framework's own files as JSON.
import { build } from 'esbuild';
import { cp, mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { text } from './src/text.js';

const here = dirname(fileURLToPath(import.meta.url));
const root = dirname(here);
const dist = join(here, 'dist');
const modules = join(here, 'node_modules');
const PHP = '8.4';

await rm(dist, { recursive: true, force: true });
await mkdir(join(dist, 'php'), { recursive: true });

// The framework, exactly as it is in the repository.
const files = {};
async function collect(directory) {
  for (const entry of await readdir(join(root, directory), { withFileTypes: true })) {
    const path = `${directory}/${entry.name}`;
    if (entry.isDirectory()) {
      if (path !== 'workshop/my') await collect(path);
    } else if (/\.(php|tpl|css)$/.test(entry.name)) {
      files[path] = (await readFile(join(root, path), 'utf8')).replaceAll('\r\n', '\n');
    }
  }
}
await Promise.all(['system', 'src', 'views', 'database', 'workshop', 'public/assets'].map(collect));
for (const name of ['autoload.php', 'request.php']) {
  files[`playground/${name}`] = await readFile(join(here, 'php', name), 'utf8');
}
const titles = (source) => ({ title: source.match(/'title' => '([^']+)'/)[1], goal: source.match(/'goal' => '([^']+)'/)[1] });
const lessons = Object.keys(files).filter((path) => path.endsWith('/lesson.php')).sort().map((path) => ({
  id: path.split('/')[1],
  en: titles(files[path]),
  ko: titles(files[path.replace('lesson.php', 'ko.php')]),
  steps: files[path].match(/'check' => /g).length,
  // Lessons with an adapter can take the place of a class of the framework.
  part: files[path.replace('lesson.php', 'adapter.php')] !== undefined,
}));
await writeFile(join(dist, 'app.json'), JSON.stringify({ files, lessons }));

// PHP is copied, not bundled: its loader finds the .wasm file next to itself.
const php = join(modules, 'php-wasm');
const copied = new Set();
const binaries = new Set();
async function copyModule(name) {
  if (copied.has(name)) return;
  copied.add(name);
  const source = await readFile(join(php, name), 'utf8');
  await writeFile(join(dist, 'php', name), source);
  await Promise.all([...source.matchAll(/from '\.\/([\w.]+\.mjs)'/g)].map((match) => copyModule(match[1])));
  for (const wasm of new Set(source.match(/[0-9a-f]{40}\.wasm/g))) {
    binaries.add(wasm);
    await cp(join(php, wasm), join(dist, 'php', wasm));
  }
}
await Promise.all(['PhpBase.mjs', `php${PHP}-web.mjs`].map(copyModule));
for (const library of ['libsqlite3.so', `php${PHP}-pdo-sqlite.so`]) {
  await cp(join(modules, 'php-wasm-sqlite', library), join(dist, 'php', library));
}
if (binaries.size !== 1) throw new Error(`Expected one PHP binary, found ${binaries.size}.`);
await cp(join(php, 'LICENSE'), join(dist, 'php', 'LICENSE.txt'));

await build({
  entryPoints: { main: join(here, 'src/main.js'), worker: join(here, 'src/worker.js'), runner: join(here, 'src/runner.js') },
  outdir: dist,
  bundle: true,
  minify: true,
  format: 'esm',
  target: 'es2022',
  external: ['./php/*'],
  define: { PHP_WASM: JSON.stringify([...binaries][0]) },
  legalComments: 'linked',
});
const template = await readFile(join(here, 'src/index.html'), 'utf8');
await mkdir(join(dist, 'ko'));
for (const [name, { html }] of Object.entries({ 'index.html': text.en, 'ko/index.html': text.ko })) {
  await writeFile(join(dist, name), template.replaceAll(/{{(\w+)}}/g, (_, key) => {
    if (html[key] === undefined) throw new Error(`${name}: no text for ${key}`);
    return html[key];
  }));
}
await Promise.all(['runner.html', 'style.css', 'favicon.svg', 'og-image.png'].map((name) => cp(join(here, 'src', name), join(dist, name))));
await writeFile(join(dist, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${Object.values(text).map(({ html }) => `  <url><loc>${html.url}</loc></url>`).join('\n')}
</urlset>
`);
await writeFile(join(dist, '.nojekyll'), '');
console.log(`Built ${relative(root, dist)}: ${Object.keys(files).length} framework files, ${lessons.length} lessons, ${[...copied].length} PHP modules.`);

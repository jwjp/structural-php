// Builds the static site in dist/: the page, PHP compiled to WebAssembly, and the framework's own files as JSON.
import { build } from 'esbuild';
import { cp, mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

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
const lessons = Object.keys(files).filter((path) => path.endsWith('/lesson.php')).sort().map((path) => ({
  id: path.split('/')[1],
  title: files[path].match(/'title' => '([^']+)'/)[1],
  goal: files[path].match(/'goal' => '([^']+)'/)[1],
  steps: files[path].match(/'check' => /g).length,
}));
await writeFile(join(dist, 'app.json'), JSON.stringify({ files, lessons }));

// PHP is copied, not bundled: its loader finds the .wasm file next to itself.
const php = join(modules, 'php-wasm');
const copied = new Set();
async function copyModule(name) {
  if (copied.has(name)) return;
  copied.add(name);
  const source = await readFile(join(php, name), 'utf8');
  await writeFile(join(dist, 'php', name), source);
  await Promise.all([...source.matchAll(/from '\.\/([\w.]+\.mjs)'/g)].map((match) => copyModule(match[1])));
  for (const wasm of new Set(source.match(/[0-9a-f]{40}\.wasm/g))) {
    await cp(join(php, wasm), join(dist, 'php', wasm));
  }
}
await Promise.all(['PhpBase.mjs', `php${PHP}-web.mjs`].map(copyModule));
for (const library of ['libsqlite3.so', `php${PHP}-pdo-sqlite.so`]) {
  await cp(join(modules, 'php-wasm-sqlite', library), join(dist, 'php', library));
}
await cp(join(php, 'LICENSE'), join(dist, 'php', 'LICENSE.txt'));

await build({
  entryPoints: { main: join(here, 'src/main.js'), worker: join(here, 'src/worker.js') },
  outdir: dist,
  bundle: true,
  minify: true,
  format: 'esm',
  target: 'es2022',
  external: ['./php/*'],
  legalComments: 'linked',
});
await Promise.all(['index.html', 'style.css'].map((name) => cp(join(here, 'src', name), join(dist, name))));
await writeFile(join(dist, 'sitemap.xml'), '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n  <url><loc>https://jiwon.io/structural-php/</loc></url>\n</urlset>\n');
await writeFile(join(dist, '.nojekyll'), '');
console.log(`Built ${relative(root, dist)}: ${Object.keys(files).length} framework files, ${lessons.length} lessons, ${[...copied].length} PHP modules.`);

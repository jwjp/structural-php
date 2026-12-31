// Runs PHP away from the page. Every run starts a new interpreter, like a request in PHP-FPM.
import { PhpBase } from './php/PhpBase.mjs';

// The web build only lists these as possible event targets while it starts.
self.document ??= {};
self.window ??= self;

const loaded = fetch(new URL('./app.json', import.meta.url)).then((response) => response.json());
// Compiled once and used by every interpreter. build.mjs fills in the name of the file.
const compiled = WebAssembly.compileStreaming(fetch(new URL(`./php/${PHP_WASM}`, import.meta.url)));
const library = (name) => ({ name, url: new URL(`./php/${name}`, import.meta.url), ini: name.startsWith('php') });

async function run({ code, files = {}, read = [], database = false }, started) {
  let fail;
  const broken = new Promise((_, reject) => { fail = reject; });
  // php-wasm 0.2.0 ships no worker build. The web build works here because nothing below touches the DOM.
  const php = new PhpBase(import('./php/php8.4-web.mjs'), {
    version: '8.4',
    autoTransaction: false,
    instantiateWasm(imports, receive) {
      compiled.then(async (module) => receive(await WebAssembly.instantiate(module, imports), module)).catch(fail);
      return {};
    },
    // About 1 MB that the workshop does not need.
    sharedLibs: database ? [library('libsqlite3.so'), library('php8.4-pdo-sqlite.so')] : [],
  });
  let output = '';
  let errors = '';
  php.addEventListener('output', (event) => { output += event.detail.join(''); });
  php.addEventListener('error', (event) => { errors += event.detail.join(''); });

  const [{ FS }, app] = await Promise.race([Promise.all([php.binary, loaded]), broken]);
  const written = Date.now() - 10_000;
  const directories = new Set();
  const put = (path, content) => {
    const directory = path.slice(0, path.lastIndexOf('/')) || '/';
    if (!directories.has(directory)) {
      FS.mkdirTree(directory);
      directories.add(directory);
    }
    FS.writeFile(path, content);
    // Templates are compiled again while they are as new as their compiled copy, so make the files a little older.
    FS.utime(path, written, written);
  };
  for (const [path, content] of Object.entries(app.files)) put(`/app/${path}`, content);
  for (const [path, content] of Object.entries(files)) put(path, content);

  started();
  try {
    await php.run(code);
  } catch (error) {
    errors += `\n${error?.message ?? 'PHP stopped.'}`;
  }
  const results = {};
  for (const path of read) {
    try {
      results[path] = FS.readFile(path);
    } catch {
      results[path] = null;
    }
  }
  return { output, errors, files: results };
}

self.addEventListener('message', async ({ data: { id, job } }) => {
  try {
    self.postMessage({ id, result: await run(job, () => self.postMessage({ id, started: true })) });
  } catch (error) {
    self.postMessage({ id, failure: String(error?.message ?? error) });
  }
});

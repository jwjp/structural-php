# Playground

The site at <https://jiwon.io/structural-php/>: this framework and its workshop, running in the browser. There is no server. PHP is compiled to WebAssembly by [php-wasm](https://github.com/seanmorris/php-wasm).

```bash
npm ci --ignore-scripts
npm run build     # writes dist/
npm run serve     # http://127.0.0.1:4386/structural-php/
npm test          # Chrome, Firefox and WebKit; install the last two with "npx playwright install firefox webkit"
```

- `build.mjs` puts the framework's own files into `dist/app.json`, so the page always runs the code of this repository.
- `src/worker.js` starts a new PHP interpreter for every run and writes the files into its memory. The page keeps the SQLite file between requests.
- `src/php.js` stops the worker when PHP does not answer, for example in an endless loop.
- `php/request.php` handles one request and returns the response together with its [X-ray](../docs/xray.md).

This PHP is a 32-bit build, so the browser tests also find code that only works with 64-bit integers.

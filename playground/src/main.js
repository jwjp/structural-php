import { php } from '@codemirror/lang-php';
import { indentUnit } from '@codemirror/language';
import { EditorState, Prec } from '@codemirror/state';
import { keymap } from '@codemirror/view';
import { indentWithTab } from '@codemirror/commands';
import { basicSetup, EditorView } from 'codemirror';
import { runPhp } from './php.js';

const $ = (id) => document.getElementById(id);
const DATABASE = '/app/.runtime/database.sqlite';
const EDITABLE = /^(src|views|system)\//;
const EXAMPLES = [['GET', '/'], ['POST', '/foobar', 'fooMessage=hello&barComment=world'], ['GET', '/foo'], ['GET', '/foobar/1'], ['PUT', '/foo/1', 'message=changed'], ['POST', '/foo', 'message='], ['GET', '/missing']];

/** Storage may be blocked; the page works without it, it just forgets. */
const storage = {
  get(key) { try { return localStorage.getItem(`structural-php:${key}`); } catch { return null; } },
  set(key, value) { try { value === null ? localStorage.removeItem(`structural-php:${key}`) : localStorage.setItem(`structural-php:${key}`, value); } catch { /* full or blocked */ } },
};

function status(text, bad = false) {
  $('status').textContent = text;
  $('status').classList.toggle('bad', bad);
}

function element(tag, properties = {}, ...children) {
  const node = Object.assign(document.createElement(tag), properties);
  node.append(...children);
  return node;
}

function createEditor(parent, label, onChange, onRun) {
  const extensions = [
    Prec.highest(keymap.of([{ key: 'Mod-Enter', run: () => { onRun(); return true; } }])),
    basicSetup, keymap.of([indentWithTab]), php(), indentUnit.of('    '),
    EditorView.contentAttributes.of({ 'aria-label': label }),
    EditorView.updateListener.of((update) => { if (update.docChanged) onChange(update.state.doc.toString()); }),
  ];
  const view = new EditorView({ parent });
  // A new state per document also gives every document its own undo history.
  return (text) => view.setState(EditorState.create({ doc: text, extensions }));
}

const { files, lessons } = await fetch('./app.json').then((response) => {
  if (!response.ok) throw new Error(`app.json: ${response.status}`);
  return response.json();
}).catch((error) => {
  status(`The page could not be loaded: ${error.message}`, true);
  throw error;
});

/* X-ray ------------------------------------------------------------------ */

const changed = {};
let database = null;
let last = null;
let view = 'inside';

const showFile = createEditor($('app-editor'), 'Framework code', (text) => {
  const path = $('file').value;
  if (text === files[path]) delete changed[path];
  else changed[path] = text;
  markFiles();
}, () => send());

function markFiles() {
  for (const option of $('file').options) {
    option.textContent = (changed[option.value] === undefined ? '' : '● ') + option.value;
  }
}

function openFile(path) {
  $('file').value = path;
  showFile(changed[path] ?? files[path]);
}

/** The pages link to the server's style sheets; inside a frame they need them inline. */
function frameHtml(html, extra = '') {
  const page = html.replace(/<link rel="stylesheet" href="\/([^"]+)">/g, (_, path) => `<style>${files[`public/${path}`] ?? ''}</style>`);
  return page.replace('</head>', `<base target="_blank"><style>${extra}</style></head>`);
}

function showResult() {
  $('show-inside').setAttribute('aria-selected', view === 'inside');
  $('show-response').setAttribute('aria-selected', view === 'response');
  if (last === null) return;
  const escape = (text) => element('i', { textContent: text }).innerHTML;
  const plain = (text) => `<!doctype html><html><head><link rel="stylesheet" href="/assets/css/app.css"></head><body><main class="page"><pre>${escape(text)}</pre></main></body></html>`;
  const wrap = 'pre { white-space: pre-wrap; overflow-wrap: anywhere; }';
  if (last.error) {
    $('answer').textContent = 'The application did not start';
    $('answer').className = 'bad';
    $('result').srcdoc = frameHtml(plain(last.error), wrap);
    return;
  }
  $('answer').textContent = `HTTP ${last.status}`;
  $('answer').className = last.status < 400 ? 'good' : 'bad';
  if (view === 'inside') {
    $('result').srcdoc = frameHtml(last.trace, 'nav { display: none; } .bar { width: 110px; } .page { padding-top: 16px; }');
  } else if (last.headers['Content-Type']?.startsWith('text/html')) {
    $('result').srcdoc = frameHtml(last.body);
  } else {
    const headers = Object.entries(last.headers).map(([name, value]) => `${name}: ${value}`).join('\n');
    let body = last.body;
    try { body = JSON.stringify(JSON.parse(body), null, 2); } catch { /* not JSON */ }
    $('result').srcdoc = frameHtml(plain(`HTTP ${last.status}\n${headers}\n\n${body}`), wrap);
  }
}

async function send(method = $('method').value, path = $('path').value, body = $('body').value) {
  if (!path.startsWith('/')) path = `/${path}`;
  $('method').value = method;
  $('path').value = path;
  $('body').value = body;
  $('send').disabled = true;
  status('Running…');
  try {
    const input = { method, path, body: ['GET', 'OPTIONS'].includes(method) ? '' : body, accept: 'text/html' };
    // JSON is easier to read for the API; pages and errors look like in a browser.
    if (/^\/(foo|bar)/.test(path)) input.accept = '*/*';
    const jobFiles = { '/input.json': JSON.stringify(input) };
    for (const [name, text] of Object.entries(changed)) jobFiles[`/app/${name}`] = text;
    if (database !== null) jobFiles[DATABASE] = database;
    const result = await runPhp({ code: '<?php require "/app/playground/request.php";', files: jobFiles, read: ['/output.json', DATABASE] });
    const output = result.files['/output.json'];
    last = output === null
      ? { error: `PHP stopped before it could answer.\n${(result.errors + result.output).trim()}` }
      : JSON.parse(new TextDecoder().decode(output));
    if (output !== null) database = result.files[DATABASE] ?? database;
    status('Ready');
  } catch (error) {
    last = { error: error.message };
    status('Ready');
  } finally {
    $('send').disabled = false;
  }
  showResult();
}

/** Links and forms inside a response send the next request, like in a browser. */
$('result').addEventListener('load', () => {
  $('result').contentDocument?.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href^="/"]');
    const button = event.target.closest?.('form button');
    if (link) {
      event.preventDefault();
      send('GET', link.getAttribute('href'), '');
    } else if (button) {
      event.preventDefault();
      const form = button.form;
      const fields = [...form.elements].filter((field) => field.name).map((field) => [field.name, field.value]);
      send(form.method.toUpperCase(), form.getAttribute('action'), new URLSearchParams(fields).toString());
    }
  });
});

for (const [group, pattern] of [['Application', /^src\//], ['Templates', /^views\//], ['Framework', /^system\//]]) {
  const paths = Object.keys(files).filter((path) => EDITABLE.test(path) && pattern.test(path)).sort();
  $('file').append(element('optgroup', { label: group }, ...paths.map((path) => element('option', { value: path, textContent: path }))));
}
for (const [method, path, body = ''] of EXAMPLES) {
  $('examples').append(element('button', { type: 'button', textContent: `${method} ${path}${body && ` ${body}`}`, onclick: () => send(method, path, body) }));
}
$('file').addEventListener('change', () => openFile($('file').value));
$('restore').addEventListener('click', () => { delete changed[$('file').value]; openFile($('file').value); markFiles(); });
$('reset').addEventListener('click', () => {
  for (const path of Object.keys(changed)) delete changed[path];
  database = null;
  openFile($('file').value);
  markFiles();
  send('GET', '/', '');
});
$('request').addEventListener('submit', (event) => { event.preventDefault(); if (!$('send').disabled) send(); });
for (const name of ['inside', 'response']) {
  $(`show-${name}`).addEventListener('click', () => { view = name; showResult(); });
}
openFile('src/routes.php');

/* Workshop --------------------------------------------------------------- */

let lesson = null;
const start = (id) => files[`workshop/${id}/start.php`];
const code = (id) => storage.get(`code:${id}`) ?? drafts[id] ?? start(id);
const drafts = {};

const showLesson = createEditor($('lesson-editor'), 'Your code', (text) => {
  drafts[lesson.id] = text;
  storage.set(`code:${lesson.id}`, text === start(lesson.id) ? null : text);
}, () => check());

function markLessons() {
  for (const option of $('lesson').options) {
    const { id, title, steps } = lessons.find((item) => item.id === option.value);
    option.textContent = `${title} (${storage.get(`passed:${id}`) ?? 0} of ${steps})`;
  }
}

function openLesson(id) {
  lesson = lessons.find((item) => item.id === id) ?? lessons[0];
  $('lesson').value = lesson.id;
  showLesson(code(lesson.id));
  $('feedback').replaceChildren(element('h2', { textContent: lesson.title }), element('p', { textContent: lesson.goal }));
  if (!$('check').disabled) check();
}

function feedback(result) {
  const steps = Array.from({ length: result.total }, (_, index) => element('li', { className: index < result.passed ? 'done' : index === result.passed ? 'now' : '' }));
  const parts = [element('ol', { className: 'steps', ariaLabel: `${result.passed} of ${result.total} steps done` }, ...steps)];
  if (result.step) {
    parts.push(
      element('h2', { textContent: `Step ${result.passed + 1} of ${result.total}: ${result.step.title}` }),
      element('p', { textContent: result.step.task }),
      element('details', {}, element('summary', { textContent: 'Hint' }), element('p', { textContent: result.step.hint })),
      element('p', { className: 'bad', textContent: 'Not yet:' }),
    );
  } else if (result.error === null) {
    const compare = files[`workshop/${lesson.id}/lesson.php`].match(/'compare' => '([^']+)'/)[1];
    parts.push(
      element('h2', { className: 'good', textContent: `All ${result.total} steps pass` }),
      element('p', {}, 'Compare your version with ', element('a', { href: `https://github.com/jwjp/structural-php/blob/main/${compare}`, target: '_blank', rel: 'noopener', textContent: compare }), ', which the framework really uses.'),
    );
  }
  if (result.error !== null) parts.push(element('pre', { textContent: result.error }));
  if (result.output) parts.push(element('p', { textContent: 'Your code printed:' }), element('pre', { textContent: result.output }));
  parts.push(element('details', {}, element('summary', { textContent: 'Show a solution' }), element('pre', { textContent: files[`workshop/${lesson.id}/solution.php`] })));
  $('feedback').replaceChildren(...parts);
}

async function check() {
  if ($('check').disabled) return;
  const { id, steps } = lesson;
  $('check').disabled = true;
  status('Checking…');
  let result;
  try {
    const run = await runPhp({
      code: `<?php $argv = ['', '${id}', '/app/solution.php']; require '/app/workshop/check.php';`,
      files: { '/app/solution.php': code(id) },
    }, 10_000);
    const reason = /out of memory|memory size/i.test(run.errors + run.output)
      ? 'PHP ran out of memory. Does a method call itself without end?'
      : 'PHP stopped before the check was finished. Is there an exit in your code?';
    try { result = JSON.parse(run.output); } catch { result = { passed: 0, total: steps, step: null, error: reason, output: '' }; }
  } catch (error) {
    result = { passed: 0, total: steps, step: null, error: error.message, output: '' };
  }
  $('check').disabled = false;
  status('Ready');
  storage.set(`passed:${id}`, String(result.passed));
  markLessons();
  if (lesson.id === id) feedback(result);
  else check();
}

$('lesson').append(...lessons.map(({ id }) => element('option', { value: id })));
$('lesson').addEventListener('change', () => { location.hash = `workshop/${$('lesson').value}`; });
$('check').addEventListener('click', () => check());
$('restart').addEventListener('click', () => {
  // Undo still brings the old code back.
  storage.set(`code:${lesson.id}`, null);
  delete drafts[lesson.id];
  showLesson(start(lesson.id));
  check();
});
markLessons();

/* Tabs ------------------------------------------------------------------- */

function route() {
  const [tab, id] = location.hash.slice(1).split('/');
  const workshop = tab === 'workshop';
  $('xray').hidden = workshop;
  $('workshop').hidden = !workshop;
  for (const [name, current] of [['xray', !workshop], ['workshop', workshop]]) {
    current ? $(`tab-${name}`).setAttribute('aria-current', 'page') : $(`tab-${name}`).removeAttribute('aria-current');
  }
  if (workshop) openLesson(id ?? lesson?.id ?? lessons[0].id);
  else if (last === null && !$('send').disabled) send();
}

for (const link of document.querySelectorAll('a.outside')) Object.assign(link, { target: '_blank', rel: 'noopener' });
$('check').disabled = $('send').disabled = false;
addEventListener('hashchange', route);
route();

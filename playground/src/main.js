import { php } from '@codemirror/lang-php';
import { indentUnit } from '@codemirror/language';
import { EditorState, Prec } from '@codemirror/state';
import { keymap } from '@codemirror/view';
import { indentWithTab } from '@codemirror/commands';
import { basicSetup, EditorView } from 'codemirror';
import { compareSpans } from './compare.js';
import { runPhp, TooSlow, warmUp } from './php.js';
import { pack, unpack } from './share.js';
import { text as texts } from './text.js';

const language = document.documentElement.lang;
const text = texts[language];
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
  return (content) => view.setState(EditorState.create({ doc: content, extensions }));
}

const { files, lessons } = await fetch(new URL('./app.json', import.meta.url)).then((response) => {
  if (!response.ok) throw new Error(`app.json: ${response.status}`);
  return response.json();
}).catch((error) => {
  status(text.failed(error.message), true);
  throw error;
});

/* X-ray ------------------------------------------------------------------ */

/** Keeps only what the framework really has, because storage and links may contain anything. */
function knownFiles(value) {
  return Object.fromEntries(Object.entries(value ?? {}).filter(([path, content]) => EDITABLE.test(path)
    && Object.hasOwn(files, path) && typeof content === 'string' && content !== files[path]));
}

let changed = {};
try { changed = knownFiles(JSON.parse(storage.get('files') ?? '{}')); } catch { /* damaged */ }
let database = null;
let last = null;
let view = 'inside';

/** Lessons whose class takes the place of the framework's own. */
let parts = [];
try { parts = JSON.parse(storage.get('parts') ?? '[]'); } catch { /* damaged */ }
const isFinished = ({ id, steps, part }) => part && Number(storage.get(`passed:${id}`)) === steps;
const activeParts = () => lessons.filter((item) => isFinished(item) && parts.includes(item.id)).map(({ id }) => id);

function setPart(id, on) {
  parts = parts.filter((other) => other !== id);
  if (on) parts.push(id);
  storage.set('parts', parts.length === 0 ? null : JSON.stringify(parts));
}

function showParts() {
  const finished = lessons.filter(isFinished);
  const active = activeParts();
  $('parts').replaceChildren(...(finished.length === 0
    ? [text.noParts[0], element('a', { href: '#workshop', textContent: text.noParts[1] }), text.noParts[2]]
    : [`${text.parts} `, ...finished.map(({ id }) => element('label', {}, element('input', {
      type: 'checkbox',
      checked: active.includes(id),
      onchange: (event) => { setPart(id, event.target.checked); send(); },
    }), text.partNames[id]))]));
}

/** Request => its latest run, and the latest one before that with different code. */
const runs = new Map();

function remember(request, code) {
  const run = { ...last, code };
  const { latest, before } = runs.get(request) ?? {};
  const sorted = (value) => JSON.stringify(Object.entries(value).sort());
  const isSame = latest && sorted(latest.code) === sorted(code);
  const pair = { latest: run, before: isSame ? before : latest };
  runs.set(request, pair);
  last.before = pair.before;
  last.code = code;
}

function changes() {
  const { before } = last;
  if (!before) return [element('p', { textContent: text.nothingToCompare })];
  if (last.error || before.error) return [element('p', { textContent: text.compareFailed })];
  const steps = compareSpans(before.spans, last.spans);
  const [gone, added] = [steps.filter((step) => step.after === null).length, steps.filter((step) => step.before === null).length];
  const names = [...new Set([...Object.keys(before.code), ...Object.keys(last.code)])].filter((name) => before.code[name] !== last.code[name]);
  const time = (value) => element('td', { textContent: value === null ? '' : value.toFixed(2) });
  return [
    element('p', {}, element('strong', { textContent: gone + added === 0 ? text.sameSteps : text.differentSteps(gone, added) }), ' ',
      last.status === before.status ? '' : `HTTP ${before.status} → ${last.status}. `,
      last.body === before.body ? text.sameAnswer : text.differentAnswer),
    element('p', {}, `${text.changedCode} `, element('code', { textContent: names.map((name) => text.partNames[name] ?? name).join(', ') })),
    element('table', {}, element('thead', {}, element('tr', {}, ...text.compareColumns.map((name) => element('th', { textContent: name })))),
      element('tbody', {}, ...steps.map(({ row, before: old, after }) => {
        const mark = after === null ? 'gone' : old === null ? 'added' : '';
        const label = element('td', {}, ...(mark ? [element('strong', { textContent: text[mark] }), ' '] : []), element('small', { textContent: row.type }), ' ', element('code', { textContent: row.label }));
        label.style.paddingLeft = `${8 + Math.min(row.depth, 8) * 12}px`;
        return element('tr', { className: mark }, label, time(old), time(after));
      }))),
    element('p', { className: 'keys', textContent: text.timesVary }),
  ];
}

const showFile = createEditor($('app-editor'), text.editor, (content) => {
  const path = $('file').value;
  if (content === files[path]) delete changed[path];
  else changed[path] = content;
  markFiles();
}, () => send());

function markFiles() {
  storage.set('files', Object.keys(changed).length === 0 ? null : JSON.stringify(changed));
  for (const option of $('file').options) {
    option.textContent = (changed[option.value] === undefined ? '' : '● ') + option.value;
  }
}

function openFile(path) {
  $('file').value = path;
  showFile(changed[path] ?? files[path]);
}

/** The trace is a page of the framework, which speaks English only. */
function translateTrace(html) {
  if (Object.keys(text.trace).length === 0) return html;
  const page = new DOMParser().parseFromString(html, 'text/html');
  const say = (node) => {
    const content = node.textContent.trim().replaceAll(/\s+/g, ' ');
    // "3 × The container provides an object."
    const [, count = '', sentence] = content.match(/^(\d+ × )?(.*?)\.?$/);
    // "ms. Each row runs ..."
    const [, unit = '', rest] = content.match(/^([\d.,]+ ms\. |in [\d.,]+ ms\. )?(.*)$/);
    if (text.trace[sentence]) node.textContent = ` ${count}${text.trace[sentence]} `;
    else if (text.trace[rest]) node.textContent = ` ${unit.replace(/^in /, `${text.trace.in} `)}${text.trace[rest]}`;
  };
  for (const link of page.querySelectorAll('a[href*="/main/docs/"]')) link.href = link.href.replace('/main/docs/', `/main/docs/${language}/`);
  for (const parent of page.querySelectorAll('.legend li, .legend a, h1 + p')) {
    for (const node of parent.childNodes) if (node.nodeType === Node.TEXT_NODE) say(node);
  }
  return `<!doctype html>${page.documentElement.outerHTML}`;
}

/** The pages link to the server's style sheets; inside a frame they need them inline. */
function frameHtml(html, extra = '') {
  const page = html.replace(/<link rel="stylesheet" href="\/([^"]+)">/g, (_, path) => `<style>${files[`public/${path}`] ?? ''}</style>`);
  return page.replace('</head>', `<base target="_blank"><style>${extra}</style></head>`);
}

function showResult() {
  $('show-inside').setAttribute('aria-selected', view === 'inside');
  $('show-response').setAttribute('aria-selected', view === 'response');
  $('show-changes').setAttribute('aria-selected', view === 'changes');
  $('result').hidden = view === 'changes';
  $('changes').hidden = view !== 'changes';
  if (last === null) return;
  const used = Object.keys(last.code ?? {}).filter((name) => text.partNames[name]).map((name) => text.partNames[name]);
  $('answer').title = used.length ? text.withParts(used) : '';
  $('changes').replaceChildren(...changes());
  const escape = (content) => element('i', { textContent: content }).innerHTML;
  const plain = (content) => `<!doctype html><html><head><link rel="stylesheet" href="/assets/css/app.css"></head><body><main class="page"><pre>${escape(content)}</pre></main></body></html>`;
  const wrap = 'pre { white-space: pre-wrap; overflow-wrap: anywhere; }';
  if (last.error) {
    $('answer').textContent = text.notStarted;
    $('answer').className = 'bad';
    $('result').srcdoc = frameHtml(plain(last.error), wrap);
    return;
  }
  $('answer').textContent = `HTTP ${last.status}${used.length ? ` · ${text.withParts(used)}` : ''}`;
  $('answer').className = last.status < 400 ? 'good' : 'bad';
  if (view === 'inside') {
    $('result').srcdoc = frameHtml(translateTrace(last.trace), 'nav { display: none; } .bar { width: 110px; } .page { padding-top: 16px; }');
  } else if (last.headers['Content-Type']?.startsWith('text/html')) {
    $('result').srcdoc = frameHtml(last.body);
  } else {
    const headers = Object.entries(last.headers).map(([name, value]) => `${name}: ${value}`).join('\n');
    let body = last.body;
    try { body = JSON.stringify(JSON.parse(body), null, 2); } catch { /* not JSON */ }
    $('result').srcdoc = frameHtml(plain(`HTTP ${last.status}\n${headers}\n\n${body}`), wrap);
  }
}

/** Another request was made while one was running. */
let sendAgain = false;
/** Changes when everything is replaced; answers from before no longer count. */
let generation = 0;

async function send(method = $('method').value, path = $('path').value, body = $('body').value) {
  if (!path.startsWith('/')) path = `/${path}`;
  $('method').value = method;
  $('path').value = path;
  $('body').value = body;
  if ($('send').disabled) {
    sendAgain = true;
    return;
  }
  const current = generation;
  $('send').disabled = true;
  status(text.running);
  let ran = {};
  try {
    const input = { method, path, body: ['GET', 'OPTIONS'].includes(method) ? '' : body, accept: 'text/html' };
    // JSON is easier to read for the API; pages and errors look like in a browser.
    if (/^\/(foo|bar)/.test(path)) input.accept = '*/*';
    const jobFiles = {};
    const used = { ...changed };
    for (const [name, content] of Object.entries(changed)) jobFiles[`/app/${name}`] = content;
    input.parts = activeParts();
    for (const id of input.parts) used[id] = jobFiles[`/app/workshop/my/${id}.php`] = code(id);
    jobFiles['/input.json'] = JSON.stringify(input);
    ran = used;
    if (database !== null) jobFiles[DATABASE] = database;
    const result = await runPhp({ code: '<?php require "/app/playground/request.php";', files: jobFiles, read: ['/output.json', DATABASE], database: true });
    if (current !== generation) return;
    const output = result.files['/output.json'];
    last = output === null
      ? { error: `${text.noAnswer}\n${(result.errors + result.output).trim()}` }
      : JSON.parse(new TextDecoder().decode(output));
    if (output !== null) database = result.files[DATABASE] ?? database;
  } catch (error) {
    if (current === generation) last = { error: error instanceof TooSlow ? text.tooSlow : error.message };
  } finally {
    if (current === generation) remember(`${method} ${path} ${body}`, ran);
    status(text.ready);
    $('send').disabled = false;
    if (sendAgain) {
      sendAgain = false;
      send();
    }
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

for (const [group, label] of Object.entries(text.groups)) {
  const paths = Object.keys(files).filter((path) => path.startsWith(`${group}/`)).sort();
  $('file').append(element('optgroup', { label }, ...paths.map((path) => element('option', { value: path, textContent: path }))));
}
for (const [method, path, body = ''] of EXAMPLES) {
  $('examples').append(element('button', { type: 'button', textContent: `${method} ${path}${body && ` ${body}`}`, onclick: () => send(method, path, body) }));
}
$('file').addEventListener('change', () => openFile($('file').value));
$('restore').addEventListener('click', () => { delete changed[$('file').value]; openFile($('file').value); markFiles(); });
$('reset').addEventListener('click', () => {
  changed = {};
  generation++;
  database = null;
  parts = [];
  storage.set('parts', null);
  showParts();
  openFile($('file').value);
  markFiles();
  send('GET', '/', '');
});
$('request').addEventListener('submit', (event) => { event.preventDefault(); send(); });
for (const name of ['inside', 'response', 'changes']) {
  $(`show-${name}`).addEventListener('click', () => { view = name; showResult(); });
}
openFile(Object.keys(changed)[0] ?? 'src/routes.php');
markFiles();

/* Workshop --------------------------------------------------------------- */

let lesson = null;
const start = (id) => files[`workshop/${id}/start.php`];
const code = (id) => storage.get(`code:${id}`) ?? drafts[id] ?? start(id);
const drafts = {};

const showLesson = createEditor($('lesson-editor'), $('lesson-editor').parentElement.ariaLabel, (content) => {
  drafts[lesson.id] = content;
  storage.set(`code:${lesson.id}`, content === start(lesson.id) ? null : content);
}, () => check());

function markLessons() {
  for (const option of $('lesson').options) {
    const { id, [language]: { title }, steps } = lessons.find((item) => item.id === option.value);
    option.textContent = text.progress(title, storage.get(`passed:${id}`) ?? 0, steps);
  }
}

function openLesson(id) {
  lesson = lessons.find((item) => item.id === id) ?? lessons[0];
  $('lesson').value = lesson.id;
  showLesson(code(lesson.id));
  $('feedback').replaceChildren(element('h2', { textContent: lesson[language].title }), element('p', { textContent: lesson[language].goal }));
  check();
}

function feedback(result) {
  const steps = Array.from({ length: result.total }, (_, index) => element('li', { className: index < result.passed ? 'done' : index === result.passed ? 'now' : '' }));
  const parts = [element('ol', { className: 'steps', ariaLabel: text.stepsDone(result.passed, result.total) }, ...steps)];
  if (result.step) {
    parts.push(
      element('h2', { textContent: text.step(result.passed + 1, result.total, result.step.title) }),
      element('p', { textContent: result.step.task }),
      element('details', {}, element('summary', { textContent: text.hint }), element('p', { textContent: result.step.hint })),
      element('p', { className: 'bad', textContent: text.notYet }),
    );
  } else if (result.error === null) {
    const compare = files[`workshop/${lesson.id}/lesson.php`].match(/'compare' => '([^']+)'/)[1];
    const outside = compare.startsWith('https://');
    const [before, after] = outside ? text.compareOutside : text.compare;
    parts.push(
      element('h2', { className: 'good', textContent: text.allPass(result.total) }),
      element('p', {}, before, element('a', { href: outside ? compare : `https://github.com/jwjp/structural-php/blob/main/${compare}`, target: '_blank', rel: 'noopener', textContent: outside ? compare.split('/').pop() : compare }), after),
    );
    const { id, part } = lesson;
    if (part) {
      parts.push(element('p', {}, element('button', { type: 'button', textContent: text.plugIn(text.partNames[id]), onclick: () => {
        setPart(id, true);
        location.hash = 'xray';
        send();
      } })));
    }
  }
  if (result.error !== null) parts.push(element('pre', { textContent: result.error }));
  if (result.output) parts.push(element('p', { textContent: text.printed }), element('pre', { textContent: result.output }));
  parts.push(element('details', {}, element('summary', { textContent: text.solution }), element('pre', { textContent: files[`workshop/${lesson.id}/solution.php`] })));
  $('feedback').replaceChildren(...parts);
}

/** The code changed or another lesson was opened while a check was running. */
let checkAgain = false;

async function check() {
  if ($('check').disabled) {
    checkAgain = true;
    return;
  }
  const { id, steps } = lesson;
  $('check').disabled = true;
  status(text.checking);
  let result;
  try {
    const run = await runPhp({
      code: `<?php $argv = ['', '${id}', '/app/solution.php', '${language}']; require '/app/workshop/check.php';`,
      files: { '/app/solution.php': code(id) },
    }, 10_000);
    const reason = /out of memory|memory size/i.test(run.errors + run.output)
      ? text.noMemory
      : text.stopped;
    try { result = JSON.parse(run.output); } catch { result = { passed: 0, total: steps, step: null, error: reason, output: '' }; }
  } catch (error) {
    result = { passed: 0, total: steps, step: null, error: error instanceof TooSlow ? text.tooSlow : error.message, output: '' };
  }
  $('check').disabled = false;
  status(text.ready);
  storage.set(`passed:${id}`, String(result.passed));
  markLessons();
  if (lesson.id === id) feedback(result);
  if (checkAgain) {
    checkAgain = false;
    check();
  }
}

$('lesson').append(...lessons.map(({ id }) => element('option', { value: id })));
$('lesson').addEventListener('change', () => { location.hash = `workshop/${$('lesson').value}`; });
$('check').addEventListener('click', async () => {
  await check();
  // On a phone, the answer is below the editor.
  $('feedback').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
});
$('restart').addEventListener('click', () => {
  // Undo still brings the old code back.
  storage.set(`code:${lesson.id}`, null);
  delete drafts[lesson.id];
  showLesson(start(lesson.id));
  check();
});
markLessons();

/* Sharing ---------------------------------------------------------------- */

async function share(value) {
  const packed = await pack(value);
  if (packed === null) {
    status(text.tooLong, true);
    return;
  }
  const hash = `#share=${packed}`;
  try {
    await navigator.clipboard.writeText(new URL(hash, location.href).href);
    status(value.files && activeParts().length ? text.copiedWithoutParts : text.copied);
  } catch {
    history.replaceState(null, '', hash);
    status(text.copyFailed);
  }
}

$('share-xray').addEventListener('click', () => share({ files: changed, method: $('method').value, path: $('path').value, body: $('body').value }));
$('share-workshop').addEventListener('click', () => share({ lesson: lesson.id, code: code(lesson.id) }));

/** Reads a link and asks first: it is somebody else's code, and it would replace the reader's own. */
async function offerShared(packed) {
  let value;
  let shared;
  try {
    value = await unpack(packed);
    const item = lessons.find(({ id }) => id === value.lesson);
    if (item && typeof value.code === 'string') {
      shared = {
        tab: `workshop/${item.id}`,
        what: text.sharedWorkshop(item[language].title),
        replaces: code(item.id) !== start(item.id) && code(item.id) !== value.code,
        load() {
          storage.set(`code:${item.id}`, value.code);
          drafts[item.id] = value.code;
        },
      };
    } else if ([...$('method').options].some((option) => option.value === value.method) && [value.path, value.body].every((part) => typeof part === 'string')) {
      const theirs = knownFiles(value.files);
      shared = {
        tab: 'xray',
        what: text.sharedXray(`${value.method} ${value.path}`, Object.keys(theirs)),
        replaces: Object.keys(changed).length > 0 && JSON.stringify(changed) !== JSON.stringify(theirs),
        load() {
          changed = theirs;
          generation++;
          database = null;
          last = null;
          runs.clear();
          [$('method').value, $('path').value, $('body').value] = [value.method, value.path, value.body];
          openFile(Object.keys(theirs)[0] ?? 'src/routes.php');
          markFiles();
        },
      };
    }
  } catch { /* damaged */ }

  // The code does not stay in the address, so reloading does not ask again.
  const close = (tab) => {
    $('shared').hidden = true;
    history.replaceState(null, '', `#${tab}`);
    route();
  };
  if (shared === undefined) {
    close('xray');
    status(text.badLink, true);
    return;
  }
  $('shared').replaceChildren(
    element('h2', { textContent: text.sharedTitle }),
    element('p', { textContent: shared.what }),
    element('p', { textContent: text.sharedSafety }),
    ...(shared.replaces ? [element('p', { className: 'bad', textContent: text.sharedReplaces })] : []),
    element('button', { type: 'button', textContent: text.open, onclick: () => { shared.load(); close(shared.tab); } }),
    ' ',
    element('button', { type: 'button', className: 'quiet', textContent: text.dismiss, onclick: () => close(shared.tab) }),
  );
  $('shared').hidden = false;
  status(text.ready);
  warmUp();
}

/* Tabs ------------------------------------------------------------------- */

function route() {
  if (location.hash.startsWith('#share=')) {
    $('xray').hidden = $('workshop').hidden = true;
    offerShared(location.hash.slice('#share='.length));
    return;
  }
  $('shared').hidden = true;
  const [tab, id] = location.hash.slice(1).split('/');
  const workshop = tab === 'workshop';
  $('xray').hidden = workshop;
  $('workshop').hidden = !workshop;
  for (const [name, current] of [['xray', !workshop], ['workshop', workshop]]) {
    current ? $(`tab-${name}`).setAttribute('aria-current', 'page') : $(`tab-${name}`).removeAttribute('aria-current');
  }
  if (!workshop) showParts();
  if (workshop) openLesson(id ?? lesson?.id ?? lessons[0].id);
  else if (last === null) send();
}

// The other language opens at the same place.
$('language').addEventListener('click', () => { $('language').hash = location.hash; });
for (const link of document.querySelectorAll('a.outside')) Object.assign(link, { target: '_blank', rel: 'noopener' });
$('check').disabled = $('send').disabled = false;
addEventListener('hashchange', route);
route();

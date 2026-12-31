// Sends jobs to PHP one at a time and throws the whole frame away when it does not answer.
const LIMIT = 15_000;

let frame = null;
let nextId = 0;
let queue = Promise.resolve();

function start() {
  const element = document.createElement('iframe');
  element.setAttribute('sandbox', 'allow-scripts');
  element.hidden = true;
  element.title = 'PHP';
  element.src = new URL('./runner.html', import.meta.url).href;
  const ready = new Promise((resolve) => element.addEventListener('load', resolve, { once: true }));
  document.body.append(element);
  return { element, ready };
}

function stop() {
  frame?.element.remove();
  frame = null;
}

export class TooSlow extends Error {}

/** Downloads PHP before the first run needs it. */
export function warmUp() {
  frame ??= start();
}

export function runPhp(job, limit = LIMIT) {
  const result = queue.then(() => new Promise((resolve, reject) => {
    frame ??= start();
    const { element, ready } = frame;
    const id = nextId++;
    const finish = (settle, value) => {
      clearTimeout(timer);
      removeEventListener('message', receive);
      settle(value);
    };
    const receive = ({ data, source }) => {
      if (source !== element.contentWindow) return;
      if (data.broken !== undefined) {
        stop();
        finish(reject, new Error(data.broken));
      } else if (data.id === id && data.started) {
        // The first run also downloads PHP, which may take long on a slow connection. Only PHP's own time is limited.
        timer = setTimeout(() => { stop(); finish(reject, new TooSlow()); }, limit);
      } else if (data.id === id) {
        data.failure === undefined ? finish(resolve, data.result) : finish(reject, new Error(data.failure));
      }
    };
    let timer;
    addEventListener('message', receive);
    ready.then(() => element.contentWindow?.postMessage({ id, job }, '*'));
  }));
  queue = result.catch(() => {});
  return result;
}

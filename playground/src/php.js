// Sends jobs to the worker one at a time and stops PHP when it does not come back.
const LIMIT = 15_000;

let worker = null;
let nextId = 0;
let queue = Promise.resolve();

export function runPhp(job, limit = LIMIT) {
  const result = queue.then(() => new Promise((resolve, reject) => {
    worker ??= new Worker(new URL('./worker.js', document.baseURI), { type: 'module' });
    const id = nextId++;
    const current = worker;
    const finish = (settle, value) => {
      clearTimeout(timer);
      current.removeEventListener('message', receive);
      current.removeEventListener('error', broken);
      settle(value);
    };
    const receive = ({ data }) => {
      if (data.id === id) data.failure === undefined ? finish(resolve, data.result) : finish(reject, new Error(data.failure));
    };
    const broken = (event) => {
      worker = null;
      finish(reject, new Error(event.message || 'PHP could not be loaded.'));
    };
    // An endless loop never answers, so throw the whole worker away.
    const timer = setTimeout(() => {
      current.terminate();
      worker = null;
      finish(reject, new Error(`PHP did not finish within ${limit / 1000} seconds. Is there an endless loop?`));
    }, limit);
    current.addEventListener('message', receive);
    current.addEventListener('error', broken);
    current.postMessage({ id, job });
  }));
  queue = result.catch(() => {});
  return result;
}

/*
 * PHP can call JavaScript, and a shared link may contain somebody else's PHP.
 * So the page loads this file in a sandboxed frame without an origin: code in
 * it cannot reach the storage of this site or of its neighbours on the same
 * domain, and the policy below allows requests to this directory only.
 *
 * Browsers disagree on what 'self' means without an origin, so name the address.
 */
const here = new URL('.', location.href).href;
const policy = document.createElement('meta');
policy.httpEquiv = 'Content-Security-Policy';
policy.content = `default-src 'none'; script-src ${here} 'unsafe-eval' blob:; worker-src ${here} blob:; connect-src ${here} data:`;
document.head.append(policy);

// Such a frame may only start workers from a blob, and in Chrome only classic ones. The worker inherits the policy.
const source = `
  const early = [];
  const keep = (event) => early.push(event.data);
  addEventListener('message', keep);
  import(${JSON.stringify(`${here}worker.js`)}).then(() => {
    removeEventListener('message', keep);
    for (const data of early) dispatchEvent(new MessageEvent('message', { data }));
  }, (error) => postMessage({ broken: error.message }));
`;
const worker = new Worker(URL.createObjectURL(new Blob([source], { type: 'text/javascript' })));

worker.addEventListener('message', ({ data }) => parent.postMessage(data, '*'));
worker.addEventListener('error', (event) => parent.postMessage({ broken: event.message || 'PHP could not be loaded.' }, '*'));
addEventListener('message', ({ data, source: sender }) => { if (sender === parent) worker.postMessage(data); });

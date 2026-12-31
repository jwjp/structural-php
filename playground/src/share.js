// Puts code into the part of the address after #, which browsers do not send to the server.
const LONGEST = 30_000;
const LARGEST = 1_000_000;

async function bytes(stream, limit = Infinity) {
  const chunks = [];
  let size = 0;
  for (const reader = stream.getReader(); ;) {
    const { done, value } = await reader.read();
    if (done) break;
    size += value.length;
    // A few kilobytes can unpack to gigabytes.
    if (size > limit) {
      await reader.cancel();
      throw new Error('Too large');
    }
    chunks.push(value);
  }
  return new Uint8Array(await new Blob(chunks).arrayBuffer());
}

/** Returns null when the link would be too long for chats and browsers. */
export async function pack(value) {
  const packed = await bytes(new Blob([JSON.stringify(value)]).stream().pipeThrough(new CompressionStream('deflate-raw')));
  let binary = '';
  for (const byte of packed) binary += String.fromCharCode(byte);
  const text = btoa(binary).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
  return text.length > LONGEST ? null : text;
}

export async function unpack(text) {
  const packed = Uint8Array.from(atob(text.replaceAll('-', '+').replaceAll('_', '/')), (character) => character.charCodeAt(0));
  const plain = await bytes(new Blob([packed]).stream().pipeThrough(new DecompressionStream('deflate-raw')), LARGEST);
  return JSON.parse(new TextDecoder().decode(plain));
}

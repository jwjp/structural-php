// Finds what changed between two X-rays of the same request.

/** Spans arrive in the order they started, so a parent always comes before its children. */
function rows(spans) {
  const depth = new Map();
  return spans.map((span) => {
    depth.set(span.id, span.parent === null ? 0 : depth.get(span.parent) + 1);
    return { depth: depth.get(span.id), type: span.type, label: span.label.replaceAll(/\s+/g, ' '), failed: span.failed, time: span.time };
  });
}

const key = (row) => `${row.depth} ${row.type} ${row.failed} ${row.label}`;

/**
 * Lines up the steps of both runs, like diff does with lines of text: the longest
 * list of steps that both have in the same order stays, the rest is gone or new.
 *
 * @returns {Array<{ row: object, before: ?number, after: ?number }>} Durations; null where the step did not run.
 */
export function compareSpans(spansBefore, spansAfter) {
  const [before, after] = [rows(spansBefore), rows(spansAfter)];
  const [keysBefore, keysAfter] = [before.map(key), after.map(key)];
  // common[i][j]: how many steps the rest of both lists, from i and j on, have in common.
  const common = Array.from({ length: before.length + 1 }, () => new Uint32Array(after.length + 1));
  for (let i = before.length - 1; i >= 0; i--) {
    for (let j = after.length - 1; j >= 0; j--) {
      common[i][j] = keysBefore[i] === keysAfter[j] ? common[i + 1][j + 1] + 1 : Math.max(common[i + 1][j], common[i][j + 1]);
    }
  }
  const result = [];
  let [i, j] = [0, 0];
  while (i < before.length || j < after.length) {
    if (i < before.length && j < after.length && keysBefore[i] === keysAfter[j]) {
      result.push({ row: after[j], before: before[i++].time, after: after[j++].time });
    } else if (j === after.length || (i < before.length && common[i + 1][j] >= common[i][j + 1])) {
      result.push({ row: before[i], before: before[i++].time, after: null });
    } else {
      result.push({ row: after[j], before: null, after: after[j++].time });
    }
  }
  return result;
}

// Даалгавар 1: closure тоолуур ба immutable Set.

/**
 * Closure ашигласан тоолуур. `count` хувьсагч гаднаас харагдахгүй,
 * зөвхөн буцаасан функцуудаар өөрчлөгдөнө.
 * @param {number} start эхний утга
 * @param {{min?: number}} options доод хязгаар (like 0-ээс доош орохгүй)
 */
export function createCounter(start = 0, { min = 0 } = {}) {
  let count = Math.max(min, start);
  return {
    increment() {
      count += 1;
      return count;
    },
    decrement() {
      count = Math.max(min, count - 1);
      return count;
    },
    value() {
      return count;
    },
    reset() {
      count = Math.max(min, start);
      return count;
    },
  };
}

/**
 * Утга Set-д байвал хасна, байхгүй бол нэмнэ.
 * Анхны Set-ийг өөрчлөхгүй, үргэлж ШИНЭ Set буцаана.
 */
export function toggleInSet(set, value) {
  const next = new Set(set);
  if (next.has(value)) {
    next.delete(value);
  } else {
    next.add(value);
  }
  return next;
}

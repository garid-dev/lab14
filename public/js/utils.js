// Даалгавар 4: escapeHtml ба debounce.

const HTML_ESCAPES = {
  "&": "&amp;",
  "<": "&lt;",
  ">": "&gt;",
  '"': "&quot;",
  "'": "&#39;",
};

/**
 * HTML-д тусгай утгатай 5 тэмдэгтийг entity болгоно.
 * innerHTML-д хэрэглэгчийн текст оруулахаас өмнө заавал дуудна.
 * `&`-ийг эхэлж солих шаардлагагүй: нэг regex нэг удаа гүйдэг тул давхар escape гарахгүй.
 */
export function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>"']/g, (ch) => HTML_ESCAPES[ch]);
}

/**
 * Сүүлийн дуудлагаас хойш `wait` мс өнгөрсний дараа л `fn`-ийг ажиллуулна.
 * Товч бүрт хайлт хийхгүйн тулд input event дээр хэрэглэнэ.
 * `cancel()` хүлээгдэж буй дуудлагыг цуцална, `flush()` шууд ажиллуулна.
 */
export function debounce(fn, wait = 250) {
  let timer = null;
  let lastArgs = null;
  let lastThis = null;

  function run() {
    timer = null;
    const args = lastArgs;
    lastArgs = null;
    fn.apply(lastThis, args);
  }

  function debounced(...args) {
    lastArgs = args;
    lastThis = this;
    clearTimeout(timer);
    timer = setTimeout(run, wait);
  }

  debounced.cancel = () => {
    clearTimeout(timer);
    timer = null;
    lastArgs = null;
  };

  debounced.flush = () => {
    if (timer !== null) {
      clearTimeout(timer);
      run();
    }
  };

  return debounced;
}

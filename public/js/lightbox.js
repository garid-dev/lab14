// Даалгавар 3: lightbox. Цэвэр функцууд + <dialog>-ийн DOM хэсэг.
import { wrapIndex } from "./tabs.js";

/** Одоогийн индексээс delta алхам шилжинэ; төгсгөлөөс эхэнд эргэж ирнэ. */
export function stepIndex(current, delta, length) {
  return wrapIndex(current + delta, length);
}

/** Lightbox-ын доорх тайлбар: "2 / 9 — Алтайн оргилууд (Баян-Өлгий)". */
export function captionText(photo, index, total) {
  if (!photo || total <= 0) return "";
  const place = photo.place ? ` (${photo.place})` : "";
  return `${index + 1} / ${total} — ${photo.title}${place}`;
}

// ---------- DOM хэсэг ----------

/**
 * <dialog>-ийг lightbox болгоно.
 * ← → : өмнөх/дараагийн зураг, Esc : хаах (dialog-ийн native cancel),
 * хаагдахад focus-ийг нээсэн товч руу буцаана.
 * @param {HTMLDialogElement} dialog
 * @param {{getItems: () => Array}} options одоо харагдаж буй (шүүгдсэн) зургууд
 */
export function initLightbox(dialog, { getItems }) {
  const img = dialog.querySelector("[data-lightbox-img]");
  const caption = dialog.querySelector("[data-lightbox-caption]");
  const closeButton = dialog.querySelector("[data-lightbox-close]");
  let items = [];
  let index = 0;
  let opener = null;
  let openerSelector = null;

  function show(nextIndex) {
    index = nextIndex;
    const photo = items[index];
    img.src = photo.src;
    img.alt = photo.alt;
    caption.textContent = captionText(photo, index, items.length);
  }

  function step(delta) {
    show(stepIndex(index, delta, items.length));
  }

  function open(startIndex, trigger = document.activeElement) {
    items = getItems();
    if (items.length === 0) return;
    opener = trigger;
    openerSelector = trigger?.dataset?.open ? `[data-open="${trigger.dataset.open}"]` : null;
    show(wrapIndex(startIndex, items.length));
    dialog.showModal();
    closeButton.focus();
  }

  function restoreFocus() {
    // Нээсэн товч DOM-д байгаа бол түүн рүү, дахин render болсон бол ижил data-open-той товч руу.
    const target = opener?.isConnected
      ? opener
      : openerSelector && document.querySelector(openerSelector);
    target?.focus();
    opener = null;
    openerSelector = null;
  }

  dialog.addEventListener("keydown", (event) => {
    if (event.key === "ArrowRight") {
      event.preventDefault();
      step(1);
    } else if (event.key === "ArrowLeft") {
      event.preventDefault();
      step(-1);
    }
    // Esc-ийг <dialog> өөрөө "cancel" → "close" болгон боловсруулна.
  });

  dialog.querySelector("[data-lightbox-prev]").addEventListener("click", () => step(-1));
  dialog.querySelector("[data-lightbox-next]").addEventListener("click", () => step(1));
  closeButton.addEventListener("click", () => dialog.close());

  // Backdrop дээр дарахад хаах (хулганаар хэрэглэгчдэд нэмэлт).
  dialog.addEventListener("click", (event) => {
    if (event.target === dialog) dialog.close();
  });

  // Esc, хаах товч, backdrop — аль ч замаар хаагдсан focus буцна.
  dialog.addEventListener("close", restoreFocus);

  return {
    open,
    close: () => dialog.close(),
    get index() {
      return index;
    },
  };
}

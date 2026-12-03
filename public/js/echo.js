// Даалгавар 4: аюулгүй хайлт (echo).
//
// ӨМНӨХ ХУВИЛБАРЫН XSS НҮХ (засахаас өмнө):
//
//   const q = new URLSearchParams(location.search).get("q") || "";
//   output.innerHTML = 'Та "' + q + '" гэж хайлаа';                   // (1) URL → innerHTML
//   input.addEventListener("input", () => {
//     output.innerHTML = 'Та "' + input.value + '" гэж хайлаа';       // (2) input → innerHTML
//     title.innerHTML = photo.title.replace(q, "<mark>" + q + "</mark>"); // (3) highlight
//   });
//
// ?q=<img src=x onerror=alert(document.cookie)> гэсэн холбоос нээхэд л
// хөтөч <img> үүсгэж, onerror доторх код ажилладаг байсан (reflected/DOM XSS).
//
// ЗАСВАР: хэрэглэгчийн текстийг innerHTML-д оруулахаас өмнө ХЭСЭГ БҮРИЙГ
// escapeHtml-ээр дамжуулна, урт хязгаарлана, input event-ийг debounce хийнэ.
// Нэмэлт хамгаалалт болгож index.html-д Content-Security-Policy тавьсан.

import { debounce, escapeHtml } from "./utils.js";

export const MAX_QUERY_LENGTH = 100;

/** Хайлтын текстийг цэвэрлэнэ: хоосон зай хасах, уртыг хязгаарлах. */
export function normalizeQuery(query) {
  return String(query ?? "").trim().slice(0, MAX_QUERY_LENGTH);
}

const fold = (text) => String(text ?? "").toLocaleLowerCase("mn");

/** Нэр эсвэл байршлаар хайна (том/жижиг үсэг ялгахгүй). Шинэ массив буцаана. */
export function searchPhotos(items, query) {
  const q = fold(normalizeQuery(query));
  if (!q) return [...items];
  return items.filter((item) => fold(item.title).includes(q) || fold(item.place).includes(q));
}

const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

/**
 * Таарсан хэсгийг <mark>-аар тодруулсан АЮУЛГҮЙ HTML буцаана.
 * Текстийн хэсэг бүр escape хийгдэх тул зөвхөн бидний <mark> л жинхэнэ tag болно.
 */
export function highlight(text, query) {
  const q = normalizeQuery(query);
  if (!q) return escapeHtml(text);
  const pattern = new RegExp(`(${escapeRegExp(q)})`, "giu");
  return String(text)
    .split(pattern)
    .map((part, i) => (i % 2 === 1 ? `<mark>${escapeHtml(part)}</mark>` : escapeHtml(part)))
    .join("");
}

/** Хайлтын үр дүнгийн мессеж (аюулгүй HTML). */
export function echoHtml(query, count) {
  const q = normalizeQuery(query);
  if (!q) return `Нийт <strong>${count}</strong> зураг`;
  return `“<strong>${escapeHtml(q)}</strong>” гэж хайхад <strong>${count}</strong> зураг олдлоо`;
}

// ---------- DOM хэсэг ----------

export function renderEcho(output, query, count) {
  output.innerHTML = echoHtml(query, count);
}

/**
 * Хайлтын формыг холбоно. URL-ын ?q= утгыг уншиж эхлүүлнэ,
 * бичих бүрт debounce хийгээд onSearch(query)-г дуудна, URL-ыг шинэчилнэ.
 */
export function initEcho({ form, input, onSearch, wait = 250 }) {
  const initial = normalizeQuery(new URLSearchParams(location.search).get("q"));
  input.value = initial;

  function update() {
    const query = normalizeQuery(input.value);
    onSearch(query);
    const url = new URL(location.href);
    if (query) url.searchParams.set("q", query);
    else url.searchParams.delete("q");
    history.replaceState(null, "", url);
  }

  const debouncedUpdate = debounce(update, wait);
  input.addEventListener("input", debouncedUpdate);

  // Enter дарвал хүлээлгүйгээр шууд хайна.
  form.addEventListener("submit", (event) => {
    event.preventDefault();
    debouncedUpdate.cancel();
    update();
  });

  return initial;
}

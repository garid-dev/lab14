// Нэг ижил public/ frontend-ийг PHP ба Node сервер дээр хулганагүй (жинхэнэ гарын event) шалгана.
//   node tools/frontend-e2e.mjs php
//   node tools/frontend-e2e.mjs node
import puppeteer from "puppeteer-core";
import { findBrowser, startServer } from "./servers.mjs";

const kind = process.argv[2] ?? "php";
const server = await startServer(kind);
const browser = await puppeteer.launch({ executablePath: findBrowser(), headless: true });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 900 });

const errors = [];
page.on("pageerror", (e) => errors.push(e.message));
page.on("console", (m) => m.type() === "error" && errors.push(m.text()));

const results = [];
async function step(name, fn) {
  try {
    await fn();
    results.push(`✔ ${name}`);
  } catch (e) {
    results.push(`✘ ${name} — ${e.message}`);
  }
}
const assert = (c, m) => { if (!c) throw new Error(m); };
const press = (k) => page.keyboard.press(k);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const text = (s) => page.$eval(s, (el) => el.textContent.trim());
const cards = () => page.$$eval(".card:not(.card--skeleton)", (els) => els.length);
const focused = () => page.evaluate(() => {
  const el = document.activeElement;
  return el?.dataset?.like ? `like:${el.dataset.like}` : el?.dataset?.open ? `open:${el.dataset.open}` : el?.id || el?.tagName;
});
const idle = () => page.waitForFunction(() => !document.getElementById("gallery-panel").hasAttribute("aria-busy"));
const api = (path) => page.evaluate((p) => fetch(p).then((r) => r.json()), path);

await page.goto(server.base, { waitUntil: "networkidle0" });

await step("Эхний ачаалал: 6 карт, Хуудас 1 / 2, нийт 9", async () => {
  await idle();
  assert((await cards()) === 6, `карт ${await cards()}`);
  assert((await text("#page-status")) === "Хуудас 1 / 2", await text("#page-status"));
  assert((await text("#search-echo")).includes("9"), await text("#search-echo"));
});

await step("Хуудаслалт гараар: Дараах → 3 карт, focus Өмнөх рүү шилжинэ", async () => {
  await page.focus("#page-next");
  await press("Enter");
  await idle();
  await sleep(50);
  assert((await cards()) === 3 && (await text("#page-status")) === "Хуудас 2 / 2", "2-р хуудас");
  assert((await focused()) === "page-prev", `focus: ${await focused()}`);
  await press("Enter");
  await idle();
  assert((await cards()) === 6, "1-р хуудас руу буцсан");
});

await step("Tab сумаар: Шөнө → 3 карт", async () => {
  await page.focus("#tab-all");
  await press("End");
  await idle();
  assert((await focused()) === "tab-night" && (await cards()) === 3, `${await focused()} ${await cards()}`);
  await press("Home");
  await idle();
});

await step("Like Space-ээр: сервер дээр хадгалагдаж, focus хэвээр", async () => {
  await page.focus('[data-like="1"]');
  await press("Space");
  await page.waitForFunction(() => document.querySelector('[data-like="1"]')?.getAttribute("aria-pressed") === "true");
  assert((await focused()) === "like:1", `focus: ${await focused()}`);
  assert((await text('[data-like="1"] .like__count')) === "13", "13");
  assert((await api("api/photos/1")).likes === 13, "сервер дээр 13");
  await press("Enter");
  await page.waitForFunction(() => document.querySelector('[data-like="1"]')?.getAttribute("aria-pressed") === "false");
  assert((await api("api/photos/1")).likes === 12, "сервер дээр 12");
});

await step("Lightbox: Enter, →, Esc, focus буцна", async () => {
  await page.focus('[data-open="2"]');
  await press("Enter");
  assert((await text("#lightbox-caption")).startsWith("2 / 6"), await text("#lightbox-caption"));
  await press("ArrowRight");
  assert((await text("#lightbox-caption")).startsWith("3 / 6"), "→");
  await press("Escape");
  await sleep(50);
  assert(!(await page.$eval("#lightbox", (d) => d.open)) && (await focused()) === "open:2", `Esc: ${await focused()}`);
});

await step("Эрэмбэ (монгол цагаан толгой): эхнийх нь Алтайн оргилууд", async () => {
  await page.select("#sort", "title");
  await idle();
  assert((await text(".card__title")) === "Алтайн оргилууд", await text(".card__title"));
  await page.select("#sort", "id");
  await idle();
});

await step("Хайлт debounce + серверийн шүүлт + <mark>", async () => {
  await page.focus("#search-input");
  await page.keyboard.type("нуур");
  await sleep(400);
  await idle();
  assert((await cards()) === 1 && (await text(".card__title mark")) === "нуур", `${await cards()}`);
});

await step("XSS: ?q= payload текст болно, код ажиллахгүй", async () => {
  const payload = '<img src=x onerror="window.__xss=1">';
  await page.goto(`${server.base}?q=${encodeURIComponent(payload)}`, { waitUntil: "networkidle0" });
  await idle();
  assert(!(await page.$("#search-echo img")) && (await text("#search-echo")).includes(payload), "echo");
  assert((await page.evaluate(() => window.__xss)) === undefined, "код ажилласан");
});

await step("Console алдаагүй", async () => assert(errors.length === 0, errors.join(" | ")));

await browser.close();
server.stop();
console.log(`\n[${kind.toUpperCase()} сервер]`);
results.forEach((r) => console.log(r));
const failed = results.filter((r) => r.startsWith("✘")).length;
console.log(`${results.length - failed}/${results.length} амжилттай`);
process.exitCode = failed ? 1 : 0;

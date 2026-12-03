// PHP сервер дээрх галерей ба submit.php-г Lighthouse-ээр шалгаж reports/ руу бичнэ.
import { mkdir, writeFile } from "node:fs/promises";
import lighthouse from "lighthouse";
import desktopConfig from "lighthouse/core/config/desktop-config.js";
import puppeteer from "puppeteer-core";
import { findBrowser, startServer } from "./servers.mjs";

const CATEGORIES = ["performance", "accessibility", "best-practices", "seo"];
const server = await startServer("php");
const browser = await puppeteer.launch({ executablePath: findBrowser(), headless: true });
await mkdir(new URL("../reports/", import.meta.url), { recursive: true });

const summary = {};
for (const [pageName, path] of [["gallery", ""], ["submit", "submit.php"]]) {
  for (const [device, config] of [["mobile", undefined], ["desktop", desktopConfig]]) {
    const tab = await browser.newPage();
    const result = await lighthouse(`${server.base}${path}`, { output: "html", onlyCategories: CATEGORIES, logLevel: "error" }, config, tab);
    await tab.close();
    await writeFile(new URL(`../reports/lighthouse-${pageName}-${device}.html`, import.meta.url), result.report);
    const { categories, audits } = result.lhr;
    summary[`${pageName} ${device}`] = Object.fromEntries(CATEGORIES.map((id) => [categories[id].title, Math.round(categories[id].score * 100)]));
    const failing = Object.values(audits).filter((a) => a.score !== null && a.score < 1 && a.scoreDisplayMode === "binary");
    if (failing.length) console.log(`[${pageName} ${device}] анхаарах:`, failing.map((a) => a.id).join(", "));
    console.log(`[${pageName} ${device}] FCP ${audits["first-contentful-paint"].displayValue}, LCP ${audits["largest-contentful-paint"].displayValue}, CLS ${audits["cumulative-layout-shift"].displayValue}`);
  }
}

await browser.close();
server.stop();
console.table(summary);
await writeFile(new URL("../reports/lighthouse-summary.json", import.meta.url), JSON.stringify(summary, null, 2) + "\n");

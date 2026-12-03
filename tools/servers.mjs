// PHP эсвэл Node серверийг түр өгөгдлийн файлтай асаана (тест ба Lighthouse-д).
import { spawn } from "node:child_process";
import { copyFileSync, existsSync, mkdtempSync, rmSync } from "node:fs";
import { createServer } from "node:net";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = fileURLToPath(new URL("..", import.meta.url));
const PHP = process.env.PHP_BINARY ?? "php";

const BROWSERS = [
  process.env.CHROME_PATH,
  "C:/Program Files/Google/Chrome/Application/chrome.exe",
  "C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe",
  "C:/Program Files/Microsoft/Edge/Application/msedge.exe",
  "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome",
  "/usr/bin/google-chrome",
  "/usr/bin/chromium",
];

export function findBrowser() {
  const found = BROWSERS.find((p) => p && existsSync(p));
  if (!found) throw new Error("Chrome/Edge олдсонгүй. CHROME_PATH-ийг тохируулна уу.");
  return found;
}

function freePort() {
  return new Promise((resolve) => {
    const s = createServer().listen(0, "127.0.0.1", () => {
      const { port } = s.address();
      s.close(() => resolve(port));
    });
  });
}

async function waitFor(url) {
  for (let i = 0; i < 100; i += 1) {
    try {
      await fetch(url);
      return;
    } catch {
      await new Promise((r) => setTimeout(r, 100));
    }
  }
  throw new Error(`Сервер асахгүй байна: ${url}`);
}

/** @param {"php" | "node"} kind */
export async function startServer(kind) {
  const port = await freePort();
  const dir = mkdtempSync(join(tmpdir(), "lab14-"));
  const data = join(dir, "photos.json");
  copyFileSync(join(ROOT, "data/photos.seed.json"), data);

  const child = kind === "php"
    ? spawn(PHP, ["-S", `127.0.0.1:${port}`, "-t", join(ROOT, "public"), join(ROOT, "public/router.php")], {
      env: { ...process.env, LAB14_DATA: data },
      stdio: "ignore",
    })
    : spawn(process.execPath, [join(ROOT, "node-server/server.mjs")], {
      env: { ...process.env, PORT: String(port), LAB13_DATA: data },
      stdio: "ignore",
    });

  const base = `http://127.0.0.1:${port}/`;
  await waitFor(base);
  return {
    base,
    stop() {
      child.kill();
      rmSync(dir, { recursive: true, force: true });
    },
  };
}

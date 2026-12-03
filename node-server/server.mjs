// Өмнөх лабын (Lab 13) Node сервер — харьцуулалт ба "frontend өөрчлөлтгүй" гэдгийг шалгахад.
// Лаб 14-т үүнийг PHP-ээр (public/api.php, src/*.php) сольсон. API-ийн гэрээ яг ижил:
//   GET    /api/photos?q=&category=&sort=&page=&per_page=
//   GET    /api/photos/:id
//   POST   /api/photos                 (JSON)  → 201 | 400 | 422
//   POST   /api/photos/:id/like        → { id, likes }
//   DELETE /api/photos/:id/like
//   GET    /api/meta
//   OPTIONS *  → 204,  буруу метод → 405 + Allow
// Ажиллуулах: node node-server/server.mjs   (PORT=3000)
import { createServer } from "node:http";
import { copyFile, readFile, writeFile } from "node:fs/promises";
import { existsSync } from "node:fs";
import { extname, join, normalize } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = fileURLToPath(new URL("../public/", import.meta.url));
const DATA = process.env.LAB13_DATA ?? fileURLToPath(new URL("./photos.json", import.meta.url));
const SEED = fileURLToPath(new URL("../data/photos.seed.json", import.meta.url));
const PORT = Number(process.env.PORT) || 3000;

const CATEGORIES = { nature: "Байгаль", city: "Хот", night: "Шөнө" };
const IMAGES = {
  khuvsgul: "Нуур ба уулс", altai: "Цастай уулс", gobi: "Элсэн манхан", square: "Талбай",
  zaisan: "Толгой дээрх хөшөө", street: "Шөнийн гудамж", milkyway: "Одтой тэнгэр",
  terelj: "Хад ба нарс", lights: "Хотын гэрэл",
};
const TYPES = { ".html": "text/html; charset=utf-8", ".js": "text/javascript; charset=utf-8", ".css": "text/css; charset=utf-8", ".svg": "image/svg+xml" };

if (!existsSync(DATA)) await copyFile(SEED, DATA);
// Node нэг thread-тэй: доорх read→write хооронд өөр хүсэлт орж ирэхгүй (await-гүй хэсэгт),
// гэхдээ олон процесс (cluster) болбол PHP-тэй адил түгжээ хэрэгтэй.
let photos = JSON.parse(await readFile(DATA, "utf8"));
let saving = Promise.resolve();
const save = () => (saving = saving.then(() => writeFile(DATA, JSON.stringify(photos, null, 4) + "\n")));

const norm = (s) => String(s ?? "").toLocaleLowerCase("mn").replaceAll("ё", "е").replace(/\s+/g, " ").trim();
const str = (v, max, def = "") => (typeof v === "string" || typeof v === "number" ? String(v).replace(/[\x00-\x1f\x7f]+/g, " ").trim().slice(0, max) : def);
const int = (v, def, min, max) => {
  const n = /^\s*-?\d+\s*$/.test(String(v ?? "")) ? Number(v) : def;
  return Math.min(max ?? Infinity, Math.max(min ?? -Infinity, n));
};

function list(query) {
  const q = norm(str(query.get("q"), 100));
  const category = str(query.get("category"), 20, "all") || "all";
  const sort = str(query.get("sort"), 10, "id") || "id";
  const perPage = int(query.get("per_page"), 6, 1, 24);
  let items = photos.filter((p) => (category === "all" || p.category === category)
    && (!q || norm(p.title).includes(q) || norm(p.place).includes(q)));
  const by = {
    title: (a, b) => a.title.localeCompare(b.title, "mn") || a.id - b.id,
    likes: (a, b) => b.likes - a.likes || a.id - b.id,
    new: (a, b) => b.id - a.id,
  }[sort] ?? ((a, b) => a.id - b.id);
  items = items.toSorted(by);
  const pages = Math.max(1, Math.ceil(items.length / perPage));
  const page = Math.min(Math.max(1, int(query.get("page"), 1, 1)), pages);
  return {
    items: items.slice((page - 1) * perPage, page * perPage), page, per_page: perPage, total: items.length, pages,
    has_prev: page > 1, has_next: page < pages, filters: { q: str(query.get("q"), 100), category, sort },
  };
}

function validate(input) {
  const data = {
    title: str(input.title, 61), place: str(input.place, 41), category: str(input.category, 20),
    image: str(input.image, 20), description: str(input.description, 301),
  };
  const errors = {};
  if (!data.title) errors.title = "Гарчиг оруулна уу.";
  else if ([...data.title].length < 2) errors.title = "Гарчиг дор хаяж 2 тэмдэгт байна.";
  else if ([...data.title].length > 60) errors.title = "Гарчиг 60 тэмдэгтээс ихгүй байна.";
  if (!data.place) errors.place = "Байршил оруулна уу.";
  else if ([...data.place].length < 2) errors.place = "Байршил дор хаяж 2 тэмдэгт байна.";
  else if ([...data.place].length > 40) errors.place = "Байршил 40 тэмдэгтээс ихгүй байна.";
  if (!Object.hasOwn(CATEGORIES, data.category)) errors.category = "Ангиллаа сонгоно уу.";
  if (!Object.hasOwn(IMAGES, data.image)) errors.image = "Жагсаалтаас зураг сонгоно уу.";
  if ([...data.description].length > 300) errors.description = "Тайлбар 300 тэмдэгтээс ихгүй байна.";
  return { data, errors };
}

function routes(path, query, body) {
  path = path.replace(/\/+$/, "");
  let m;
  if (path === "/api/photos") {
    return {
      GET: () => [200, list(query)],
      POST: async () => {
        let input;
        try { input = JSON.parse(await body()); } catch { return [400, { error: "JSON буруу байна." }]; }
        if (!input || typeof input !== "object" || Array.isArray(input)) return [400, { error: "JSON объект хүлээж байна." }];
        const { data, errors } = validate(input);
        if (Object.keys(errors).length) return [422, { error: "Шалгалт амжилтгүй.", errors }];
        const photo = {
          id: Math.max(0, ...photos.map((p) => p.id)) + 1, title: data.title, place: data.place,
          category: data.category, likes: 0, src: `images/${data.image}.svg`,
          alt: data.description || IMAGES[data.image], description: data.description, created_at: new Date().toISOString(),
        };
        photos = [...photos, photo];
        await save();
        return [201, photo, { Location: `/api/photos/${photo.id}` }];
      },
    };
  }
  if (path === "/api/meta") return { GET: () => [200, { categories: CATEGORIES, images: IMAGES }] };
  if ((m = path.match(/^\/api\/photos\/([1-9]\d{0,8})$/))) {
    const photo = () => photos.find((p) => p.id === Number(m[1]));
    return { GET: () => (photo() ? [200, photo()] : [404, { error: "Зураг олдсонгүй." }]) };
  }
  if ((m = path.match(/^\/api\/photos\/([1-9]\d{0,8})\/like$/))) {
    const like = async (delta) => {
      const photo = photos.find((p) => p.id === Number(m[1]));
      if (!photo) return [404, { error: "Зураг олдсонгүй." }];
      photo.likes = Math.max(0, photo.likes + delta);
      await save();
      return [200, { id: photo.id, likes: photo.likes }];
    };
    return { POST: () => like(1), DELETE: () => like(-1) };
  }
  return null;
}

createServer(async (req, res) => {
  const url = new URL(req.url, "http://localhost");
  const path = decodeURIComponent(url.pathname);

  if (path.startsWith("/api")) {
    const handlers = routes(path, url.searchParams, async () => {
      let raw = "";
      for await (const chunk of req) raw += chunk;
      return raw;
    });
    const base = { "X-Content-Type-Options": "nosniff", "Cache-Control": "no-store", Vary: "Origin" };
    const send = (status, body, headers = {}) => {
      res.writeHead(status, { ...base, ...(body ? { "Content-Type": "application/json; charset=utf-8" } : {}), ...headers });
      res.end(body ? JSON.stringify(body) : undefined);
    };
    if (!handlers) return send(404, { error: "Ийм зам байхгүй." });
    const allow = [...Object.keys(handlers), "OPTIONS"].join(", ");
    if (req.method === "OPTIONS") return send(204, null, { Allow: allow });
    if (!handlers[req.method]) return send(405, { error: `${req.method} метод энэ замд зөвшөөрөгдөөгүй.` }, { Allow: allow });
    const [status, body, headers] = await handlers[req.method]();
    return send(status, body, headers);
  }

  if (path.endsWith(".php")) {
    res.writeHead(501, { "Content-Type": "text/plain; charset=utf-8" });
    return res.end("submit.php нь Лаб 14-т PHP-ээр нэмэгдсэн. PHP серверээр ажиллуулна уу.");
  }

  const file = normalize(join(ROOT, path === "/" ? "index.html" : path));
  if (!file.startsWith(normalize(ROOT))) return res.writeHead(403).end();
  try {
    const body = await readFile(file);
    res.writeHead(200, { "Content-Type": TYPES[extname(file)] ?? "application/octet-stream" });
    res.end(body);
  } catch {
    res.writeHead(404, { "Content-Type": "text/plain; charset=utf-8" }).end("Олдсонгүй");
  }
}).listen(PORT, "127.0.0.1", () => console.log(`Node (Lab 13) сервер: http://localhost:${PORT}/`));

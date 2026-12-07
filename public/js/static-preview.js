const PHOTOS_URL = new URL("../../data/photos.seed.json", import.meta.url);
const LIKES_KEY = "lab14:github-pages-preview-likes";
let seedPhotos;

async function loadSeedPhotos(signal) {
  if (seedPhotos) return seedPhotos;

  const response = await fetch(PHOTOS_URL, { signal });
  if (!response.ok) throw new Error(`HTTP ${response.status}`);
  const photos = await response.json();
  if (!Array.isArray(photos)) throw new Error("Статик зургийн өгөгдөл буруу байна.");
  seedPhotos = photos;
  return seedPhotos;
}

function readLikes() {
  const raw = localStorage.getItem(LIKES_KEY);
  if (raw === null) return {};

  const likes = JSON.parse(raw);
  if (!likes || typeof likes !== "object" || Array.isArray(likes)) {
    throw new Error("Локал like өгөгдөл буруу байна.");
  }
  if (Object.values(likes).some((count) => !Number.isSafeInteger(count) || count < 0)) {
    throw new Error("Локал like тоо буруу байна.");
  }
  return likes;
}

function normText(value) {
  return String(value ?? "").toLocaleLowerCase("mn").replaceAll("ё", "е").replace(/\s+/g, " ").trim();
}

function integerParam(value, fallback, min, max = Number.MAX_SAFE_INTEGER) {
  const number = Number(value);
  return Number.isInteger(number) ? Math.min(max, Math.max(min, number)) : fallback;
}

export async function fetchPreviewPhotos(params, signal) {
  if (signal?.aborted) throw new DOMException("The operation was aborted.", "AbortError");

  const likes = readLikes();
  const photos = (await loadSeedPhotos(signal)).map((photo) => ({
    ...photo,
    likes: Object.hasOwn(likes, photo.id) ? likes[photo.id] : photo.likes,
  }));
  const q = String(params.q ?? "").trim();
  const normalizedQuery = normText(q);
  const category = String(params.category ?? "all");
  const sort = String(params.sort ?? "id");
  const filtered = photos.filter((photo) => {
    if (category !== "" && category !== "all" && photo.category !== category) return false;
    if (normalizedQuery === "") return true;
    return normText(photo.title).includes(normalizedQuery) || normText(photo.place).includes(normalizedQuery);
  });

  filtered.sort((a, b) => {
    if (sort === "title") return a.title.localeCompare(b.title, "mn") || a.id - b.id;
    if (sort === "likes") return b.likes - a.likes || a.id - b.id;
    if (sort === "new") return b.id - a.id;
    return a.id - b.id;
  });

  const perPage = integerParam(params.per_page, 6, 1, 24);
  const pages = Math.max(1, Math.ceil(filtered.length / perPage));
  const page = Math.min(integerParam(params.page, 1, 1), pages);
  const start = (page - 1) * perPage;

  return {
    items: filtered.slice(start, start + perPage),
    page,
    per_page: perPage,
    total: filtered.length,
    pages,
    has_prev: page > 1,
    has_next: page < pages,
    filters: { q, category, sort },
  };
}

export async function likePreviewPhoto(id, liked) {
  const photos = await loadSeedPhotos();
  const photo = photos.find((item) => item.id === id);
  if (!photo) throw new Error("Зураг олдсонгүй.");

  const likes = readLikes();
  const current = Object.hasOwn(likes, id) ? likes[id] : photo.likes;
  likes[id] = Math.max(0, current + (liked ? 1 : -1));
  localStorage.setItem(LIKES_KEY, JSON.stringify(likes));
  return { id, likes: likes[id] };
}

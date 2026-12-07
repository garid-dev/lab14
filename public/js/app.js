// Галерейн frontend. Өгөгдлийг зөвхөн api.js-ээр авдаг тул сервер нь
// Node эсвэл PHP байх нь энэ файлд огт хамаагүй.
import { toggleInSet } from "./counter.js";
import { initTabs } from "./tabs.js";
import { initLightbox } from "./lightbox.js";
import { highlight, initEcho, renderEcho } from "./echo.js";
import { fetchPhotos, isStaticPreview, likePhoto } from "./api.js";

const PER_PAGE = 6;
const LIKED_KEY = "mongol-ongo:liked";

const grid = document.getElementById("gallery");
const panel = document.getElementById("gallery-panel");
const empty = document.getElementById("empty");
const loadError = document.getElementById("load-error");
const echoOutput = document.getElementById("search-echo");
const likeTotal = document.getElementById("like-total");
const sortSelect = document.getElementById("sort");
const prevButton = document.getElementById("page-prev");
const nextButton = document.getElementById("page-next");
const pageStatus = document.getElementById("page-status");

if (isStaticPreview) {
  document.querySelector(".eyebrow").textContent = "Галерей · статик preview";
  document.querySelector('.site-header__actions a[href="submit.php"]')?.remove();
  document.querySelector(".site-footer p").textContent =
    "GitHub Pages · статик preview · like энэ хөтөчид хадгалагдана; зураг нэмэхэд PHP сервер шаардлагатай.";
}

function readLiked() {
  try {
    const ids = JSON.parse(localStorage.getItem(LIKED_KEY) ?? "[]");
    return new Set(Array.isArray(ids) ? ids.filter(Number.isInteger) : []);
  } catch {
    return new Set();
  }
}

const state = {
  tab: "all",
  query: "",
  sort: "id",
  page: 1,
  data: null, // сүүлийн GET /api/photos хариу
  liked: readLiked(), // зөвхөн toggleInSet-ээр солигдоно
  pending: new Set(), // хүсэлт явж буй like товчнууд (давхар дарахаас сэргийлнэ)
};

const currentItems = () => state.data?.items ?? [];

// ---------- Render ----------
function createCard(photo, index) {
  const liked = state.liked.has(photo.id);
  const item = document.createElement("li");
  item.className = "card";

  const open = document.createElement("button");
  open.type = "button";
  open.className = "card__open";
  open.dataset.open = String(photo.id);
  open.dataset.index = String(index);

  const img = document.createElement("img");
  img.src = photo.src;
  img.alt = photo.alt;
  img.width = 1200;
  img.height = 800;
  img.decoding = "async";
  if (index > 2) img.loading = "lazy";

  const openLabel = document.createElement("span");
  openLabel.className = "visually-hidden";
  openLabel.textContent = `${photo.title} — томруулж харах`;
  open.append(img, openLabel);

  const body = document.createElement("div");
  body.className = "card__body";

  const title = document.createElement("h3");
  title.className = "card__title";
  title.innerHTML = highlight(photo.title, state.query); // highlight дотор escapeHtml

  const place = document.createElement("p");
  place.className = "card__place";
  place.innerHTML = highlight(photo.place, state.query);

  const like = document.createElement("button");
  like.type = "button";
  like.className = "like";
  like.dataset.like = String(photo.id);
  like.setAttribute("aria-pressed", String(liked));
  const heart = document.createElement("span");
  heart.className = "like__icon";
  heart.setAttribute("aria-hidden", "true");
  heart.textContent = liked ? "♥" : "♡";
  const likeLabel = document.createElement("span");
  likeLabel.className = "visually-hidden";
  likeLabel.textContent = `Таалагдсан: ${photo.title}, нийт`;
  const likeCount = document.createElement("span");
  likeCount.className = "like__count";
  likeCount.textContent = String(photo.likes);
  like.append(heart, " ", likeLabel, " ", likeCount);

  body.append(title, place, like);
  item.append(open, body);
  return item;
}

function render({ focusSelector } = {}) {
  const data = state.data;
  const items = currentItems();
  grid.replaceChildren(...items.map(createCard));
  empty.hidden = items.length > 0;
  renderEcho(echoOutput, state.query, data?.total ?? 0);
  likeTotal.textContent = String(state.liked.size);

  prevButton.disabled = !data?.has_prev;
  nextButton.disabled = !data?.has_next;
  pageStatus.textContent = data ? `Хуудас ${data.page} / ${data.pages}` : "";

  if (focusSelector) document.querySelector(focusSelector)?.focus();
}

// ---------- Ачаалах ----------
let controller = null;

async function load({ focusSelector } = {}) {
  controller?.abort(); // хуучин хүсэлт сүүлд ирж шинийг дарахаас сэргийлнэ
  const current = new AbortController();
  controller = current;
  panel.setAttribute("aria-busy", "true");
  try {
    state.data = await fetchPhotos(
      { q: state.query, category: state.tab, sort: state.sort, page: state.page, per_page: PER_PAGE },
      current.signal,
    );
    state.page = state.data.page; // сервер хязгаараас гарсан хуудсыг засна
    loadError.hidden = true;
    render({ focusSelector });
  } catch (error) {
    if (error.name === "AbortError") return;
    loadError.textContent = `Зургуудыг ачаалж чадсангүй (${error.message}). Сервер ажиллаж байгаа эсэхийг шалгана уу.`;
    loadError.hidden = false;
  } finally {
    if (controller === current) panel.removeAttribute("aria-busy");
  }
}

// ---------- Like ----------
async function toggleLike(id) {
  if (state.pending.has(id)) return;
  state.pending.add(id);
  const willLike = !state.liked.has(id);
  try {
    const result = await likePhoto(id, willLike);
    state.liked = toggleInSet(state.liked, id);
    localStorage.setItem(LIKED_KEY, JSON.stringify([...state.liked]));
    const photo = currentItems().find((p) => p.id === id);
    if (photo) photo.likes = result.likes;
    render({ focusSelector: `[data-like="${id}"]` });
  } catch (error) {
    loadError.textContent = `Like хадгалагдсангүй (${error.message}).`;
    loadError.hidden = false;
  } finally {
    state.pending.delete(id);
  }
}

// ---------- Lightbox ----------
const lightbox = initLightbox(document.getElementById("lightbox"), { getItems: currentItems });

grid.addEventListener("click", (event) => {
  const likeButton = event.target.closest("[data-like]");
  if (likeButton) {
    toggleLike(Number(likeButton.dataset.like));
    return;
  }
  const openButton = event.target.closest("[data-open]");
  if (openButton) lightbox.open(Number(openButton.dataset.index), openButton);
});

// ---------- Хуудаслалт ----------
function goToPage(delta, button) {
  state.page += delta;
  // Сүүлийн/эхний хуудсанд хүрвэл товч идэвхгүй болно — focus-ийг нөгөө товч руу шилжүүлнэ.
  const other = button === nextButton ? prevButton : nextButton;
  load().then(() => {
    if (document.activeElement === document.body || button.disabled) {
      (button.disabled ? other : button).focus();
    }
  });
}
prevButton.addEventListener("click", () => goToPage(-1, prevButton));
nextButton.addEventListener("click", () => goToPage(1, nextButton));

// ---------- Хайлт, эрэмбэ ----------
state.query = initEcho({
  form: document.getElementById("search-form"),
  input: document.getElementById("search-input"),
  onSearch(query) {
    state.query = query;
    state.page = 1;
    load();
  },
});

sortSelect.addEventListener("change", () => {
  state.sort = sortSelect.value;
  state.page = 1;
  load();
});

// ---------- Tabs ---------- (initTabs эхний ачааллыг хийнэ)
initTabs(document.querySelector('[role="tablist"]'), {
  onChange(tab) {
    state.tab = tab;
    state.page = 1;
    load();
  },
});

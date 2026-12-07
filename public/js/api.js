// Node/PHP REST API болон GitHub Pages-ийн статик preview-г сонгох цорын ганц газар.
// Серверийн API зам харьцангуй тул Apache-ийн дэд хавтаст ч ажиллана.
import { fetchPreviewPhotos, likePreviewPhoto } from "./static-preview.js";

const BASE = "api";
export const isStaticPreview = globalThis.location?.hostname.endsWith(".github.io") ?? false;

export class ApiError extends Error {
  constructor(status, body) {
    super(body?.error ?? `HTTP ${status}`);
    this.name = "ApiError";
    this.status = status;
    this.body = body;
  }
}

async function request(path, options = {}) {
  const response = await fetch(`${BASE}${path}`, {
    ...options,
    headers: { Accept: "application/json", ...options.headers },
  });
  const body = response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) throw new ApiError(response.status, body);
  return body;
}

/** GET /api/photos?q=&category=&sort=&page=&per_page= → { items, page, pages, total, ... } */
export function fetchPhotos(params, signal) {
  if (isStaticPreview) return fetchPreviewPhotos(params, signal);

  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== "" && value !== null && value !== undefined) query.set(key, String(value));
  }
  return request(`/photos?${query}`, { signal });
}

/** POST (like) эсвэл DELETE (like буцаах) /api/photos/:id/like → { id, likes } */
export function likePhoto(id, liked) {
  if (isStaticPreview) return likePreviewPhoto(id, liked);

  return request(`/photos/${encodeURIComponent(id)}/like`, { method: liked ? "POST" : "DELETE" });
}

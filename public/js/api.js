// Серверийн REST API-тай харьцах цорын ганц газар.
// Харьцангуй зам ("api/...") тул Node, PHP built-in сервер, Apache дэд хавтас — аль дээр ч ажиллана.
const BASE = "api";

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
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== "" && value !== null && value !== undefined) query.set(key, String(value));
  }
  return request(`/photos?${query}`, { signal });
}

/** POST (like) эсвэл DELETE (like буцаах) /api/photos/:id/like → { id, likes } */
export function likePhoto(id, liked) {
  return request(`/photos/${encodeURIComponent(id)}/like`, { method: liked ? "POST" : "DELETE" });
}

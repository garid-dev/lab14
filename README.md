# Лаб 14 — Node серверийг PHP-ээр сольж, frontend-ийг өөрчлөлтгүй ажиллуулах

"Монголын өнгө" галерейн backend-ийг Node.js-ээс PHP рүү шилжүүлсэн. Local Node/PHP серверүүд ижил REST API өгдөг тул галерейн үндсэн ажиллагаа сервер аль нь болохыг мэдэхгүй. GitHub Pages-д PHP ажиллахгүй учраас тусгай статик preview seed өгөгдөл ашиглаж, like-уудыг тухайн хөтөчид хадгална.

> **Тэмдэглэл:** Lab 13-ын эх Node сервер олдоогүй тул `node-server/server.mjs`-д түүнийг сэргээж бичсэн. Энэ нь Lab 11-ийн галерейд зориулсан ижил API-тай. `npm run test:e2e` нэг frontend-ийг хоёр сервер дээр ажиллуулж, 9/9 шалгалтыг хоёуланд нь давдгийг харуулна.

## Ажиллуулах

PHP 8.1+ ба `mbstring` өргөтгөл хэрэгтэй (XAMPP-д анхнаасаа идэвхтэй байдаг).

### Windows (PowerShell)

Workspace-ийн үндсэн хавтаснаас Лаб 14 серверийг зөв хавтаснаас асаана:

```powershell
.\webzohiomj\lab14\run-lab14.ps1
```

Дараа нь **http://127.0.0.1:8000/** хаягийг нээнэ. Галерейн `index.html` нь `webzohiomj\lab14\public` дотор бий. Workspace-ийн үндсэн `webzohiomj\index.html` нь өөр хуудас тул түүнийг нээж болохгүй; мөн `public\index.html`-ийг `file://`-ээр нээвэл API хүсэлт ажиллахгүй.

Launcher ашиглахгүй бол:

```powershell
Set-Location .\webzohiomj\lab14
php -S 127.0.0.1:8000 -t public public/router.php
```

Хэрэв PHP PATH-д байхгүй (жишээ нь XAMPP-д) бол launcher-ийн өмнө `PHP_BINARY`-г зааж өгнө:

```powershell
$env:PHP_BINARY = 'C:\xampp\php\php.exe'
.\webzohiomj\lab14\run-lab14.ps1
```

### Linux / macOS

```bash
# PHP built-in сервер (router.php нь /api/*-ийг api.php руу дамжуулна)
cd webzohiomj/lab14
php -S localhost:8000 -t public public/router.php
# → http://localhost:8000/            галерей
# → http://localhost:8000/submit.php  зураг нэмэх маягт (JavaScript-гүй ажиллана)

# Харьцуулах: Lab 13-ын Node сервер, frontend нь ижил
node node-server/server.mjs          # → http://localhost:3000/
```

**XAMPP / Apache:** `lab14` хавтсыг `htdocs`-д хуулаад `http://localhost/lab14/public/` хаягаар нээнэ. `public/.htaccess` нь `/api/*`-ийг `api.php` руу дамжуулна (`AllowOverride All` хэрэгтэй). Энэ тохиргоог зөвхөн PHP built-in сервер дээр шалгасан, Apache дээр туршаагүй.

Өгөгдөл нь `data/photos.json` файлд хадгалагдана. Файл байхгүй бол `data/photos.seed.json`-оос автоматаар үүснэ. Анхны байдалд нь оруулах бол `data/photos.json`-г устгана.

## GitHub Pages

`main` руу push хийхэд `.github/workflows/pages.yml` нь `public/` frontend болон seed зургийн өгөгдлийг GitHub Pages-д байршуулна. Pages дээр PHP ажиллахгүй тул зураг нэмэх боломжгүй; хайлт, ангилал, эрэмбэ, хуудаслалт нь статик өгөгдөл дээр ажиллаж, like зөвхөн тухайн хөтөчид хадгалагдана. Бүрэн PHP ажиллагааг дээрх локал ажиллуулах заавраар шалгана.

## Бүтэц

```
public/                 веб root
  index.html, css/, js/, images/   frontend (Node ба PHP-д ижил)
  api.php               /api/* орох цэг → route_api()
  submit.php            маягт → submit_handle()
  router.php            php -S-д зориулсан router
  .htaccess             Apache-д зориулсан rewrite
src/
  helpers.php           e, input_string, input_int, norm_text, mn_compare, filter_photos, paginate
  validate.php          validate_submission, CATEGORIES, IMAGES
  store.php             list_photos, like_photo, create_photo, flock-той store_update
  api.php               cors_headers, route_api
  submit_page.php       submit_handle, render_submit_page (sticky, PRG)
data/photos.seed.json   анхны 9 зураг
tests/                  run.php + 5 тестийн файл (PHPUnit-гүй)
experiments/            зэрэг like-ийн туршилт, RESULTS.md
node-server/server.mjs  Lab 13-ын Node сервер (харьцуулалтад)
tools/                  e2e (puppeteer) ба Lighthouse скрипт
reports/                Lighthouse тайлан
```

Логикийг `src/`-д цэвэр функц болгон салгасан: `route_api` ба `submit_handle` нь `header()`/`echo` дууддаггүй, `[status, headers, body]` буцаадаг. `public/*.php` нь тэдгээрийг дуудаад хариуг илгээдэг 10 орчим мөр код. Тиймээс бүх логикийг сервер асаалгүйгээр тестлэх боломжтой.

## REST API (Node ба PHP-д ижил)

| Метод | Зам | Хариу |
|---|---|---|
| GET | `/api/photos?q=&category=&sort=&page=&per_page=` | 200 `{items, page, per_page, total, pages, has_prev, has_next, filters}` |
| GET | `/api/photos/{id}` | 200 зураг · 404 |
| POST | `/api/photos` (JSON) | 201 + `Location` · 400 буруу JSON · 422 `{errors}` |
| POST / DELETE | `/api/photos/{id}/like` | 200 `{id, likes}` · 404 |
| GET | `/api/meta` | 200 `{categories, images}` |
| OPTIONS | дээрх бүгд | 204 + `Allow` + CORS (preflight) |
| бусад метод | дээрх бүгд | **405 + `Allow`** |

## Даалгавар 1 — цэвэр функцууд (57 тест)

| Функц | Хийдэг зүйл |
|---|---|
| `e($v)` | `htmlspecialchars(ENT_QUOTES \| ENT_SUBSTITUTE \| ENT_HTML5, 'UTF-8')`. `& < > " '` бүгд entity болно, буруу UTF-8 нь U+FFFD болно, массив эсвэл null бол `''`. |
| `input_string($src, $key, $max, $default, $multiline)` | Массив оролтыг (`title[]=x`) default гэж үзнэ, буруу UTF-8 бол `''`. Control тэмдэгтийг хасаад trim хийнэ, `$max`-аар **тэмдэгт** (байт биш) тоолж таслана. |
| `input_int($src, $key, $default, $min, $max)` | `"abc"`, `"3.5"` эсвэл массив бол default. Хязгаараас гарвал min/max руу шахна. |
| `norm_text($s)` | Жижиг үсэг (Ө, Ү орно) болгож, `ё → е` сольж, олон зайг нэг болгоно. |
| `mn_compare($a, $b)` | Монгол цагаан толгойгоор эрэмбэлнэ (`о < ө < п`, `у < ү < ф`). `strcmp` нь UTF-8 байтаар харьцуулдаг тул "Үнэг"-ийг "Ямаа"-гийн **ард** тавьдаг, энэ функц үүнийг засна. |
| `filter_photos($photos, $opts)` | `q` (нэр/байршил), `category`, `sort` (`id`, `title`, `likes`, `new`) тохиргоогоор шүүнэ. Анхны массивыг өөрчлөхгүй. |
| `paginate($items, $page, $perPage)` | Хуудас хязгаараас гарвал `[1, pages]` руу шахна. Хоосон жагсаалт ч 1 хуудастай. |

## Даалгавар 2 — validate_submission ба submit.php (33 тест)

- **Шалгалт:** гарчиг 2–60 тэмдэгт, байршил 2–40 тэмдэгт, тайлбар ≤ 300 тэмдэгт. Ангилал ба зураг нь зөвхөн **whitelist**-ээс сонгогдоно, тиймээс `../config` гэх мэт зам дамжуулалт ажиллахгүй. Илүү талбар (`is_admin`) хаягдана. Бүх алдааг маягтын дарааллаар нэг дор буцаана.
- **Sticky form:** алдаа гарвал 422 статус буцаана, хэрэглэгчийн бичсэн утга `value=""`, `<textarea>`, `selected` дотор хадгалагдана. Алдааны мессеж `aria-invalid` ба `aria-describedby`-тай. Хураангуй нь `role="alert"`, талбар руу холбоостой бөгөөд хуудас ачаалагдахад түүн рүү focus очно.
- **PRG:** зөв POST-ийн дараа `303 See Other → submit.php?created=ID` хийнэ. Refresh дарахад маягт дахин илгээгдэхгүй (тестээр баталгаажсан).
- **XSS:** өгөгдлийг байгаагаар нь хадгалж, **гаргах бүрт** `e()` дууддаг. `"><img onerror>` болон `</textarea><script>` payload текст хэвээр үлддэг. Нэмэлт хамгаалалт болгож CSP (`script-src 'self'`) тавьсан.

## Даалгавар 3 — list_photos, like_photo, create_photo (31 + 14 HTTP тест)

- `store_update()` нь унших-өөрчлөх-бичих гурвыг **нэг `flock(LOCK_EX)` дотор** хийнэ. `store_read()` нь `LOCK_SH` ашиглана.
- `like_photo($file, $id, ±1)` нь 0-ээс доош орохгүй. Зураг олдохгүй бол `null` буцааж, файлд хүрэхгүй.
- `create_photo` нь `validate_submission`-ийг дахин ашиглана. Алдаатай бол файлд хүрэхгүй, `id = max + 1`.
- **HTTP тест (14):** `php -S` серверийг түр өгөгдлийн файлтай (`LAB14_DATA`) асааж, жинхэнэ сокетоор хүсэлт илгээнэ. Static файл, JSON, кирилл query, 404, like, 400, 422, 201 + `Location`, 405 + `Allow`, preflight болон submit.php-ийн PRG + XSS-ийг шалгадаг.

## Даалгавар 4 — cors_headers ба route_api (21 тест)

- `cors_headers` нь зөвхөн whitelist дээрх origin-д (`http://localhost:5173`) **тэр origin-ийг** буцаана, `*` биш. `Vary: Origin` header үргэлж байна. Ижил origin-оос ирсэн хүсэлтэд CORS header хэрэггүй.
- **Preflight:** `OPTIONS` хүсэлтэд body-гүй `204` буцаана. `Allow` болон `Access-Control-Allow-Methods` нь **тухайн замын** методууд, файлд хүрэхгүй.
- **405 + Allow:** `PUT /api/photos` → `Allow: GET, POST, OPTIONS`, `GET /api/photos/1/like` → `Allow: POST, DELETE, OPTIONS`. Байхгүй зам бол 404.

## Даалгавар 5 — зэрэг like ба flock-ийн нөлөө

`php experiments/concurrent_likes.php 8 200 3`: 8 PHP процесс нэг агшинд, тус бүр 200 like дарна (хүлээгдэх утга 1612):

| Горим | Бодит (3 давталт) | Алдагдсан like | Хугацаа |
|---|---|---|---|
| `flock(LOCK_EX)` | 1612, 1612, 1612 | **0%** | 13.05–17.83 с |
| flock-гүй | 254, 298, 307 | **81.6–84.9%** | 3.01–5.32 с |

Түгжээгүй үед олон процесс нэг утгыг зэрэг уншиж, бүгд ижил "+1"-ийг бичдэг тул like алдагддаг (lost update). Мөн хагас бичигдсэн (хоосон) файлыг уншиж like-ийг алгасдаг. Түгжээ нь бүх like-ийг хадгалдаг ч хүсэлтүүдийг дараалалд оруулдаг тул 3–4 дахин удаан. Node-д энэ асуудал гардаггүй, учир нь нэг процесс, нэг thread дээр ажилладаг. PHP-д хүсэлт бүр тусдаа процесс тул түгжээ заавал хэрэгтэй. Дэлгэрэнгүйг [experiments/RESULTS.md](experiments/RESULTS.md)-с үзнэ үү.

## Тест

```bash
php tests/run.php        # 156 тест (-v: тест бүрийг харуулна, "php tests/run.php api": нэг хэсгийг)
npm install              # доорх хоёрт л хэрэгтэй (Chrome эсвэл Edge суусан байх)
npm run test:e2e         # нэг frontend: PHP 9/9, Node 9/9 (жинхэнэ гарын event)
npm run race             # зэрэг like-ийн туршилт
npm run lighthouse       # reports/ руу
```

| Хэсэг | Даалгаварт | Үр дүн |
|---|---|---|
| 1. Цэвэр функцууд | 57 | **57/57** |
| 2. validate_submission ба submit.php | 33 | **33/33** |
| 3. list_photos, like_photo, create_photo | 31 | **31/31** |
| 3. Жинхэнэ HTTP | 14 | **14/14** |
| 4. cors_headers ба route_api | 21 | **21/21** |
| Frontend e2e (PHP / Node) | — | **9/9 / 9/9** |

E2e тест нь хулгана огт ашигладаггүй. Хуудаслалт (focus идэвхгүй товчноос нөгөө рүү шилжинэ), tab, Space/Enter-ээр like хийх (сервер дээр хадгалагдаж, focus хэвээр үлдэнэ), lightbox (→, Esc, focus буцаалт), монгол эрэмбэ, debounce хайлт, `?q=` XSS болон console алдааг шалгадаг.

## Lighthouse (PHP сервер, Lighthouse 12.8)

| Хуудас | Performance | Accessibility | Best Practices | SEO |
|---|---|---|---|---|
| Галерей, mobile | 94 | 100 | 100 | 100 |
| Галерей, desktop | 99 | 100 | 100 | 100 |
| submit.php, mobile | 99 | 100 | 100 | 100 |
| submit.php, desktop | 100 | 100 | 100 | 100 |

Бүх хуудсанд CLS 0. Өгөгдөл ирэхээс өмнө skeleton карт байр эзэлдэг. Галерейн mobile Performance 94 байгаа нь зургууд API-ийн хариу ирсний **дараа** л ачаалагддагтай холбоотой (LCP 1.7 с, `php -S` нэг thread-тэй). Тайлан: `reports/`.

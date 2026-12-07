<?php
// Даалгавар 4: cors_headers ба route_api (preflight, 405 + Allow) — 21 тест.
declare(strict_types=1);

require_once __DIR__ . '/../src/api.php';

const DEV_ORIGIN = 'http://localhost:5173';
const EVIL_ORIGIN = 'https://evil.example';

$api = fn (string $method, string $path, array $query = [], string $body = '', ?string $origin = null, ?string $file = null)
    => route_api($method, $path, $query, $body, $file ?? temp_store(), $origin);

// ---------- cors_headers — 6 ----------
test('cors: зөвшөөрөгдсөн origin → яг тэр origin буцна ("*" биш)', fn () => assert_same(DEV_ORIGIN, cors_headers(DEV_ORIGIN, 'GET, OPTIONS')['Access-Control-Allow-Origin']));
test('cors: зөвшөөрөгдөөгүй origin → ACAO байхгүй', fn () => assert_same(['Vary' => 'Origin'], cors_headers(EVIL_ORIGIN, 'GET, OPTIONS')));
test('cors: Origin-гүй (ижил origin) → зөвхөн Vary', fn () => assert_same(['Vary' => 'Origin'], cors_headers(null, 'GET, OPTIONS')));
test('cors: Allow-Methods нь тухайн замын методууд', fn () => assert_same('POST, DELETE, OPTIONS', cors_headers(DEV_ORIGIN, 'POST, DELETE, OPTIONS')['Access-Control-Allow-Methods']));
test('cors: Allow-Headers Content-Type, Max-Age 600', function () {
    $h = cors_headers(DEV_ORIGIN, 'GET');
    assert_same(['Content-Type', '600'], [$h['Access-Control-Allow-Headers'], $h['Access-Control-Max-Age']]);
});
test('cors: өөр жагсаалт дамжуулж болно', fn () => assert_true(isset(cors_headers('https://a.mn', 'GET', ['https://a.mn'])['Access-Control-Allow-Origin'])));

// ---------- route_api — 15 ----------
test('GET /api/photos → 200 JSON, nosniff', function () use ($api) {
    $r = $api('GET', '/api/photos');
    assert_same([200, 9, 'application/json; charset=utf-8', 'nosniff'], [$r['status'], $r['body']['total'], $r['headers']['Content-Type'], $r['headers']['X-Content-Type-Options']]);
});
test('GET /api/photos/ (төгсгөлийн /) ч ажиллана', fn () => assert_same(200, $api('GET', '/api/photos/')['status']));
test('GET query шүүлтүүр дамжина', fn () => assert_same([6, 9], array_column($api('GET', '/api/photos', ['category' => 'night', 'q' => 'улаан'])['body']['items'], 'id')));
test('GET /api/photos/4 → нэг зураг', fn () => assert_same('Төв талбай', $api('GET', '/api/photos/4')['body']['title']));
test('GET /api/photos/999 → 404 JSON', fn () => assert_same([404, 'Зураг олдсонгүй.'], [$api('GET', '/api/photos/999')['status'], $api('GET', '/api/photos/999')['body']['error']]));
test('GET /api/photos/abc ба /api/nope → 404', fn () => assert_same([404, 404], [$api('GET', '/api/photos/abc')['status'], $api('GET', '/api/nope')['status']]));
test('POST /api/photos/1/like → 200 {id, likes}', fn () => assert_same(['id' => 1, 'likes' => 13], $api('POST', '/api/photos/1/like')['body']));
test('DELETE /api/photos/1/like → like буцаана', fn () => assert_same(11, $api('DELETE', '/api/photos/1/like')['body']['likes']));
test('POST /api/photos/999/like → 404', fn () => assert_same(404, $api('POST', '/api/photos/999/like')['status']));
test('POST /api/photos зөв JSON → 201 + Location', function () use ($api) {
    $r = $api('POST', '/api/photos', [], json_encode(['title' => 'Хархорин', 'place' => 'Өвөрхангай', 'category' => 'city', 'image' => 'square']));
    assert_same([201, '/api/photos/10', 10], [$r['status'], $r['headers']['Location'], $r['body']['id']]);
});
test('POST /api/photos буруу JSON болон объект биш JSON → 400', fn () => assert_same(
    [400, 400, 400],
    [
        $api('POST', '/api/photos', [], '{title:')['status'],
        $api('POST', '/api/photos', [], '"text"')['status'],
        $api('POST', '/api/photos', [], '[]')['status'],
    ],
));
test('POST /api/photos шалгалт амжилтгүй → 422 + errors', function () use ($api) {
    $r = $api('POST', '/api/photos', [], '{}');
    assert_same([422, ['title', 'place', 'category', 'image']], [$r['status'], array_keys($r['body']['errors'])]);
});
test('PUT /api/photos → 405 + Allow: GET, POST, OPTIONS', function () use ($api) {
    $r = $api('PUT', '/api/photos');
    assert_same([405, 'GET, POST, OPTIONS'], [$r['status'], $r['headers']['Allow']]);
});
test('GET /api/photos/1/like → 405 + Allow: POST, DELETE, OPTIONS', function () use ($api) {
    $r = $api('GET', '/api/photos/1/like');
    assert_same([405, 'POST, DELETE, OPTIONS'], [$r['status'], $r['headers']['Allow']]);
});
test('OPTIONS preflight → 204, body-гүй, CORS + Allow; файлд хүрэхгүй', function () use ($api) {
    $file = temp_store();
    $before = file_get_contents($file);
    $r = $api('OPTIONS', '/api/photos/1/like', [], '', DEV_ORIGIN, $file);
    assert_same([204, null, 'POST, DELETE, OPTIONS', DEV_ORIGIN], [$r['status'], $r['body'], $r['headers']['Allow'], $r['headers']['Access-Control-Allow-Origin']]);
    assert_same($before, file_get_contents($file));
});

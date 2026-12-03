<?php
// Даалгавар 3: жинхэнэ HTTP тест — 14. `php -S` серверийг түр өгөгдлийн файлтай асааж,
// сокетоор жинхэнэ хүсэлт илгээнэ (router.php, api.php, submit.php, header бүгд хамрагдана).
declare(strict_types=1);

final class TestServer
{
    public static ?string $base = null;
    private static $process = null;

    public static function start(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }
        $file = temp_store();
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $public = realpath(__DIR__ . '/../public');
        self::$process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $public, "$public/router.php"],
            [0 => ['pipe', 'r'], 1 => ['file', 'php://temp', 'w'], 2 => ['file', 'php://temp', 'w']],
            $pipes,
            null,
            getenv() + ['LAB14_DATA' => $file],
        );
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.1);
            if ($socket) {
                fclose($socket);
                break;
            }
            usleep(50_000);
        }
        register_shutdown_function([self::class, 'stop']);
        return self::$base = "http://127.0.0.1:$port";
    }

    public static function stop(): void
    {
        if (self::$process) {
            proc_terminate(self::$process);
            self::$process = null;
        }
    }
}

/** @return array{status: int, headers: array<string, string>, body: string, json: mixed} */
function http(string $method, string $path, ?string $body = null, array $headers = []): array
{
    $lines = [];
    foreach ($headers as $name => $value) {
        $lines[] = "$name: $value";
    }
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $lines),
        'content' => $body ?? '',
        'ignore_errors' => true, // 4xx/5xx үед ч body-г уншина
        'follow_location' => 0, // PRG-ийн 303-ийг өөрөө шалгана
        'timeout' => 5,
    ]]);
    $content = (string) @file_get_contents(TestServer::start() . $path, false, $context);
    $responseHeaders = $http_response_header ?? [];
    preg_match('#^HTTP/\S+ (\d{3})#', $responseHeaders[0] ?? '', $m);
    $parsed = [];
    foreach (array_slice($responseHeaders, 1) as $line) {
        [$name, $value] = array_map('trim', explode(':', $line, 2) + [1 => '']);
        $parsed[strtolower($name)] = $value;
    }
    return ['status' => (int) ($m[1] ?? 0), 'headers' => $parsed, 'body' => $content, 'json' => json_decode($content, true)];
}

const JSON_HEADERS = ['Content-Type' => 'application/json'];
const FORM_HEADERS = ['Content-Type' => 'application/x-www-form-urlencoded'];

test('GET / → frontend index.html (өөрчлөлтгүй static файл)', function () {
    $r = http('GET', '/');
    assert_same(200, $r['status']);
    assert_contains('<script type="module" src="js/app.js"></script>', $r['body']);
});
test('GET /js/api.js → JavaScript', function () {
    $r = http('GET', '/js/api.js');
    assert_same(200, $r['status']);
    assert_contains('javascript', $r['headers']['content-type']);
});
test('GET /api/photos → 200 JSON, нийт 9', function () {
    $r = http('GET', '/api/photos');
    assert_same([200, 'application/json; charset=utf-8', 9], [$r['status'], $r['headers']['content-type'], $r['json']['total']]);
});
test('GET /api/photos?category=night&per_page=2&page=2 → хуудаслалт', function () {
    $r = http('GET', '/api/photos?category=night&per_page=2&page=2');
    assert_same([2, 2, [9]], [$r['json']['page'], $r['json']['pages'], array_column($r['json']['items'], 'id')]);
});
test('GET /api/photos?q=<кирилл, URL-encode> → хайлт', fn () => assert_same([1], array_column(http('GET', '/api/photos?q=' . rawurlencode('Хөвсгөл'))['json']['items'], 'id')));
test('GET /api/photos/999 → 404 JSON', function () {
    $r = http('GET', '/api/photos/999');
    assert_same([404, 'Зураг олдсонгүй.'], [$r['status'], $r['json']['error']]);
});
test('POST /api/photos/1/like → 200, likes 13', fn () => assert_same(['id' => 1, 'likes' => 13], http('POST', '/api/photos/1/like')['json']));
test('DELETE /api/photos/1/like → likes 12 (сервер дээр хадгалагдсан)', fn () => assert_same(12, http('DELETE', '/api/photos/1/like')['json']['likes']));
test('POST /api/photos буруу JSON → 400', fn () => assert_same(400, http('POST', '/api/photos', '{oops', JSON_HEADERS)['status']));
test('POST /api/photos дутуу өгөгдөл → 422 + errors', function () {
    $r = http('POST', '/api/photos', json_encode(['title' => 'А']), JSON_HEADERS);
    assert_same([422, true], [$r['status'], isset($r['json']['errors']['title'])]);
});
test('POST /api/photos зөв → 201 + Location, дараа нь GET-ээр олдоно', function () {
    $r = http('POST', '/api/photos', json_encode(['title' => 'Хархорин', 'place' => 'Өвөрхангай', 'category' => 'city', 'image' => 'square']), JSON_HEADERS);
    assert_same([201, '/api/photos/10'], [$r['status'], $r['headers']['location']]);
    assert_same('Хархорин', http('GET', '/api/photos/10')['json']['title']);
});
test('PATCH /api/photos → 405 + Allow header', function () {
    $r = http('PATCH', '/api/photos');
    assert_same([405, 'GET, POST, OPTIONS'], [$r['status'], $r['headers']['allow']]);
});
test('OPTIONS preflight (зөвшөөрөгдсөн Origin) → 204 + CORS header', function () {
    $r = http('OPTIONS', '/api/photos', null, [
        'Origin' => 'http://localhost:5173',
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'content-type',
    ]);
    assert_same([204, 'http://localhost:5173', 'GET, POST, OPTIONS', ''], [
        $r['status'], $r['headers']['access-control-allow-origin'], $r['headers']['access-control-allow-methods'], $r['body'],
    ]);
});
test('submit.php: POST → 303 → GET амжилт, XSS escape-тэй', function () {
    $form = http_build_query(['title' => '<script>alert(1)</script>', 'place' => 'Дархан', 'category' => 'city', 'image' => 'square']);
    $post = http('POST', '/submit.php', $form, FORM_HEADERS);
    assert_same([303, 'submit.php?created=11'], [$post['status'], $post['headers']['location']]);
    $page = http('GET', '/' . $post['headers']['location']);
    assert_contains('Амжилттай нэмэгдлээ', $page['body']);
    assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;', $page['body']);
    assert_not_contains('<script>alert(1)', $page['body']);
});

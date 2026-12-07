<?php
// Даалгавар 4: CORS ба API router. route_api нь header/echo хийхгүй,
// [status, headers, body]-г буцаадаг тул серверт асаахгүйгээр тестлэгдэнэ.
declare(strict_types=1);

require_once __DIR__ . '/store.php';

/** Гадны (өөр origin-оос) хандахыг зөвшөөрөх жагсаалт. Ижил origin-д CORS хэрэггүй. */
const ALLOWED_ORIGINS = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
];

/**
 * CORS header-ууд. Origin зөвшөөрөгдсөн бол яг тэр origin-ийг буцаана ("*" биш),
 * кэш origin-оор ялгагдахын тулд Vary: Origin үргэлж нэмнэ.
 * @param string $allow тухайн замын зөвшөөрөгдсөн методууд ("GET, POST, OPTIONS")
 */
function cors_headers(?string $origin, string $allow, array $allowed = ALLOWED_ORIGINS): array
{
    $headers = ['Vary' => 'Origin'];
    if ($origin === null || $origin === '' || !in_array($origin, $allowed, true)) {
        return $headers;
    }
    return $headers + [
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Methods' => $allow,
        'Access-Control-Allow-Headers' => 'Content-Type',
        'Access-Control-Max-Age' => '600',
    ];
}

function api_response(int $status, ?array $body, array $headers = []): array
{
    $base = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store'];
    if ($body !== null) {
        $base['Content-Type'] = 'application/json; charset=utf-8';
    }
    return ['status' => $status, 'headers' => $headers + $base, 'body' => $body];
}

function api_error(int $status, string $message, array $headers = [], array $extra = []): array
{
    return api_response($status, ['error' => $message] + $extra, $headers);
}

/**
 * Замыг таньж, тухайн замд ямар методууд байгааг ба handler-ийг буцаана.
 * @return array{allow: string[], handlers: array<string, callable>}|null
 */
function api_match(string $path, array $query, string $body, string $file): ?array
{
    $path = rtrim($path, '/');

    if ($path === '/api/photos') {
        return [
            'allow' => ['GET', 'POST'],
            'handlers' => [
                'GET' => fn () => api_response(200, list_photos($file, $query)),
                'POST' => function () use ($body, $file): array {
                    try {
                        $input = json_decode($body, false, 16, JSON_THROW_ON_ERROR);
                    } catch (JsonException) {
                        return api_error(400, 'JSON буруу байна.');
                    }
                    if (!$input instanceof stdClass) {
                        return api_error(400, 'JSON объект хүлээж байна.');
                    }
                    $result = create_photo($file, get_object_vars($input));
                    if (!$result['ok']) {
                        return api_error(422, 'Шалгалт амжилтгүй.', [], ['errors' => $result['errors']]);
                    }
                    $id = $result['photo']['id'];
                    return api_response(201, $result['photo'], ['Location' => "/api/photos/$id"]);
                },
            ],
        ];
    }

    if ($path === '/api/meta') {
        return [
            'allow' => ['GET'],
            'handlers' => ['GET' => fn () => api_response(200, ['categories' => CATEGORIES, 'images' => IMAGES])],
        ];
    }

    if (preg_match('#^/api/photos/([1-9][0-9]{0,8})$#', $path, $m)) {
        $id = (int) $m[1];
        return [
            'allow' => ['GET'],
            'handlers' => [
                'GET' => fn () => ($photo = find_photo($file, $id))
                    ? api_response(200, $photo)
                    : api_error(404, 'Зураг олдсонгүй.'),
            ],
        ];
    }

    if (preg_match('#^/api/photos/([1-9][0-9]{0,8})/like$#', $path, $m)) {
        $id = (int) $m[1];
        $like = fn (int $delta) => ($result = like_photo($file, $id, $delta))
            ? api_response(200, $result)
            : api_error(404, 'Зураг олдсонгүй.');
        return [
            'allow' => ['POST', 'DELETE'],
            'handlers' => ['POST' => fn () => $like(1), 'DELETE' => fn () => $like(-1)],
        ];
    }

    return null;
}

/**
 * API-ийн бүх хүсэлт эндээс дамжина.
 * - замгүй → 404
 * - OPTIONS (preflight) → 204 + CORS + Allow, body-гүй
 * - тухайн замд байхгүй метод → 405 + Allow
 */
function route_api(string $method, string $path, array $query = [], string $body = '', ?string $file = null, ?string $origin = null, array $allowedOrigins = ALLOWED_ORIGINS): array
{
    $file ??= store_path();
    $method = strtoupper($method);
    $route = api_match($path, $query, $body, $file);

    if ($route === null) {
        return api_error(404, 'Ийм зам байхгүй.', cors_headers($origin, 'OPTIONS', $allowedOrigins));
    }

    $allow = implode(', ', [...$route['allow'], 'OPTIONS']);
    $cors = cors_headers($origin, $allow, $allowedOrigins);

    if ($method === 'OPTIONS') {
        return api_response(204, null, ['Allow' => $allow] + $cors);
    }
    if (!isset($route['handlers'][$method])) {
        return api_error(405, "$method метод энэ замд зөвшөөрөгдөөгүй.", ['Allow' => $allow] + $cors);
    }

    $response = $route['handlers'][$method]();
    $response['headers'] = $cors + $response['headers'];
    return $response;
}

/** route_api-ийн хариуг жинхэнэ HTTP хариу болгон илгээнэ (public/api.php ашиглана). */
function send_api_response(array $response): void
{
    http_response_code($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header("$name: $value");
    }
    if ($response['body'] !== null) {
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

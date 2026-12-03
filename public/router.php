<?php
// PHP-ийн built-in серверт зориулсан router:
//   php -S localhost:8000 -t public public/router.php
// /api/* → api.php, байгаа файл → шууд (static эсвэл .php), бусад → 404.
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path === '/api' || str_starts_with($path, '/api/')) {
    require __DIR__ . '/api.php';
    return true;
}

if ($path === '/') {
    return false; // index.html
}

$file = realpath(__DIR__ . $path);
if ($file !== false && str_starts_with($file, __DIR__) && is_file($file) && basename($file) !== 'router.php') {
    return false; // built-in сервер өөрөө өгнө (.php бол ажиллуулна)
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Олдсонгүй';
return true;

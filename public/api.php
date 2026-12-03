<?php
// /api/* хүсэлтийн орох цэг. Node серверийн route-уудыг яг ижлээр нь давтана.
declare(strict_types=1);

require_once __DIR__ . '/../src/api.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Apache дээр дэд хавтаст байрлуулсан бол (/lab14/public/api/...) /api/-аас хойших хэсгийг авна.
$apiAt = strpos($path, '/api/');
$path = $apiAt === false ? $path : substr($path, $apiAt);

send_api_response(route_api(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $path,
    $_GET,
    (string) file_get_contents('php://input'),
    store_path(),
    $_SERVER['HTTP_ORIGIN'] ?? null,
));

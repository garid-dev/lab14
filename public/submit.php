<?php
// Шинэ зураг нэмэх маягт (JavaScript-гүй ажиллана). Логик нь src/submit_page.php-д.
declare(strict_types=1);

require_once __DIR__ . '/../src/submit_page.php';

$response = submit_handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST, $_GET, store_path());

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header("$name: $value");
}
echo $response['html'];

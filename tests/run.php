<?php
// Бүх тестийг ажиллуулна:  php tests/run.php        (-v: тест бүрийг харуулна)
//                          php tests/run.php helpers  (нэг хэсгийг)
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

$verbose = in_array('-v', $argv, true);
$only = array_values(array_filter(array_slice($argv, 1), fn ($a) => $a !== '-v'));

// [файл, гарчиг, даалгаварт заасан тоо]
$suites = [
    'helpers' => ['helpers_test.php', '1. Цэвэр функцууд', 57],
    'submit' => ['submit_test.php', '2. validate_submission ба submit.php', 33],
    'store' => ['store_test.php', '3. list_photos, like_photo, create_photo', 31],
    'http' => ['http_test.php', '3. Жинхэнэ HTTP тест', 14],
    'api' => ['api_test.php', '4. cors_headers ба route_api', 21],
];

$allOk = true;
$total = 0;
foreach ($suites as $key => [$file, $title, $expected]) {
    if ($only !== [] && !in_array($key, $only, true)) {
        continue;
    }
    require __DIR__ . '/' . $file;
    $total += count($GLOBALS['__tests']);
    $allOk = run_suite($title, $expected, $verbose) && $allOk;
}

echo $allOk ? "\nБүгд амжилттай ($total тест)\n" : "\nАЛДАА гарлаа\n";
exit($allOk ? 0 : 1);

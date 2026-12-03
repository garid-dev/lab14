<?php
// Нэг "хэрэглэгч" (PHP процесс): нэг зурагт $count удаа like дарна.
// php like_worker.php <файл> <id> <тоо> <lock 1|0> <эхлэх unix цаг (microtime)>
declare(strict_types=1);

require_once __DIR__ . '/../src/store.php';

[, $file, $id, $count, $lock, $startAt] = $argv;

// Бүх процесс нэг агшинд эхлэхийн тулд хүлээнэ (зэрэг байдлыг хамгийн их болгоно).
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

$errors = 0;
$missing = 0;
for ($i = 0; $i < (int) $count; $i++) {
    try {
        if (like_photo($file, (int) $id, 1, $lock === '1') === null) {
            $missing++; // файл хоосон/дутуу уншигдсан тул зураг "олдоогүй"
        }
    } catch (Throwable) {
        $errors++; // хагас бичигдсэн JSON-ийг уншсан
    }
}

echo json_encode(['errors' => $errors, 'missing' => $missing]);

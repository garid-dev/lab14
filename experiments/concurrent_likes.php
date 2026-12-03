<?php
// Даалгавар 5: зэрэг like-ийн туршилт — flock-тэй ба flock-гүй.
//   php experiments/concurrent_likes.php [процесс=8] [like/процесс=200] [давталт=3]
// Apache/php-fpm дээр хүсэлт бүр тусдаа процесс/thread-д зэрэг ажилладгийг
// N ширхэг PHP процессыг нэг агшинд эхлүүлж загварчилна.
declare(strict_types=1);

require_once __DIR__ . '/../src/store.php';

$workers = (int) ($argv[1] ?? 8);
$perWorker = (int) ($argv[2] ?? 200);
$rounds = (int) ($argv[3] ?? 3);
const PHOTO_ID = 1;

function run_round(bool $lock, int $workers, int $perWorker): array
{
    $file = tempnam(sys_get_temp_dir(), 'lab14_race_');
    copy(SEED_FILE, $file);
    $initial = json_decode(file_get_contents($file), true)[0]['likes'];
    $startAt = microtime(true) + 0.8; // бүх процесс ачаалагдах хугацаа

    $processes = [];
    for ($w = 0; $w < $workers; $w++) {
        $processes[] = proc_open(
            [PHP_BINARY, __DIR__ . '/like_worker.php', $file, (string) PHOTO_ID, (string) $perWorker, $lock ? '1' : '0', (string) $startAt],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $outputs[] = $pipes[1];
    }

    $errors = 0;
    $missing = 0;
    foreach ($processes as $i => $process) {
        $result = json_decode(stream_get_contents($outputs[$i]), true) ?? ['errors' => $perWorker, 'missing' => 0];
        $errors += $result['errors'];
        $missing += $result['missing'];
        proc_close($process);
    }
    $elapsed = microtime(true) - $startAt;

    $raw = (string) file_get_contents($file);
    unlink($file);
    $data = json_decode($raw, true);
    $photo = is_array($data) ? array_values(array_filter($data, fn ($p) => ($p['id'] ?? 0) === PHOTO_ID))[0] ?? null : null;

    $expected = $initial + $workers * $perWorker;
    $actual = $photo['likes'] ?? null;
    return [
        'expected' => $expected,
        'actual' => $actual,
        'lost' => $actual === null ? $workers * $perWorker : $expected - $actual,
        'errors' => $errors,
        'missing' => $missing,
        'photos_left' => is_array($data) ? count($data) : 0,
        'valid_json' => is_array($data),
        'seconds' => $elapsed,
    ];
}

printf("Туршилт: %d процесс × %d like = %d like зэрэг (зураг #%d, эхний утга 12), %d давталт\n\n",
    $workers, $perWorker, $workers * $perWorker, PHOTO_ID, $rounds);
echo "| Горим | Давталт | Хүлээсэн | Бодит | Алдагдсан like | JSON алдаа | \"Олдоогүй\" | Үлдсэн зураг | Хугацаа |\n";
echo "|---|---|---|---|---|---|---|---|---|\n";

foreach ([true, false] as $lock) {
    for ($r = 1; $r <= $rounds; $r++) {
        $x = run_round($lock, $workers, $perWorker);
        printf("| %s | %d | %d | %s | %d (%.1f%%) | %d | %d | %d/9%s | %.2f с |\n",
            $lock ? 'flock LOCK_EX' : 'flock-гүй',
            $r,
            $x['expected'],
            $x['actual'] ?? 'устсан',
            $x['lost'],
            100 * $x['lost'] / ($workers * $perWorker),
            $x['errors'],
            $x['missing'],
            $x['photos_left'],
            $x['valid_json'] ? '' : ' (эвдэрсэн JSON)',
            $x['seconds'],
        );
    }
}

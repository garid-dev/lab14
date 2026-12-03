<?php
// Даалгавар 3: JSON файлд хадгалах давхарга. Бичих бүр flock(LOCK_EX)-ээр түгжигдэнэ.
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/validate.php';

const SEED_FILE = __DIR__ . '/../data/photos.seed.json';
const PER_PAGE_DEFAULT = 6;
const PER_PAGE_MAX = 24;

/** Өгөгдлийн файлын зам. Тест ба туршилт LAB14_DATA орчны хувьсагчаар солино. */
function store_path(): string
{
    return getenv('LAB14_DATA') ?: __DIR__ . '/../data/photos.json';
}

/** Файл байхгүй бол seed-ээс үүсгэнэ. */
function store_ensure(string $file): void
{
    if (!is_file($file)) {
        copy(SEED_FILE, $file);
    }
}

function store_decode(string $raw): array
{
    return $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}

/** Уншихдаа LOCK_SH: өөр процесс бичиж дуусахыг хүлээнэ, бусад уншигчийг хаахгүй. */
function store_read(string $file): array
{
    store_ensure($file);
    $handle = fopen($file, 'rb');
    flock($handle, LOCK_SH);
    $raw = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return store_decode($raw);
}

/**
 * Унших → өөрчлөх → бичих үйлдлийг нэг түгжээн дотор хийнэ.
 * $change($photos) нь [шинэ $photos, үр дүн] буцаана; шинэ $photos === null бол бичихгүй.
 * $lock=false нь зөвхөн flock-гүй үед юу болохыг харуулах туршилтад зориулагдсан.
 */
function store_update(string $file, callable $change, bool $lock = true): mixed
{
    store_ensure($file);
    $handle = fopen($file, 'c+b');
    if ($lock) {
        flock($handle, LOCK_EX);
    }
    try {
        [$photos, $result] = $change(store_decode(stream_get_contents($handle)));
        if ($photos !== null) {
            $json = json_encode($photos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $json . "\n");
            fflush($handle);
        }
        return $result;
    } finally {
        if ($lock) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);
    }
}

/**
 * GET /api/photos. $query нь $_GET (q, category, sort, page, per_page).
 * Оролтыг input_* -ээр цэвэрлээд filter_photos → paginate.
 */
function list_photos(string $file, array $query): array
{
    $filters = [
        'q' => input_string($query, 'q', 100),
        'category' => input_string($query, 'category', 20, 'all'),
        'sort' => input_string($query, 'sort', 10, 'id'),
    ];
    $perPage = input_int($query, 'per_page', PER_PAGE_DEFAULT, 1, PER_PAGE_MAX);
    $page = input_int($query, 'page', 1, 1);

    $result = paginate(filter_photos(store_read($file), $filters), $page, $perPage);
    $result['filters'] = $filters;
    return $result;
}

function find_photo(string $file, int $id): ?array
{
    foreach (store_read($file) as $photo) {
        if ($photo['id'] === $id) {
            return $photo;
        }
    }
    return null;
}

/**
 * Like нэмэх (+1) эсвэл буцаах (-1, 0-ээс доош орохгүй).
 * @return array{id: int, likes: int}|null зураг олдохгүй бол null
 */
function like_photo(string $file, int $id, int $delta = 1, bool $lock = true): ?array
{
    return store_update($file, function (array $photos) use ($id, $delta): array {
        foreach ($photos as $i => $photo) {
            if ($photo['id'] === $id) {
                $photos[$i]['likes'] = max(0, $photo['likes'] + $delta);
                return [$photos, ['id' => $id, 'likes' => $photos[$i]['likes']]];
            }
        }
        return [null, null];
    }, $lock);
}

/**
 * Шинэ зураг нэмнэ. Оролтыг validate_submission-оор шалгаж, алдаатай бол файлд хүрэхгүй.
 * @return array{ok: true, photo: array}|array{ok: false, errors: array, data: array}
 */
function create_photo(string $file, array $input, ?string $now = null): array
{
    $check = validate_submission($input);
    if (!$check['ok']) {
        return ['ok' => false, 'errors' => $check['errors'], 'data' => $check['data']];
    }
    $data = $check['data'];

    $photo = store_update($file, function (array $photos) use ($data, $now): array {
        $id = array_reduce($photos, fn (int $max, array $p) => max($max, $p['id']), 0) + 1;
        $photo = [
            'id' => $id,
            'title' => $data['title'],
            'place' => $data['place'],
            'category' => $data['category'],
            'likes' => 0,
            'src' => 'images/' . $data['image'] . '.svg',
            'alt' => $data['description'] !== '' ? $data['description'] : IMAGES[$data['image']],
            'description' => $data['description'],
            'created_at' => $now ?? date(DATE_ATOM),
        ];
        $photos[] = $photo;
        return [$photos, $photo];
    });

    return ['ok' => true, 'photo' => $photo];
}

<?php
// Даалгавар 1: цэвэр функцууд. Файл, сүлжээ, глобал төлөвт хүрэхгүй — оролт → гаралт.
declare(strict_types=1);

/** Монгол кирилл үсгийн цагаан толгойн дараалал (ө, ү нь о, у-гийн дараа). */
const MN_ALPHABET = 'абвгдеёжзийклмноөпрстуүфхцчшщъыьэюя';

/**
 * HTML-д гаргахаас өмнө escape хийнэ. `& < > " '` бүгд entity болно.
 * Буруу UTF-8 байтыг U+FFFD-ээр солино (ENT_SUBSTITUTE), скаляр биш утга → ''.
 */
function e(mixed $value): string
{
    if ($value === null || !is_scalar($value)) {
        return '';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * $_GET / $_POST / JSON массиваас текст авна.
 * - байхгүй эсвэл массив (title[]=x) бол $default
 * - буруу UTF-8 бол ''
 * - control тэмдэгтийг хасна; $multiline=false бол мөр шилжилт → зай
 * - trim хийгээд $max тэмдэгтээр (байт биш) тасална
 */
function input_string(array $src, string $key, int $max = 200, string $default = '', bool $multiline = false): string
{
    if (!array_key_exists($key, $src) || !is_scalar($src[$key])) {
        return $default;
    }
    $value = (string) $src[$key];
    if (!mb_check_encoding($value, 'UTF-8')) {
        return '';
    }
    $value = str_replace("\r\n", "\n", $value);
    $value = $multiline
        ? preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $value)
        : preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    return mb_substr(trim($value), 0, max(0, $max));
}

/**
 * Бүхэл тоо авна. Тоо биш ("abc", "3.5", массив) бол $default,
 * хязгаараас гарвал $min / $max руу шахна.
 */
function input_int(array $src, string $key, int $default = 0, ?int $min = null, ?int $max = null): int
{
    $raw = $src[$key] ?? null;
    if (is_int($raw)) {
        $value = $raw;
    } elseif (is_string($raw)) {
        $parsed = filter_var(trim($raw), FILTER_VALIDATE_INT);
        $value = $parsed === false ? $default : $parsed;
    } else {
        $value = $default;
    }
    if ($min !== null && $value < $min) {
        $value = $min;
    }
    if ($max !== null && $value > $max) {
        $value = $max;
    }
    return $value;
}

/** Хайлтад зориулж текстийг нэгтгэнэ: жижиг үсэг, ё → е, илүү зайг нэг болгож trim. */
function norm_text(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = str_replace('ё', 'е', $text);
    return trim(preg_replace('/\s+/u', ' ', $text));
}

/** Нэг тэмдэгтийн эрэмбийн жин: ASCII (тоо, латин) → монгол кирилл → бусад. */
function mn_rank(string $char): int
{
    static $order = null;
    $order ??= array_flip(mb_str_split(MN_ALPHABET));
    $lower = mb_strtolower($char, 'UTF-8');
    if (isset($order[$lower])) {
        return 0x1000 + $order[$lower];
    }
    $code = mb_ord($lower, 'UTF-8');
    return $code < 0x80 ? $code : 0x2000 + $code;
}

/**
 * Монгол цагаан толгойн дарааллаар харьцуулна (usort-д). strcmp нь
 * UTF-8 байтаар харьцуулдаг тул "Өвөл", "Үүл"-ийг "Я"-гийн ард тавьдаг — үүнийг засна.
 * Том/жижиг үсэг ялгахгүй; яг ижил бол том үсэгтэйг нь түрүүлж тогтвортой байлгана.
 */
function mn_compare(string $a, string $b): int
{
    $x = mb_str_split($a);
    $y = mb_str_split($b);
    $n = min(count($x), count($y));
    for ($i = 0; $i < $n; $i++) {
        $diff = mn_rank($x[$i]) <=> mn_rank($y[$i]);
        if ($diff !== 0) {
            return $diff;
        }
    }
    return (count($x) <=> count($y)) ?: (strcmp($a, $b) <=> 0);
}

/**
 * Зургуудыг шүүж эрэмбэлнэ. $opts: q, category ('all' | ангилал), sort ('id' | 'title' | 'likes' | 'new').
 * Анхны массивыг өөрчлөхгүй, 0-ээс эхэлсэн индекстэй шинэ массив буцаана.
 */
function filter_photos(array $photos, array $opts = []): array
{
    $q = norm_text((string) ($opts['q'] ?? ''));
    $category = (string) ($opts['category'] ?? 'all');
    $sort = (string) ($opts['sort'] ?? 'id');

    $result = array_values(array_filter($photos, function (array $p) use ($q, $category): bool {
        if ($category !== '' && $category !== 'all' && ($p['category'] ?? '') !== $category) {
            return false;
        }
        if ($q === '') {
            return true;
        }
        return str_contains(norm_text($p['title'] ?? ''), $q)
            || str_contains(norm_text($p['place'] ?? ''), $q);
    }));

    usort($result, match ($sort) {
        'title' => fn ($a, $b) => mn_compare($a['title'], $b['title']) ?: $a['id'] <=> $b['id'],
        'likes' => fn ($a, $b) => $b['likes'] <=> $a['likes'] ?: $a['id'] <=> $b['id'],
        'new' => fn ($a, $b) => $b['id'] <=> $a['id'],
        default => fn ($a, $b) => $a['id'] <=> $b['id'],
    });
    return $result;
}

/**
 * Хуудаслана. Хуудас хязгаараас гарвал [1, pages] руу шахна; хоосон жагсаалт ч 1 хуудастай.
 * @return array{items: array, page: int, per_page: int, total: int, pages: int, has_prev: bool, has_next: bool}
 */
function paginate(array $items, int $page, int $perPage): array
{
    $perPage = max(1, $perPage);
    $total = count($items);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return [
        'items' => array_slice(array_values($items), ($page - 1) * $perPage, $perPage),
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'pages' => $pages,
        'has_prev' => $page > 1,
        'has_next' => $page < $pages,
    ];
}

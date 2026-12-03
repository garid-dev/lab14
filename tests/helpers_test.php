<?php
// Даалгавар 1: e, input_string, input_int, norm_text, mn_compare, filter_photos, paginate — 57 тест.
declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';

$photos = json_decode((string) file_get_contents(__DIR__ . '/../data/photos.seed.json'), true);
$ids = fn (array $list) => array_column($list, 'id');

// ---------- e() — 8 ----------
test('e: < ба > entity болно', fn () => assert_same('&lt;b&gt;', e('<b>')));
test('e: & entity болно', fn () => assert_same('Tom &amp; Jerry', e('Tom & Jerry')));
test('e: давхар хашилт', fn () => assert_same('a=&quot;1&quot;', e('a="1"')));
test('e: дан хашилт', fn () => assert_same('it&apos;s', e("it's")));
test('e: null → хоосон', fn () => assert_same('', e(null)));
test('e: массив → хоосон (алдаа шидэхгүй)', fn () => assert_same('', e(['<x>'])));
test('e: буруу UTF-8 → U+FFFD', fn () => assert_same("a\u{FFFD}b", e("a\xC3b")));
test('e: XSS payload-д < үлдэхгүй', fn () => assert_not_contains('<', e('<img src=x onerror="alert(1)">')));

// ---------- input_string() — 9 ----------
test('input_string: trim', fn () => assert_same('Нуур', input_string(['t' => "  Нуур \n"], 't')));
test('input_string: байхгүй түлхүүр → ""', fn () => assert_same('', input_string([], 't')));
test('input_string: байхгүй түлхүүр → өгсөн default', fn () => assert_same('all', input_string([], 'c', 20, 'all')));
test('input_string: массив (t[]=x) → default', fn () => assert_same('', input_string(['t' => ['x']], 't')));
test('input_string: max нь байт биш тэмдэгтээр', fn () => assert_same('ӨӨӨӨӨ', input_string(['t' => str_repeat('Ө', 10)], 't', 5)));
test('input_string: control тэмдэгт (NUL, ESC) хасагдана', fn () => assert_same('a b', input_string(['t' => "a\0\x1Bb"], 't')));
test('input_string: нэг мөрт оролтод мөр шилжилт → зай', fn () => assert_same('a b', input_string(['t' => "a\r\nb"], 't')));
test('input_string: multiline үед \n хадгалж, \r\n-ийг \n болгоно', fn () => assert_same("a\nb", input_string(['t' => "a\r\nb\0"], 't', 50, '', true)));
test('input_string: буруу UTF-8 → ""', fn () => assert_same('', input_string(['t' => "\xFF\xFE"], 't')));

// ---------- input_int() — 9 ----------
test('input_int: "5" → 5', fn () => assert_same(5, input_int(['p' => '5'], 'p')));
test('input_int: " 7 " → 7', fn () => assert_same(7, input_int(['p' => ' 7 '], 'p')));
test('input_int: байхгүй → default', fn () => assert_same(1, input_int([], 'p', 1)));
test('input_int: "abc" → default', fn () => assert_same(1, input_int(['p' => 'abc'], 'p', 1)));
test('input_int: "3.5" → default', fn () => assert_same(1, input_int(['p' => '3.5'], 'p', 1)));
test('input_int: массив → default', fn () => assert_same(6, input_int(['p' => ['9']], 'p', 6)));
test('input_int: min-ээс бага → min', fn () => assert_same(1, input_int(['p' => '-4'], 'p', 1, 1)));
test('input_int: max-аас их → max', fn () => assert_same(24, input_int(['p' => '1000'], 'p', 6, 1, 24)));
test('input_int: хязгааргүй үед сөрөг тоо зөвшөөрөгдөнө', fn () => assert_same(-2, input_int(['p' => '-2'], 'p')));

// ---------- norm_text() — 5 ----------
test('norm_text: кирилл (Ө, Ү) жижиг үсэг болно', fn () => assert_same('өвөл үүл', norm_text('ӨВӨЛ ҮҮЛ')));
test('norm_text: trim ба олон зайг нэг болгоно', fn () => assert_same('хөвсгөл нуур', norm_text('  Хөвсгөл    нуур ')));
test('norm_text: tab, мөр шилжилт → нэг зай', fn () => assert_same('а б', norm_text("а\t\n б")));
test('norm_text: ё → е', fn () => assert_same('елка', norm_text('Ёлка')));
test('norm_text: хоосон → хоосон', fn () => assert_same('', norm_text('   ')));

// ---------- mn_compare() — 9 ----------
test('mn_compare: а < б', fn () => assert_true(mn_compare('а', 'б') < 0));
test('mn_compare: о < ө < п', fn () => assert_true(mn_compare('о', 'ө') < 0 && mn_compare('ө', 'п') < 0));
test('mn_compare: у < ү < ф', fn () => assert_true(mn_compare('у', 'ү') < 0 && mn_compare('ү', 'ф') < 0));
test('mn_compare: "Үнэг" < "Ямаа" (strcmp буруу эрэмбэлдэг)', function () {
    assert_true(strcmp('Үнэг', 'Ямаа') > 0, 'strcmp-ийн алдааг харуулах');
    assert_true(mn_compare('Үнэг', 'Ямаа') < 0);
});
test('mn_compare: том/жижиг үсэг ялгахгүй ("Анар" < "бат")', fn () => assert_true(mn_compare('Анар', 'бат') < 0));
test('mn_compare: угтвар нь богино нь түрүүлнэ', fn () => assert_true(mn_compare('Хот', 'Хотын') < 0));
test('mn_compare: ижил → 0', fn () => assert_same(0, mn_compare('Тэрэлж', 'Тэрэлж')));
test('mn_compare: usort монгол цагаан толгойгоор', function () {
    $words = ['Яст', 'Үүл', 'Өвөл', 'Ус', 'Аав', 'Оюу', 'Ёс', 'Еэвэн'];
    usort($words, 'mn_compare');
    assert_same(['Аав', 'Еэвэн', 'Ёс', 'Оюу', 'Өвөл', 'Ус', 'Үүл', 'Яст'], $words);
});
test('mn_compare: тоо ба латин кириллээс өмнө', fn () => assert_true(mn_compare('2026', 'Аав') < 0 && mn_compare('Lab', 'Аав') < 0));

// ---------- filter_photos() — 10 ----------
test('filter_photos: сонголтгүй → бүгд, id дарааллаар', fn () => assert_same(range(1, 9), $ids(filter_photos($photos))));
test('filter_photos: ангиллаар', fn () => assert_same([6, 7, 9], $ids(filter_photos($photos, ['category' => 'night']))));
test('filter_photos: "all" → бүгд', fn () => assert_same(9, count(filter_photos($photos, ['category' => 'all']))));
test('filter_photos: q нэрээр, том жижиг үсэг ялгахгүй', fn () => assert_same([1], $ids(filter_photos($photos, ['q' => 'НУУР']))));
test('filter_photos: q байршлаар', fn () => assert_same([7, 8], $ids(filter_photos($photos, ['q' => 'тэрэлж']))));
test('filter_photos: q + ангилал хамт', fn () => assert_same([6, 9], $ids(filter_photos($photos, ['q' => 'улаанбаатар', 'category' => 'night']))));
test('filter_photos: sort=title монгол дарааллаар', fn () => assert_same(
    ['Алтайн оргилууд', 'Говийн манхан', 'Зайсан толгой', 'Мэлхий хад', 'Сүүн зам', 'Төв талбай', 'Хотын гэрэл', 'Хөвсгөл нуур', 'Шөнийн гудамж'],
    array_column(filter_photos($photos, ['sort' => 'title']), 'title'),
));
test('filter_photos: sort=likes буурахаар', fn () => assert_same([3, 1, 7], array_slice($ids(filter_photos($photos, ['sort' => 'likes'])), 0, 3)));
test('filter_photos: sort=new шинэ нь эхэндээ', fn () => assert_same(9, filter_photos($photos, ['sort' => 'new'])[0]['id']));
test('filter_photos: анхны массивыг өөрчлөхгүй', function () use ($photos) {
    $copy = $photos;
    filter_photos($photos, ['sort' => 'likes', 'category' => 'city']);
    assert_same($copy, $photos);
});

// ---------- paginate() — 7 ----------
test('paginate: эхний хуудас', function () {
    $p = paginate(range(1, 9), 1, 4);
    assert_same([1, 2, 3, 4], $p['items']);
    assert_same(['page' => 1, 'per_page' => 4, 'total' => 9, 'pages' => 3], array_slice($p, 1, 4));
});
test('paginate: сүүлийн дутуу хуудас', fn () => assert_same([9], paginate(range(1, 9), 3, 4)['items']));
test('paginate: хэт их хуудас → сүүлийнх руу шахна', fn () => assert_same(3, paginate(range(1, 9), 99, 4)['page']));
test('paginate: 0 эсвэл сөрөг хуудас → 1', fn () => assert_same(1, paginate(range(1, 9), -3, 4)['page']));
test('paginate: хоосон жагсаалт → 1 хуудас, хоосон items', fn () => assert_same([[], 1, 0], [paginate([], 2, 6)['items'], paginate([], 2, 6)['pages'], paginate([], 2, 6)['total']]));
test('paginate: has_prev / has_next', function () {
    $middle = paginate(range(1, 9), 2, 4);
    $last = paginate(range(1, 9), 3, 4);
    assert_same([true, true, true, false], [$middle['has_prev'], $middle['has_next'], $last['has_prev'], $last['has_next']]);
});
test('paginate: per_page 0 → 1', fn () => assert_same(1, paginate(range(1, 3), 1, 0)['per_page']));

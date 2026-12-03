<?php
// Даалгавар 3: list_photos, like_photo, create_photo — 31 тест (түр JSON файл дээр).
declare(strict_types=1);

require_once __DIR__ . '/../src/store.php';

function new_photo(array $override = []): array
{
    return $override + ['title' => 'Хархорин', 'place' => 'Өвөрхангай', 'category' => 'city', 'image' => 'square'];
}

// ---------- list_photos — 11 ----------
test('list: анхдагч 1-р хуудас, 6 зураг, нийт 9', function () {
    $r = list_photos(temp_store(), []);
    assert_same([1, 6, 9, 2, 6], [$r['page'], $r['per_page'], $r['total'], $r['pages'], count($r['items'])]);
});
test('list: 2-р хуудас үлдсэн 3', fn () => assert_same([7, 8, 9], array_column(list_photos(temp_store(), ['page' => '2'])['items'], 'id')));
test('list: per_page дээд хязгаар 24', fn () => assert_same(24, list_photos(temp_store(), ['per_page' => '500'])['per_page']));
test('list: per_page буруу → 6', fn () => assert_same(6, list_photos(temp_store(), ['per_page' => 'all'])['per_page']));
test('list: q-ээр хайна', fn () => assert_same([3], array_column(list_photos(temp_store(), ['q' => 'говь'])['items'], 'id')));
test('list: ангиллаар', fn () => assert_same(2, list_photos(temp_store(), ['category' => 'city'])['total']));
test('list: sort=likes', fn () => assert_same(3, list_photos(temp_store(), ['sort' => 'likes'])['items'][0]['id']));
test('list: хэт их хуудас → сүүлийнх', fn () => assert_same(2, list_photos(temp_store(), ['page' => '50'])['page']));
test('list: цэвэрлэсэн шүүлтүүрийг буцаана', fn () => assert_same(
    ['q' => 'нуур', 'category' => 'all', 'sort' => 'id'],
    list_photos(temp_store(), ['q' => '  нуур  '])['filters'],
));
test('list: массив оролт (q[]=x) алдаагүй', fn () => assert_same(9, list_photos(temp_store(), ['q' => ['x'], 'page' => ['2']])['total']));
test('list: файл байхгүй бол seed-ээс үүснэ', function () {
    $file = sys_get_temp_dir() . '/lab14_missing_' . uniqid() . '.json';
    $GLOBALS['__temp_files'][] = $file;
    assert_same(9, list_photos($file, [])['total']);
    assert_true(is_file($file));
});

// ---------- like_photo — 9 ----------
test('like: +1 шинэ тоог буцаана', fn () => assert_same(['id' => 1, 'likes' => 13], like_photo(temp_store(), 1)));
test('like: файлд хадгалагдана', function () {
    $file = temp_store();
    like_photo($file, 3);
    assert_same(16, read_json_file($file)[2]['likes']);
});
test('like: -1 (буцаах)', fn () => assert_same(11, like_photo(temp_store(), 1, -1)['likes']));
test('like: 0-ээс доош орохгүй', function () {
    $file = temp_store();
    for ($i = 0; $i < 10; $i++) {
        like_photo($file, 6, -1);
    }
    assert_same(0, like_photo($file, 6, -1)['likes']);
});
test('like: байхгүй id → null, файл өөрчлөгдөхгүй', function () {
    $file = temp_store();
    $before = file_get_contents($file);
    assert_same(null, like_photo($file, 999));
    assert_same($before, file_get_contents($file));
});
test('like: бусад зурагт нөлөөлөхгүй', function () {
    $file = temp_store();
    like_photo($file, 1);
    assert_same([9, 15], [read_json_file($file)[1]['likes'], read_json_file($file)[2]['likes']]);
});
test('like: файл зөв JSON, монгол үсэг escape-гүй хадгалагдана', function () {
    $file = temp_store();
    like_photo($file, 2);
    assert_contains('"title": "Алтайн оргилууд"', file_get_contents($file));
    assert_same(9, count(read_json_file($file)));
});
test('like: дараалсан 50 like яг 50 нэмэгдэнэ', function () {
    $file = temp_store();
    for ($i = 0; $i < 50; $i++) {
        like_photo($file, 7);
    }
    assert_same(61, read_json_file($file)[6]['likes']);
});
test('like: lock=false үед ч ганц процесст зөв ажиллана', fn () => assert_same(10, like_photo(temp_store(), 2, 1, false)['likes']));

// ---------- create_photo — 11 ----------
test('create: зөв → ok, id = max + 1', fn () => assert_same([true, 10], [create_photo(temp_store(), new_photo())['ok'], create_photo(temp_store(), new_photo())['photo']['id']]));
test('create: likes 0-ээс эхэлнэ', fn () => assert_same(0, create_photo(temp_store(), new_photo())['photo']['likes']));
test('create: src нь зөвшөөрөгдсөн зургаас', fn () => assert_same('images/square.svg', create_photo(temp_store(), new_photo())['photo']['src']));
test('create: created_at ISO 8601', fn () => assert_same('2026-12-03T10:00:00+08:00', create_photo(temp_store(), new_photo(), '2026-12-03T10:00:00+08:00')['photo']['created_at']));
test('create: файлд хадгалагдаж list-ийн нийт 10 болно', function () {
    $file = temp_store();
    create_photo($file, new_photo());
    assert_same(10, list_photos($file, [])['total']);
});
test('create: алдаатай → errors, файл өөрчлөгдөхгүй', function () {
    $file = temp_store();
    $before = file_get_contents($file);
    $r = create_photo($file, new_photo(['title' => '']));
    assert_same([false, ['title']], [$r['ok'], array_keys($r['errors'])]);
    assert_same($before, file_get_contents($file));
});
test('create: дараалсан хоёр нэмэлт өөр id авна', function () {
    $file = temp_store();
    assert_same([10, 11], [create_photo($file, new_photo())['photo']['id'], create_photo($file, new_photo())['photo']['id']]);
});
test('create: trim хийсэн утга хадгалагдана', fn () => assert_same('Хархорин', create_photo(temp_store(), new_photo(['title' => '  Хархорин  ']))['photo']['title']));
test('create: sort=new үед эхэнд гарна', function () {
    $file = temp_store();
    create_photo($file, new_photo());
    assert_same(10, list_photos($file, ['sort' => 'new'])['items'][0]['id']);
});
test('create: HTML-тэй гарчиг байгаагаар хадгалагдана (гаргахдаа escape)', fn () => assert_same('<b>Хот</b>', create_photo(temp_store(), new_photo(['title' => '<b>Хот</b>']))['photo']['title']));
test('create: alt нь тайлбар эсвэл зургийн нэр', function () {
    assert_same('Талбай', create_photo(temp_store(), new_photo())['photo']['alt']);
    assert_same('Эртний нийслэл', create_photo(temp_store(), new_photo(['description' => 'Эртний нийслэл']))['photo']['alt']);
});

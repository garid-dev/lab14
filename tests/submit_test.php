<?php
// Даалгавар 2: validate_submission ба submit.php (sticky form, PRG, XSS) — 33 тест.
declare(strict_types=1);

require_once __DIR__ . '/../src/submit_page.php';

const XSS_TITLE = '<script>alert("x")</script>';
const XSS_ATTR = '"><img src=x onerror=alert(1)>';

function valid_input(array $override = []): array
{
    return $override + [
        'title' => 'Хархорин',
        'place' => 'Өвөрхангай',
        'category' => 'city',
        'image' => 'square',
        'description' => '',
    ];
}

$check = fn (array $override) => validate_submission(valid_input($override));

// ---------- validate_submission — 20 ----------
test('зөв оролт → ok, алдаагүй', function () {
    $r = validate_submission(valid_input());
    assert_same([true, []], [$r['ok'], $r['errors']]);
});
test('data нь trim хийгдсэн', fn () => assert_same('Хархорин', $check(['title' => "  Хархорин \t"])['data']['title']));
test('гарчиг хоосон → алдаа', fn () => assert_same('Гарчиг оруулна уу.', $check(['title' => '   '])['errors']['title']));
test('гарчиг 1 тэмдэгт → хэт богино', fn () => assert_contains('дор хаяж 2', $check(['title' => 'А'])['errors']['title']));
test('гарчиг 61 тэмдэгт → хэт урт', fn () => assert_contains('60', $check(['title' => str_repeat('а', 61)])['errors']['title']));
test('гарчиг 60 кирилл тэмдэгт (120 байт) → зөв', fn () => assert_true($check(['title' => str_repeat('ө', 60)])['ok']));
test('байршил хоосон → алдаа', fn () => assert_same('Байршил оруулна уу.', $check(['place' => ''])['errors']['place']));
test('байршил 41 тэмдэгт → хэт урт', fn () => assert_contains('40', $check(['place' => str_repeat('б', 41)])['errors']['place']));
test('ангилал жагсаалтад байхгүй → алдаа', fn () => assert_true(isset($check(['category' => 'space'])['errors']['category'])));
test('ангилал сонгоогүй → алдаа', fn () => assert_true(isset($check(['category' => ''])['errors']['category'])));
test('зураг: зам дамжуулах "../config" → алдаа', fn () => assert_true(isset($check(['image' => '../config'])['errors']['image'])));
test('зураг сонгоогүй → алдаа', fn () => assert_true(isset(validate_submission(array_diff_key(valid_input(), ['image' => 1]))['errors']['image'])));
test('тайлбар хоосон байж болно', fn () => assert_true($check(['description' => ''])['ok']));
test('тайлбар 301 тэмдэгт → хэт урт', fn () => assert_true(isset($check(['description' => str_repeat('я', 301)])['errors']['description'])));
test('тайлбар мөр шилжилтээ хадгална', fn () => assert_same("Нэг\nХоёр", $check(['description' => "Нэг\r\nХоёр"])['data']['description']));
test('олон алдаа зэрэг буцна', fn () => assert_same(4, count(validate_submission([])['errors'])));
test('массив оролт (title[]=x) алдаа шидэхгүй, "хоосон" гэж үзнэ', fn () => assert_same('Гарчиг оруулна уу.', $check(['title' => ['x']])['errors']['title']));
test('HTML-тэй гарчиг хадгалахад өөрчлөгдөхгүй (escape нь гаргах үед)', fn () => assert_same(XSS_TITLE, $check(['title' => XSS_TITLE])['data']['title']));
test('илүү талбар (is_admin) data-д орохгүй', fn () => assert_same(['title', 'place', 'category', 'image', 'description'], array_keys($check(['is_admin' => '1'])['data'])));
test('алдаанууд маягтын дарааллаар', fn () => assert_same(['title', 'place', 'category', 'image'], array_keys(validate_submission([])['errors'])));

// ---------- submit.php (submit_handle) — 13 ----------
test('GET → 200, хоосон маягт', function () {
    $r = submit_handle('GET', [], [], temp_store());
    assert_same(200, $r['status']);
    assert_contains('<form class="form" method="post" action="submit.php"', $r['html']);
    assert_contains('name="title" type="text" maxlength="60" required autocomplete="off" value=""', $r['html']);
});
test('POST алдаатай → 422, бичсэн утга хадгалагдана (sticky)', function () {
    $r = submit_handle('POST', valid_input(['place' => '']), [], temp_store());
    assert_same(422, $r['status']);
    assert_contains('value="Хархорин"', $r['html']);
});
test('sticky: XSS payload value="" дотор escape хийгдэнэ', function () {
    $html = submit_handle('POST', valid_input(['title' => XSS_ATTR, 'place' => '']), [], temp_store())['html'];
    assert_contains('value="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;"', $html);
    assert_not_contains('<img src=x', $html);
});
test('sticky: textarea доторх </textarea><script> escape хийгдэнэ', function () {
    $html = submit_handle('POST', valid_input(['description' => '</textarea><script>alert(1)</script>', 'title' => '']), [], temp_store())['html'];
    assert_contains('&lt;/textarea&gt;&lt;script&gt;', $html);
    assert_not_contains('<script>alert', $html);
});
test('sticky: сонгосон ангилал selected хэвээр', function () {
    $html = submit_handle('POST', valid_input(['category' => 'night', 'title' => '']), [], temp_store())['html'];
    assert_contains('<option value="night" selected>', $html);
});
test('алдааны мессеж + aria-invalid + aria-describedby', function () {
    $html = submit_handle('POST', valid_input(['place' => '']), [], temp_store())['html'];
    assert_contains('aria-invalid="true" aria-describedby="place-error"', $html);
    assert_contains('<p class="field__error" id="place-error">Байршил оруулна уу.</p>', $html);
});
test('алдааны хураангуй талбар руу холбоостой, role=alert', function () {
    $html = submit_handle('POST', [], [], temp_store())['html'];
    assert_contains('id="error-summary" role="alert"', $html);
    assert_contains('<a href="#title">', $html);
    assert_contains('Маягтад 4 алдаа байна', $html);
});
test('алдаатай POST файлд юу ч бичихгүй', function () {
    $file = temp_store();
    $before = file_get_contents($file);
    submit_handle('POST', [], [], $file);
    assert_same($before, file_get_contents($file));
});
test('PRG: зөв POST → 303 + Location: submit.php?created=10', function () {
    $r = submit_handle('POST', valid_input(), [], temp_store());
    assert_same([303, 'submit.php?created=10', ''], [$r['status'], $r['headers']['Location'], $r['html']]);
});
test('PRG: redirect-ийн дараах GET амжилтын мэдэгдэл, гарчиг escape-тэй', function () {
    $file = temp_store();
    submit_handle('POST', valid_input(['title' => XSS_TITLE]), [], $file);
    $html = submit_handle('GET', [], ['created' => '10'], $file)['html'];
    assert_contains('Амжилттай нэмэгдлээ', $html);
    assert_contains('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', $html);
    assert_not_contains(XSS_TITLE, $html);
});
test('PRG: амжилтын хуудсыг refresh хийхэд дахин нэмэгдэхгүй', function () {
    $file = temp_store();
    submit_handle('POST', valid_input(), [], $file);
    submit_handle('GET', [], ['created' => '10'], $file);
    submit_handle('GET', [], ['created' => '10'], $file);
    assert_same(10, count(read_json_file($file)));
});
test('GET ?created= байхгүй id эсвэл "abc" → мэдэгдэлгүй', function () {
    $file = temp_store();
    assert_not_contains('Амжилттай', submit_handle('GET', [], ['created' => '999'], $file)['html']);
    assert_not_contains('Амжилттай', submit_handle('GET', [], ['created' => '<b>abc'], $file)['html']);
});
test('PUT → 405 + Allow: GET, POST', function () {
    $r = submit_handle('PUT', [], [], temp_store());
    assert_same([405, 'GET, POST'], [$r['status'], $r['headers']['Allow']]);
});

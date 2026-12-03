<?php
// Даалгавар 2: submit.php-ийн логик. Sticky form, PRG (Post/Redirect/Get), XSS хамгаалалт.
// submit_handle() нь header/echo хийхгүй [status, headers, html] буцаадаг тул тестлэгдэнэ.
declare(strict_types=1);

require_once __DIR__ . '/store.php';

const FORM_FIELDS = [
    'title' => 'Гарчиг',
    'place' => 'Байршил',
    'category' => 'Ангилал',
    'image' => 'Зураг',
    'description' => 'Тайлбар (заавал биш)',
];

/**
 * @param array $post  $_POST
 * @param array $get   $_GET
 * @return array{status: int, headers: array<string, string>, html: string}
 */
function submit_handle(string $method, array $post, array $get, string $file): array
{
    $method = strtoupper($method);
    $headers = ['Content-Type' => 'text/html; charset=utf-8', 'X-Content-Type-Options' => 'nosniff'];

    if ($method === 'POST') {
        $result = create_photo($file, $post);
        if ($result['ok']) {
            // PRG: амжилттай POST-ийн дараа 303 → GET. Refresh дарахад дахин илгээгдэхгүй.
            return [
                'status' => 303,
                'headers' => $headers + ['Location' => 'submit.php?created=' . $result['photo']['id']],
                'html' => '',
            ];
        }
        // Алдаатай: 422 + хэрэглэгчийн бичсэнийг хадгалсан (sticky) маягт.
        return [
            'status' => 422,
            'headers' => $headers,
            'html' => render_submit_page($result['data'], $result['errors'], null),
        ];
    }

    if ($method === 'GET' || $method === 'HEAD') {
        $created = null;
        $id = input_int($get, 'created', 0, 0);
        if ($id > 0) {
            $created = find_photo($file, $id);
        }
        return ['status' => 200, 'headers' => $headers, 'html' => render_submit_page([], [], $created)];
    }

    return [
        'status' => 405,
        'headers' => $headers + ['Allow' => 'GET, POST'],
        'html' => '<!DOCTYPE html><title>405</title><p>Зөвхөн GET ба POST.</p>',
    ];
}

/** Хэрэглэгчийн текст БҮХ газар e()-ээр гарна: value="", <textarea>, мессеж, гарчиг. */
function render_submit_page(array $values, array $errors, ?array $created): string
{
    $v = fn (string $key) => e($values[$key] ?? '');
    $invalid = fn (string $key) => isset($errors[$key])
        ? ' aria-invalid="true" aria-describedby="' . $key . '-error"'
        : '';
    $error = fn (string $key) => isset($errors[$key])
        ? '<p class="field__error" id="' . $key . '-error">' . e($errors[$key]) . '</p>'
        : '';
    $options = function (array $choices, string $selected, string $placeholder): string {
        $html = '<option value="">' . e($placeholder) . '</option>';
        foreach ($choices as $value => $label) {
            $sel = $value === $selected ? ' selected' : '';
            $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
        }
        return $html;
    };

    $summary = '';
    if ($errors !== []) {
        $items = '';
        foreach ($errors as $field => $message) {
            $items .= '<li><a href="#' . e($field) . '">' . e(FORM_FIELDS[$field] ?? $field) . ': ' . e($message) . '</a></li>';
        }
        $summary = '<div class="alert alert--error" id="error-summary" role="alert" tabindex="-1">'
            . '<h2>Маягтад ' . count($errors) . ' алдаа байна</h2><ul>' . $items . '</ul></div>';
    }

    $success = '';
    if ($created !== null) {
        $success = '<div class="alert alert--success" role="status">'
            . '<h2>Амжилттай нэмэгдлээ</h2>'
            . '<p>“' . e($created['title']) . '” (' . e($created['place']) . ') галерейд орлоо. '
            . '<a href="index.html">Галерей руу буцах</a></p></div>';
    }

    $category = (string) ($values['category'] ?? '');
    $image = (string) ($values['image'] ?? '');
    $titleMax = TITLE_MAX;
    $placeMax = PLACE_MAX;
    $descMax = DESCRIPTION_MAX;

    return <<<HTML
<!DOCTYPE html>
<html lang="mn">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Галерейд шинэ зураг нэмэх маягт (PHP, JavaScript-гүй ажиллана).">
  <meta http-equiv="Content-Security-Policy" content="default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'">
  <title>Зураг нэмэх — Монголын өнгө</title>
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <a class="skip-link" href="#main">Үндсэн агуулга руу шилжих</a>
  <header class="site-header">
    <div class="container site-header__inner">
      <div>
        <p class="eyebrow">Лаб 14 · PHP</p>
        <h1>Зураг нэмэх</h1>
      </div>
      <a class="header-link" href="index.html">← Галерей</a>
    </div>
  </header>
  <main id="main" class="container narrow" tabindex="-1">
    {$success}
    {$summary}
    <form class="form" method="post" action="submit.php" novalidate>
      <div class="field">
        <label for="title">Гарчиг</label>
        <input id="title" name="title" type="text" maxlength="{$titleMax}" required autocomplete="off" value="{$v('title')}"{$invalid('title')}>
        {$error('title')}
      </div>
      <div class="field">
        <label for="place">Байршил</label>
        <input id="place" name="place" type="text" maxlength="{$placeMax}" required value="{$v('place')}"{$invalid('place')}>
        {$error('place')}
      </div>
      <div class="field">
        <label for="category">Ангилал</label>
        <select id="category" name="category" required{$invalid('category')}>{$options(CATEGORIES, $category, '— Сонгох —')}</select>
        {$error('category')}
      </div>
      <div class="field">
        <label for="image">Зураг</label>
        <select id="image" name="image" required{$invalid('image')}>{$options(IMAGES, $image, '— Сонгох —')}</select>
        {$error('image')}
      </div>
      <div class="field">
        <label for="description">Тайлбар (заавал биш)</label>
        <textarea id="description" name="description" rows="4" maxlength="{$descMax}"{$invalid('description')}>{$v('description')}</textarea>
        {$error('description')}
      </div>
      <button class="button" type="submit">Нэмэх</button>
    </form>
  </main>
  <script src="js/submit-focus.js" defer></script>
</body>
</html>
HTML;
}

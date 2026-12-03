<?php
// Даалгавар 2: маягтын шалгалт. Цэвэр функц — submit.php ба API хоёулаа ашиглана.
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

const CATEGORIES = [
    'nature' => 'Байгаль',
    'city' => 'Хот',
    'night' => 'Шөнө',
];

/** Зөвхөн эдгээр зургийг сонгож болно (зам дамжуулах, гадны URL-аас сэргийлнэ). */
const IMAGES = [
    'khuvsgul' => 'Нуур ба уулс',
    'altai' => 'Цастай уулс',
    'gobi' => 'Элсэн манхан',
    'square' => 'Талбай',
    'zaisan' => 'Толгой дээрх хөшөө',
    'street' => 'Шөнийн гудамж',
    'milkyway' => 'Одтой тэнгэр',
    'terelj' => 'Хад ба нарс',
    'lights' => 'Хотын гэрэл',
];

const TITLE_MIN = 2;
const TITLE_MAX = 60;
const PLACE_MIN = 2;
const PLACE_MAX = 40;
const DESCRIPTION_MAX = 300;

/**
 * Хэрэглэгчийн оролтыг шалгана.
 * HTML-ийг ХАДГАЛАХ үед устгадаггүй: өгөгдлийг байгаагаар нь хадгалж,
 * ГАРГАХ үед e()-ээр escape хийнэ (XSS-ийн зөв хамгаалалт).
 *
 * @return array{ok: bool, data: array<string, string>, errors: array<string, string>}
 */
function validate_submission(array $input): array
{
    // Илүү урт утгыг таслахгүйгээр "хэт урт" гэж мэдэгдэхийн тулд хязгаараас 1-ээр их уншина.
    $data = [
        'title' => input_string($input, 'title', TITLE_MAX + 1),
        'place' => input_string($input, 'place', PLACE_MAX + 1),
        'category' => input_string($input, 'category', 20),
        'image' => input_string($input, 'image', 20),
        'description' => input_string($input, 'description', DESCRIPTION_MAX + 1, '', true),
    ];
    $errors = [];

    $titleLength = mb_strlen($data['title']);
    if ($titleLength === 0) {
        $errors['title'] = 'Гарчиг оруулна уу.';
    } elseif ($titleLength < TITLE_MIN) {
        $errors['title'] = 'Гарчиг дор хаяж ' . TITLE_MIN . ' тэмдэгт байна.';
    } elseif ($titleLength > TITLE_MAX) {
        $errors['title'] = 'Гарчиг ' . TITLE_MAX . ' тэмдэгтээс ихгүй байна.';
    }

    $placeLength = mb_strlen($data['place']);
    if ($placeLength === 0) {
        $errors['place'] = 'Байршил оруулна уу.';
    } elseif ($placeLength < PLACE_MIN) {
        $errors['place'] = 'Байршил дор хаяж ' . PLACE_MIN . ' тэмдэгт байна.';
    } elseif ($placeLength > PLACE_MAX) {
        $errors['place'] = 'Байршил ' . PLACE_MAX . ' тэмдэгтээс ихгүй байна.';
    }

    if (!array_key_exists($data['category'], CATEGORIES)) {
        $errors['category'] = 'Ангиллаа сонгоно уу.';
    }

    if (!array_key_exists($data['image'], IMAGES)) {
        $errors['image'] = 'Жагсаалтаас зураг сонгоно уу.';
    }

    if (mb_strlen($data['description']) > DESCRIPTION_MAX) {
        $errors['description'] = 'Тайлбар ' . DESCRIPTION_MAX . ' тэмдэгтээс ихгүй байна.';
    }

    return ['ok' => $errors === [], 'data' => $data, 'errors' => $errors];
}

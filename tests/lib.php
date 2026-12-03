<?php
// Хамааралгүй жижиг тестийн сан (PHPUnit шаардлагагүй).
declare(strict_types=1);

final class TestFailure extends Exception
{
}

$GLOBALS['__tests'] = [];
$GLOBALS['__temp_files'] = [];

function test(string $name, callable $fn): void
{
    $GLOBALS['__tests'][] = [$name, $fn];
}

function export(mixed $value): string
{
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return $json === false ? var_export($value, true) : $json;
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailure(trim("$message хүлээсэн " . export($expected) . ', гарсан ' . export($actual)));
    }
}

function assert_true(bool $condition, string $message = 'нөхцөл худал'): void
{
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new TestFailure(trim("$message " . export($needle) . ' олдсонгүй'));
    }
}

function assert_not_contains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        throw new TestFailure(trim("$message " . export($needle) . ' байх ёсгүй'));
    }
}

/** Seed-ийн хуулбартай түр файл. Тест бүр өөрийн өгөгдөлтэй тул бие биедээ нөлөөлөхгүй. */
function temp_store(): string
{
    $file = tempnam(sys_get_temp_dir(), 'lab14_');
    copy(__DIR__ . '/../data/photos.seed.json', $file);
    $GLOBALS['__temp_files'][] = $file;
    return $file;
}

function read_json_file(string $file): array
{
    return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
}

/** Бүртгэсэн тестүүдийг ажиллуулж, тоо нь даалгаварт заасантай таарч байгааг шалгана. */
function run_suite(string $title, int $expected, bool $verbose): bool
{
    $tests = $GLOBALS['__tests'];
    $GLOBALS['__tests'] = [];
    $passed = 0;
    $lines = [];
    foreach ($tests as $i => [$name, $fn]) {
        $number = str_pad((string) ($i + 1), 2, ' ', STR_PAD_LEFT);
        try {
            $fn();
            $passed++;
            if ($verbose) {
                $lines[] = "   ✔ $number. $name";
            }
        } catch (Throwable $error) {
            $kind = $error instanceof TestFailure ? '' : get_class($error) . ': ';
            $lines[] = "   ✘ $number. $name — $kind{$error->getMessage()}";
        }
    }
    foreach ($GLOBALS['__temp_files'] as $file) {
        @unlink($file);
    }
    $GLOBALS['__temp_files'] = [];

    $total = count($tests);
    $countOk = $total === $expected;
    $ok = $passed === $total && $countOk;
    printf("%s %s: %d/%d%s\n", $ok ? '✔' : '✘', $title, $passed, $total, $countOk ? '' : " (даалгаварт $expected тест)");
    foreach ($lines as $line) {
        echo $line, "\n";
    }
    return $ok;
}

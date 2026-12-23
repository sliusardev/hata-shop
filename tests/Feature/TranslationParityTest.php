<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * @return array<string, mixed>
 */
function shopLines(string $locale): array
{
    $lines = [];

    foreach (File::files(dirname(__DIR__, 2)."/resources/lang/{$locale}") as $file) {
        $lines += Arr::dot(require $file->getPathname(), $file->getFilenameWithoutExtension().'.');
    }

    ksort($lines);

    return $lines;
}

it('has every line in the other languages with the same placeholders', function (string $locale, ?string $only) {
    $placeholders = fn (string $line): array => collect(preg_match_all('/:[a-z_]+/', $line, $found) ? $found[0] : [])->unique()->sort()->values()->all();
    $en = array_filter(shopLines('en'), fn (string $key): bool => $only === null || preg_match($only, $key) === 1, ARRAY_FILTER_USE_KEY);
    $other = shopLines($locale);

    expect(array_keys($other))->toBe(array_keys($en))
        ->and(array_filter($other, fn (mixed $line): bool => ! is_string($line) || trim($line) === ''))->toBe([])
        ->and(array_map($placeholders, $other))->toBe(array_map($placeholders, $en));
})->with([
    'uk' => ['uk', null],
    // what a visitor reads
    'ru' => ['ru', '/^shop\.|^resources\.[a-z-]+\.(label|plural)$/'],
]);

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

it('has every line in Ukrainian with the same placeholders', function () {
    $placeholders = fn (string $line): array => collect(preg_match_all('/:[a-z_]+/', $line, $found) ? $found[0] : [])->unique()->sort()->values()->all();
    $en = shopLines('en');
    $uk = shopLines('uk');

    expect(array_keys($uk))->toBe(array_keys($en))
        ->and(array_filter($uk, fn (mixed $line): bool => ! is_string($line) || trim($line) === ''))->toBe([])
        ->and(array_map($placeholders, $uk))->toBe(array_map($placeholders, $en));
});

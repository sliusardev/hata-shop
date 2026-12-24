<?php

use HataShop\Support\Phone;

it('writes a phone one way', function (string $typed, ?string $stored) {
    expect(Phone::normalize($typed))->toBe($stored);
})->with([
    ['067 123-45-67', '+380671234567'],
    ['(067) 1234567', '+380671234567'],
    ['80671234567', '+380671234567'],
    ['380671234567', '+380671234567'],
    [' +380 67 123 45 67 ', '+380671234567'],
    ['+48 601 234 567', '+48601234567'],
    ['+38067123456', null],
    ['671234567', null],
    ['+0671234567', null],
    ['+1234567890123456', null],
    ['call me', null],
    ["0671234567\n0", null],
    ['', null],
]);

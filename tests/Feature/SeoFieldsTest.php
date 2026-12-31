<?php

use Hata\Support\Seo\SiteName;

beforeEach(fn () => useLanguages('en', 'uk'));

function headOf(string $html): array
{
    preg_match('~<title>(.*?)</title>~s', $html, $title);
    preg_match('~<meta name="description" content="(.*?)"~s', $html, $description);
    preg_match('~<meta property="og:title" content="(.*?)"~s', $html, $og);

    return [html_entity_decode($title[1] ?? ''), html_entity_decode($description[1] ?? ''), html_entity_decode($og[1] ?? '')];
}

it('gives search engines the words written for them, else the record\'s own', function (string $kind) {
    $food = category('Food', attributes: ['description' => 'All food']);
    $record = $kind === 'product' ? product('Flakes', $food, ['summary' => 'Oat flakes']) : $food;
    [$name, $text] = $kind === 'product' ? ['Flakes', 'Oat flakes'] : ['Food', 'All food'];

    expect(headOf($this->get($record->publicUrl())->assertOk()->getContent()))->toBe([$name.' - '.SiteName::for('en'), $text, $name]);

    $key = $kind === 'product' ? 'shop-products' : 'shop-categories';
    $data = $kind === 'product'
        ? ['title' => 'Flakes', 'category_id' => $food->id, 'summary' => 'Oat flakes', 'variants' => [variantRow()]]
        : ['title' => 'Food', 'description' => 'All food'];
    saveShopRecord($key, [...$data, 'seo_title' => 'Buy it here', 'seo_description' => 'No preservatives.'], $record->fresh());

    expect(headOf($this->get($record->fresh()->publicUrl())->assertOk()->getContent()))
        ->toBe(['Buy it here - '.SiteName::for('en'), 'No preservatives.', 'Buy it here']);
})->with(['product', 'category']);

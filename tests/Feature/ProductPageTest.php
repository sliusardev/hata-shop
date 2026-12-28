<?php

use Hata\Hata;
use Hata\Models\Media;
use Hata\Support\Settings\SiteSettings;
use HataShop\Models\Product;
use HataShop\Shop;
use HataShop\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => useLanguages('en', 'uk'));

/**
 * The page's `Product` block of structured data.
 *
 * @return array<string, mixed>
 */
function productSchema(TestResponse $response): array
{
    preg_match('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', (string) $response->getContent(), $found);

    return collect(json_decode($found[1] ?? '{}', true)['@graph'] ?? [])->firstWhere('@type', 'Product') ?? [];
}

function flakes(): Product
{
    return product('Flakes', category('Food'), ['summary' => 'Oat flakes'], [
        ['units' => 10, 'price' => '120.50', 'sku' => 'F-10'],
        ['units' => 25, 'price' => '280', 'old_price' => '301.25'],
        ['units' => 50, 'price' => '500', 'is_active' => false],
    ]);
}

it('selects a variant by the address and keeps the canonical clean', function () {
    $flakes = flakes();
    [$small, $large] = $flakes->variants->all();

    $response = $this->get($flakes->publicUrl()."?variant={$large->id}")->assertOk()->assertViewIs('hata-shop::site.product')
        ->assertSee('Box of 10 packs')->assertSee('Box of 25 packs')->assertDontSee('Box of 50 packs')
        ->assertSee('301.25')
        ->assertSee('<link rel="canonical" href="'.$flakes->publicUrl().'"', false);

    expect($response->viewData('variant')->id)->toBe($large->id)
        ->and($response->viewData('variants')->modelKeys())->toBe([$small->id, $large->id]);
});

it('opens with the default variant for a wrong ?variant=', function (Closure $query) {
    $flakes = flakes();
    $other = product('Other', $flakes->category, variants: [['price' => '1']]);

    $response = $this->get($flakes->publicUrl().$query($flakes, $other))->assertOk();
    expect($response->viewData('variant')->id)->toBe($flakes->variants[0]->id);
})->with([
    'none' => [fn () => ''],
    'another product\'s' => [fn (Product $flakes, Product $other) => '?variant='.$other->variants[0]->id],
    'an inactive one' => [fn (Product $flakes) => '?variant='.$flakes->variants[2]->id],
    'a word' => [fn () => '?variant=abc'],
    'an id with a tail' => [fn (Product $flakes) => '?variant='.$flakes->variants[1]->id.'abc'],
    'an array' => [fn () => '?variant[]=1'],
    'a huge number' => [fn () => '?variant=99999999999999999999999'],
]);

it('says a product without an active variant is not available', function () {
    $gone = product('Gone', category('Food'), variants: [['price' => '77', 'is_active' => false]]);

    $response = $this->get($gone->publicUrl())->assertOk()->assertSee('Not available')->assertDontSee(Money::fromDecimal('77')->format());
    expect($response->viewData('variant'))->toBeNull()
        ->and(productSchema($response))->toMatchArray(['name' => 'Gone'])->not->toHaveKey('offers');
});

it('shows the price of an active variant as the unavailable test looks for it', function () {
    $here = product('Here', category('Food'), variants: [['price' => '77']]);

    $this->get($here->publicUrl())->assertOk()->assertSee(Money::fromDecimal('77')->format());
});

it('describes the product to search engines', function () {
    $flakes = flakes();
    [$small, $large] = $flakes->variants->all();

    expect(productSchema($this->get($flakes->publicUrl())))->toBe([
        '@type' => 'Product',
        'name' => 'Flakes',
        'description' => 'Oat flakes',
        'url' => $flakes->publicUrl(),
        'offers' => [
            ['@type' => 'Offer', 'name' => 'Box of 10 packs', 'sku' => 'F-10', 'price' => '120.50', 'priceCurrency' => 'UAH', 'availability' => 'https://schema.org/InStock', 'url' => $flakes->publicUrl()."?variant={$small->id}"],
            ['@type' => 'Offer', 'name' => 'Box of 25 packs', 'price' => '280.00', 'priceCurrency' => 'UAH', 'availability' => 'https://schema.org/InStock', 'url' => $flakes->publicUrl()."?variant={$large->id}"],
        ],
    ]);
});

it('claims no description or picture of the site\'s as the product\'s', function () {
    config(['hata.seo.description' => ['en' => 'About the whole site'], 'hata.seo.image' => Media::factory()->create()->id]);
    $plain = product('Plain', category('Food'), variants: [['price' => '5']]);

    expect(productSchema($this->get($plain->publicUrl())->assertOk()))->not->toHaveKeys(['description', 'image'])->toHaveKey('offers');
});

it('cleans the sections and reads all their pictures at once', function () {
    [$first, $second] = Media::factory()->count(2)->create()->all();
    $flakes = flakes();
    $flakes->forceFill(['sections' => [
        ['title' => 'Composition', 'text' => '<p>Oats</p><script>alert(1)</script><img src="x" data-media-id="'.$first->id.'" onerror="alert(2)">'],
        ['title' => 'Storage', 'text' => '<p>Dry</p><img src="x" data-media-id="'.$second->id.'">'],
        ['title' => 'Empty', 'text' => null],
        'garbage',
        ['title' => ['garbage'], 'text' => '<p>Loose</p>'],
    ]])->save();

    DB::enableQueryLog();
    $response = $this->get($flakes->publicUrl())->assertOk()
        ->assertSee('Composition')->assertSee('<p>Oats</p>', false)
        ->assertSee($first->url())->assertSee($second->url())
        ->assertDontSee('alert(1)', false)->assertDontSee('onerror', false);

    expect(collect($response->viewData('sections'))->pluck('title')->all())->toBe(['Composition', 'Storage', ''])
        ->and(collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/from ["`]media["`]/', $query['query']) === 1))->toHaveCount(1);
});

it('lets a theme draw the product', function () {
    $folder = config('hata.themes.path').'/plain';
    File::ensureDirectoryExists("{$folder}/resources/shop-products");
    File::put("{$folder}/theme.php", "<?php\n\nreturn ['name' => 'Plain'];\n");
    File::put("{$folder}/resources/shop-products/show.blade.php", 'theme: {{ $record->title }}, {{ $variant->name() }}');
    app(SiteSettings::class)->put(['theme' => 'plain']);

    $response = $this->get(flakes()->publicUrl())->assertOk();
    File::deleteDirectory($folder);
    $response->assertSee('theme: Flakes, Box of 10 packs');
});

it('publishes its stylesheet with Hata\'s assets', function () {
    $this->artisan('vendor:publish', ['--tag' => 'hata-assets', '--force' => true])->assertSuccessful();

    expect(File::exists(public_path('vendor/hata-shop/shop.css')))->toBeTrue();
    $this->get(flakes()->publicUrl())->assertSee('vendor/hata-shop/shop.css?v=', false);
});

it('offers to buy what is sold, by the entrances that are on', function () {
    $flakes = flakes();
    $id = $flakes->variants[0]->id;
    $page = fn () => $this->get($flakes->publicUrl())->assertOk();

    $page()->assertSee("data-shop-add=\"{$id}\"", false)->assertSee("data-shop-buy=\"{$id}\"", false)->assertSee('data-shop-dialog', false)->assertSee('vendor/hata-shop/shop.js', false);

    Hata::features()->switch(['quick-order' => false]);
    $page()->assertSee('data-shop-add', false)->assertDontSee('data-shop-buy', false)->assertDontSee('data-shop-dialog', false);

    Hata::features()->switch(['cart' => false]);
    $page()->assertDontSee('data-shop-add', false)->assertDontSee('shop.js', false)->assertDontSee('data-shop-count', false);

    Hata::features()->switch(['cart' => true, 'quick-order' => true]);
    $flakes->variants()->update(['is_active' => false]);
    $page()->assertDontSee('data-shop-add', false)->assertDontSee('data-shop-dialog', false);
});

it('gives the script the addresses and the words of the page\'s language, once per language with a cart', function () {
    app()->setLocale('uk');
    preg_match('/data-hata-shop="([^"]+)"/', (string) Shop::scripts(), $found);
    $config = json_decode(html_entity_decode($found[1], ENT_QUOTES), true);

    expect($config['orders'])->toEndWith('/_shop/uk/orders')->and($config['text']['added'])->toBe('Додано в кошик');

    config(['hata-shop.cart_bases' => ['en' => 'cart']]);
    expect((string) Shop::scripts())->toBe('');
});

it('gives the phones instead of dead buttons in a language where nothing can be ordered', function () {
    config(['hata-shop.cart_bases' => ['uk' => 'koshyk'], 'hata-shop.phones' => '+380 44 000 00 00']);
    $flakes = flakes();

    $this->get($flakes->publicUrl())->assertOk()->assertDontSee('data-shop-buy', false)->assertDontSee('data-shop-dialog', false)
        ->assertDontSee('data-hata-shop', false)->assertSee('href="tel:+380440000000"', false);
});

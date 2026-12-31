<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Hata;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\PlaceOrder;
use HataShop\Cart\OrderRequest;
use HataShop\Models\Category;
use HataShop\Models\Characteristic;
use HataShop\Models\Order;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\BrowserTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
// a real browser, outside the default run: `vendor/bin/pest --testsuite=Browser`
pest()->extend(BrowserTestCase::class)->use(RefreshDatabase::class)->in('Browser');

/**
 * The site's content languages, the first one the default.
 */
function useLanguages(string ...$codes): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code): array => ['code' => $code, 'active' => true], array_values($codes)),
        'content_default_locale' => $codes[0],
    ]);
}

/**
 * A signed in user who may do everything with the shop's resources, or only what is named.
 *
 * @param  list<string>  $actions
 */
function shopUser(array $actions = ['view', 'create', 'edit', 'delete']): User
{
    $permissions = ['admin.access'];

    foreach (array_keys(app(Resources::class)->all()) as $key) {
        if (str_starts_with($key, 'shop-')) {
            array_push($permissions, ...array_map(fn (string $action): string => "{$key}.{$action}", $actions));
        }
    }

    $user = User::factory()->withPermissions($permissions)->create();
    test()->actingAs($user);

    return $user;
}

function shopResource(string $key): Resource
{
    return app(Resources::class)->get($key);
}

/**
 * Saves a record as its form does.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $children
 */
function saveShopRecord(string $key, array $data, ?Model $record = null, ?NewTranslation $translation = null, array $children = []): Model
{
    $user = auth()->user();

    return app(SaveRecord::class)->handle($user instanceof User ? $user : shopUser(), shopResource($key), $record, $data, children: $children, translation: $translation);
}

/**
 * A published category.
 *
 * @param  array<string, mixed>  $attributes
 */
function category(string $title, ?Category $parent = null, array $attributes = []): Category
{
    return Category::query()->create([
        'title' => $title,
        'parent_id' => $parent?->id,
        'locale' => $parent->locale ?? 'en',
        'status' => 'published',
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

/**
 * A published product of the category's language, with its variants.
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<array<string, mixed>>  $variants
 */
function product(string $title, Category $category, array $attributes = [], array $variants = []): Product
{
    $product = Product::query()->create([
        'title' => $title,
        'category_id' => $category->id,
        'locale' => $category->locale,
        'status' => 'published',
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);

    foreach ($variants as $position => $variant) {
        $product->variants()->create(['price' => '10', 'position' => $position, ...$variant]);
    }

    return $product;
}

/**
 * A row of the form's variants as the browser sends it.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function variantRow(array $values = []): array
{
    return ['id' => null, 'units' => '', 'label' => '', 'sku' => '', 'price' => '100', 'old_price' => '', 'is_active' => true, 'in_stock' => true, ...$values];
}

/**
 * A request of the shop's script from a page of the site.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, string>  $headers
 */
function ask(string $what, array $data, string $locale = 'en', array $headers = ['Sec-Fetch-Site' => 'same-origin']): TestResponse
{
    return test()->postJson("/_shop/{$locale}/{$what}", $data, $headers);
}

/**
 * An order as the checkout page sends it.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function orderForm(Variant $variant, int $quantity = 1, array $changes = []): array
{
    return [
        'key' => (string) Str::uuid(),
        'source' => 'cart',
        'items' => [['id' => $variant->id, 'qty' => $quantity]],
        'total' => $variant->price()->times($quantity)->toDecimal(),
        'name' => 'Ann Buyer',
        'phone' => '067 123-45-67',
        'email' => '',
        'delivery_method' => 'nova-poshta',
        'delivery' => ['city' => 'Kyiv', 'branch' => ''],
        'comment' => '',
        '_gotcha' => '',
        ...$changes,
    ];
}

/**
 * Puts a theme with these views in use.
 *
 * @param  array<string, string>  $views  name => Blade
 */
function useShopTheme(array $views): void
{
    $folder = config('hata.themes.path').'/plain';

    foreach (['theme.php' => "<?php\n\nreturn ['name' => 'Plain'];\n", ...$views] as $file => $code) {
        File::ensureDirectoryExists(dirname("{$folder}/{$file}"));
        File::put("{$folder}/{$file}", $code);
    }

    app(SiteSettings::class)->put(['theme' => 'plain']);
}

/**
 * An order as the checkout places it: two packs of crackers by Nova Poshta.
 *
 * @param  array<string, mixed>  $changes  `OrderRequest`'s arguments
 */
function placedOrder(array $changes = []): Order
{
    $variant = Variant::query()->first()
        ?? product('Crackers', category('Food'), variants: [['price' => '120', 'sku' => 'CR-1']])->variants()->firstOrFail();

    return app(PlaceOrder::class)->handle(new OrderRequest(...[
        'key' => (string) Str::uuid(),
        'source' => OrderRequest::CART,
        'locale' => 'en',
        'items' => [['id' => $variant->id, 'qty' => 2]],
        'seenTotal' => $variant->price()->times(2),
        'name' => 'Ann Buyer',
        'phone' => '+380671234567',
        'deliveryMethod' => 'nova-poshta',
        'delivery' => ['city' => 'Kyiv', 'branch' => '4'],
        'comment' => 'Call after six',
        ...$changes,
    ]));
}

/**
 * A signed-in buyer in a shop with accounts, as a browser is: the session is stored, and every later request of the
 * test carries its cookie, the ones without the "web" middleware too.
 *
 * @param  array<string, mixed>  $attributes
 */
function buyer(array $attributes = []): User
{
    Hata::features()->switch(['customer-accounts' => true]);
    $user = User::factory()->create(['name' => 'Vira Buyer', 'email' => 'vira@example.com', ...$attributes]);
    signIn($user);

    return $user;
}

function signIn(User $user): void
{
    $session = app('session')->driver();
    $session->setId(Str::random(40));
    $session->start();
    $session->put(auth()->guard('web')->getName(), $user->id);
    $session->save();
    app('auth')->forgetGuards();
    test()->withCredentials()->withCookie($session->getName(), $session->getId());
}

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

/**
 * The titles a page lists.
 *
 * @return list<string>
 */
function shownTitles(TestResponse $response, string $variable = 'records'): array
{
    $records = $response->viewData($variable);

    return collect($records instanceof LengthAwarePaginator ? $records->items() : $records)->pluck('title')->all();
}

/**
 * How many queries the page takes once it has been opened.
 */
function queriesOf(string $url): int
{
    test()->get($url)->assertOk();
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

/**
 * A characteristic of the shop.
 *
 * @param  array<string, string>  $name  by language
 * @param  array<array-key, string|null>  $options  a colour or null by the value's name in the default language
 * @param  array<string, mixed>  $attributes
 */
function characteristic(array $name, string $kind = 'choice', array $options = [], array $attributes = []): Characteristic
{
    $rows = [];

    foreach ($options as $value => $color) {
        $rows[] = ['key' => '', 'name' => [array_key_first($name) => (string) $value], 'color' => $color];
    }

    return Characteristic::query()->create(['name' => $name, 'kind' => $kind, 'options' => $rows, ...$attributes]);
}

/**
 * An order of 240 hryvnia paid online.
 *
 * @param  array<string, mixed>  $changes
 */
function onlineOrder(string $when = 'confirmation', array $changes = []): Order
{
    $key = 'online-'.PaymentGateway::query()->value('id');
    app(SiteSettings::class)->put(['shop_payment' => [$key]]);
    Shop::paymentMethods()->all();
    app(SiteSettings::class)->put(["shop_payment_{$key}_when" => $when]);

    return placedOrder(['paymentMethod' => $key, 'email' => 'ann@example.com', ...$changes]);
}

/**
 * The buyer pays on the test service's page.
 */
function pay(Order $order): void
{
    $payment = $order->payments()->latest('id')->firstOrFail();
    app(Cashier::class)->start($payment);
    test()->post(route('payments.test', $payment->attempts()->value('reference')), ['answer' => 'pay'])->assertRedirect();
}

/**
 * The service tells what became of the order's last attempt.
 */
function hears(Order $order, AttemptState $state, ?int $amount = null): Order
{
    $attempt = $order->payments()->latest('id')->firstOrFail()->attempts()->latest('id')->firstOrFail();
    app(Cashier::class)->apply(PaymentGateway::query()->firstOrFail(), new Notice($attempt->reference, null, $state, $amount ?? $attempt->amount, 'UAH'));

    return Order::query()->findOrFail($order->id);
}

/**
 * An order of 240 hryvnia whose money is held.
 */
function reserved(?int $heard = null): Order
{
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);

    return hears($order, AttemptState::Held, $heard);
}

/**
 * @param  array<string, mixed>  $money  of the order's payment; empty leaves it unpaid
 * @param  array<string, mixed>  $changes
 */
function orderWith(array $money = [], array $changes = []): Order
{
    $order = placedOrder(['paymentMethod' => 'online-'.PaymentGateway::query()->value('id'), 'email' => 'ann@example.com', ...$changes]);

    if ($money !== []) {
        $order->payments()->update($money);
    }

    return $order;
}

function adminCard(Order $order)
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id]);
}

function adminList()
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'shop-orders']);
}

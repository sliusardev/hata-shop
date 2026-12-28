<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\SignUp;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\Variant;
use HataShop\Shop;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    Hata::features()->switch(['customer-accounts' => true]);
    $this->user = User::factory()->create(['name' => 'Vira Buyer', 'email' => 'vira@example.com']);
});

it('leads a guest to the sign-in and back', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => 'vira@example.com', 'password' => 'password'])->assertRedirect(url($path));
})->with(['/account', '/account/1024', '/account/details', '/uk/kabinet/moi-dani', '/ru/kabinet/moi-dannye']);

it('leads who has yet to confirm the email to the notice page', function () {
    config(['hata.panel.registration_confirms_email' => true]);
    $this->user->forceFill(['email_verified_at' => null])->save();
    SignUp::record($this->user, '127.0.0.1');

    $this->actingAs($this->user)->get('/account')->assertRedirect(route('verification.notice'));
});

it('lists the buyer\'s orders, newest first, twenty a page', function () {
    foreach (range(1, 21) as $number) {
        placedOrder(['userId' => $this->user->id]);
    }
    placedOrder();
    $this->actingAs($this->user);

    $this->get('/account')->assertOk()->assertViewIs('hata-shop::site.account.orders')
        ->assertSeeInOrder(['No. 21', 'No. 20', 'No. 2'])->assertDontSee('No. 22')->assertDontSee('No. 1<', false)
        ->assertSee('2 items')->assertSee('240')->assertSee('Received');
    $this->get('/account?page=2')->assertOk()->assertSee('No. 1<', false)->assertDontSee('No. 21');
    $this->get('/account?page=3')->assertNotFound();
});

it('says so when there are no orders', function () {
    $this->actingAs($this->user)->get('/account')->assertOk()->assertSee('You have no orders yet.')->assertDontSee('data-shop-again', false);
});

it('answers another\'s order as one that does not exist', function () {
    $order = placedOrder(['userId' => User::factory()->create()->id]);
    $this->actingAs($this->user);

    $this->get("/account/{$order->number}")->assertNotFound();
    $this->get('/account/999')->assertNotFound();
    $this->get('/account/'.placedOrder(['userId' => $this->user->id])->number)->assertOk();
    $this->get('/account/0'.$order->number)->assertNotFound();
    $this->get('/account/99999999999999999999')->assertNotFound();
    $this->get('/account/moi-dani')->assertNotFound();
});

it('shows an order with its steps, goods, delivery and payment', function () {
    app(SiteSettings::class)->put(['shop_payment' => ['bank']]);
    $this->travelTo('2026-12-20 10:00');
    $order = placedOrder(['userId' => $this->user->id]);
    $this->travelTo('2026-12-21 10:00');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Shipped);
    $this->travelTo('2026-12-22 10:00');
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed);

    $page = $this->actingAs($this->user)->get("/account/{$order->number}")->assertOk()->assertViewIs('hata-shop::site.account.order')
        ->assertSee('Order No. 1')->assertSee('Crackers')->assertSee('/catalog/food/crackers?variant=', false)->assertSee('240')
        ->assertSee('Nova Poshta')->assertSee('Kyiv')->assertSee('Bank transfer')->assertSee('The manager sends an invoice')->assertSee('Call after six')
        ->assertSee('data-shop-again="[['.Variant::query()->sole()->id.',2]]"', false);

    // shipped was a mistake: what was taken back is no step
    expect(array_map(fn (array $step): array => [$step[0]->value, $step[1]->toDateString()], $page->viewData('steps')))
        ->toBe([['new', '2026-12-20'], ['confirmed', '2026-12-22']]);

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed);
    $this->get("/account/{$order->number}")->assertSee('Bank transfer')->assertDontSee('The manager sends an invoice');
});

it('never shows the manager\'s note, the IP, the spam mark or who changed the order', function () {
    $manager = User::factory()->create(['name' => 'Manager Petro']);
    $order = placedOrder(['userId' => $this->user->id, 'ip' => '203.0.113.7', 'suspect' => true]);
    $order->update(['manager_note' => 'A difficult buyer']);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $manager->id);
    $this->actingAs($this->user);

    foreach (['/account', "/account/{$order->number}"] as $path) {
        $this->get($path)->assertOk()->assertDontSee('difficult')->assertDontSee('203.0.113')->assertDontSee('spam')->assertDontSee('Petro');
    }
});

it('draws an order without delivery, email or comment, whose product is gone', function () {
    $order = placedOrder(['userId' => $this->user->id, 'delivery' => [], 'comment' => null]);
    $order->update(['delivery_method' => null, 'delivery' => null]);
    Variant::query()->sole()->delete();
    $this->actingAs($this->user);

    $this->get("/account/{$order->number}")->assertOk()->assertSee('Crackers')->assertDontSee('data-shop-again', false)->assertDontSee('?variant=', false);
    $this->get('/account')->assertOk()->assertDontSee('data-shop-again', false);
});

it('offers nothing to order again while the cart is off', function () {
    placedOrder(['userId' => $this->user->id]);
    Hata::features()->switch(['cart' => false]);

    $this->actingAs($this->user)->get('/account')->assertOk()->assertDontSee('data-shop-again', false);
});

it('offers the letter to a buyer with an unconfirmed email', function () {
    $this->actingAs($this->user)->get('/account')->assertDontSee('/_shop/en/account/confirm', false);

    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->user->fresh())->get('/account')->assertSee('/_shop/en/account/confirm', false)->assertSee('vira@example.com');
});

it('has no account while the feature is off', function () {
    expect(Shop::accountUrl())->toEndWith('/account');
    Hata::features()->switch(['customer-accounts' => false]);

    $this->actingAs($this->user);
    $this->get('/account')->assertNotFound();
    $this->get('/account/details')->assertNotFound();
    $this->post('/_shop/en/account/details', ['name' => 'Another'])->assertNotFound();
    expect(Shop::accountUrl())->toBeNull()->and($this->user->fresh()->name)->toBe('Vira Buyer');
});

it('has no account in a language without an address', function () {
    config(['hata-shop.account_bases' => ['en' => 'account']]);
    app()->setLocale('uk');

    expect(Shop::accountUrl())->toBeNull();
    $this->actingAs($this->user)->get('/uk/kabinet')->assertNotFound();
});

it('is never cached or indexed', function (string $path) {
    $response = $this->actingAs($this->user)->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('noindex', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($this->get('/sitemap.xml')->streamedContent())->not->toContain('/account');
})->with(['/account', '/account/details']);

it('links the same page in the other languages', function () {
    $order = placedOrder(['userId' => $this->user->id]);

    $this->actingAs($this->user)->get("/account/{$order->number}")->assertSee("/uk/kabinet/{$order->number}", false);
    $this->get('/account/details')->assertSee('/ru/kabinet/moi-dannye', false);
});

it('costs the same queries for one line and for fifty', function () {
    $food = category('Food');
    $variants = collect(range(1, 50))->map(fn (int $n): Variant => product("Goods {$n}", $food, [], [['price' => '10']])->variants[0]);
    $place = fn (int $lines): Order => placedOrder([
        'userId' => $this->user->id,
        'items' => $variants->take($lines)->map(fn (Variant $variant): array => ['id' => $variant->id, 'qty' => 1])->values()->all(),
        'seenTotal' => $variants[0]->price()->times($lines),
    ]);
    $this->actingAs($this->user);
    $count = function (string $path): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($path)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $one = $place(1);
    $count("/account/{$one->number}");
    [$page, $list] = [$count("/account/{$one->number}"), $count('/account')];
    $many = $place(50);

    expect($count("/account/{$many->number}"))->toBe($page)->and($count('/account'))->toBe($list);
});

it('leads a buyer who signs in to their orders, in the language they last saw', function () {
    $this->withSession([ContentLocales::SESSION_KEY => 'uk'])
        ->post(route('login.store'), ['email' => 'vira@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(url('/uk/kabinet'));

    Hata::features()->switch(['customer-accounts' => false]);
    $this->get(route('dashboard'))->assertRedirect(route('account.profile'));
});

it('offers a guest an account after an order only while sign-up is open', function () {
    $path = '/cart/'.placedOrder()->token;
    config(['hata.panel.registration_enabled' => false]);
    $this->get($path)->assertOk()->assertDontSee('Create an account')->assertDontSee('Your orders');

    config(['hata.panel.registration_enabled' => true]);
    $this->get($path)->assertSee('Create an account')->assertSee(route('register'), false);

    $this->actingAs($this->user)->get($path)->assertDontSee('Create an account')->assertSee('Your orders');
    Hata::features()->switch(['customer-accounts' => false]);
    $this->get($path)->assertDontSee('Your orders');
});

it('draws the theme\'s page instead', function () {
    useShopTheme(['shop/account/orders.blade.php' => 'Theme: {{ $orders->total() }} of {{ $user->name }}, {{ $detailsUrl }}']);

    $this->actingAs($this->user)->get('/account')->assertOk()->assertSee('Theme: 0 of Vira Buyer, ')->assertSee('/account/details');
});

it('links the order\'s card to the user, for who may see users', function () {
    $order = placedOrder(['userId' => $this->user->id]);
    $card = fn (Order $order): string => view('hata-shop::admin.order.buyer', ['record' => $order->fresh()])->render();
    $link = "/users/{$this->user->id}";

    shopUser(['view']);
    expect($card($order))->toContain('Has an account')->not->toContain($link)
        ->and($card(placedOrder()))->not->toContain('Has an account');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view', 'shop-orders.view'])->create());
    expect($card($order))->toContain($link);
});

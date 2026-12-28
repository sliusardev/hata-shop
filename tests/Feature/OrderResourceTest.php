<?php

use App\Models\User;
use Hata\Models\Media;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Support\Permissions\PermissionRegistry;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Shop;
use HataShop\Support\ShopPages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => useLanguages('en', 'uk'));

function ordersList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'shop-orders']);
}

function orderPage(Order $order): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id]);
}

it('lists orders newest first and finds them by number, name and phone', function (string $term) {
    shopUser(['view']);
    $ann = placedOrder();
    $bob = placedOrder(['name' => 'Bob Other', 'phone' => '+380509998877']);

    ordersList()->assertSeeInOrder(['Bob Other', 'Ann Buyer']);

    $term = str_replace('{n}', (string) $ann->number, $term);
    ordersList()->set('search', $term)->assertSee('Ann Buyer')->assertDontSee('Bob Other');
})->with(['ann', '067 123-45-67', '0671234567', '+38 (067) 123', '067.123.45.67', '№ {n}', '№{n}', '#{n}']);

it('shows an order\'s goods, buyer, delivery and history', function () {
    shopUser(['view']);
    $order = placedOrder(['email' => 'ann@example.com']);

    orderPage($order)->assertSee('Crackers')->assertSee('CR-1')->assertSee('Ann Buyer')->assertSee('Kyiv')->assertSee('Call after six')
        ->assertSeeHtml('href="tel:+380671234567"')->assertSeeHtml('href="mailto:ann@example.com"')
        ->assertSee(__('hata-shop::orders.history.placed'));
});

it('draws an order without email, delivery or comment, whose product is gone', function () {
    shopUser(['view']);
    config(['hata-shop.delivery' => []]);
    $order = placedOrder(['deliveryMethod' => null, 'delivery' => [], 'comment' => null]);
    Product::query()->firstOrFail()->forceDelete();

    orderPage($order)->assertOk()->assertSee('Crackers')->assertDontSee('mailto:');
});

it('shows the picture and the links of what was ordered, and an icon once the variant is gone', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-orders.view', 'shop-products.view'])->create());
    $order = placedOrder();
    $picture = Media::factory()->create();
    $product = Product::query()->firstOrFail();
    $product->update(['image_id' => $picture->id]);
    $src = 'src="'.e($picture->thumbUrl() ?? $picture->url()).'"';

    ordersList()->assertDontSeeHtml($src)->assertDontSee('Crackers')->assertSee('2 pcs')->assertSee('1 item');
    orderPage($order)->assertSeeHtml($src)
        ->assertSeeHtml('href="'.e($order->items()->firstOrFail()->url).'"')
        ->assertSeeHtml(shopResource('shop-products')->getUrl('edit', ['record' => $product->id]));

    Variant::query()->delete();
    orderPage($order)->assertOk()->assertSee('Crackers')->assertDontSeeHtml($src);
    ordersList()->assertOk()->assertSee('2 pcs');
});

it('reads the goods of the list in the same number of queries for any number of orders', function () {
    shopUser(['view']);
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ordersList()->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    placedOrder();
    $count();
    $one = $count();
    foreach (range(1, 4) as $n) {
        placedOrder(['phone' => "+38067123456{$n}"]);
    }

    expect($count())->toBe($one);
});

it('has no way to create, change or delete an order, whatever the permissions', function () {
    shopUser();
    $order = placedOrder();

    foreach (['create', 'edit', 'delete'] as $action) {
        expect(shopResource('shop-orders')->allows($action, auth()->user(), $order))->toBeFalse();
    }
});

it('registers view alone for orders, and a permission of its own to send again', function () {
    expect(app(PermissionRegistry::class)->all())->toContain('shop-orders.view', 'shop-order-messages.send', 'shop-order-changes.edit')
        ->not->toContain('shop-orders.create', 'shop-orders.edit', 'shop-orders.delete')
        ->and(shopResource('shop-orders')->sendAgainPermission())->toBe('shop-order-messages.send')
        ->and(shopResource('shop-orders')->getRelations())->toBe([DeliveriesRelationManager::class]);
});

it('rings the bell of everyone who may view orders, once an order is placed', function () {
    $this->withoutDefer();
    $viewer = User::factory()->withPermissions(['admin.access', 'shop-orders.view'])->create();
    $other = User::factory()->withPermissions(['admin.access'])->create();
    $key = (string) Str::uuid();

    placedOrder(['key' => $key]);
    placedOrder(['key' => $key]);

    expect($viewer->notifications()->count())->toBe(1)
        ->and(json_encode($viewer->notifications()->sole()->data))->not->toContain('Ann')->not->toContain('380671234567')
        ->and($other->notifications()->count())->toBe(0);
});

it('keeps the order when the bell cannot be rung', function () {
    $this->withoutDefer();
    User::factory()->withPermissions(['admin.access', 'shop-orders.view'])->create();
    DB::listen(fn ($query) => str_contains($query->sql, 'notifications') ? throw new RuntimeException('no bell') : null);

    expect(placedOrder()->exists)->toBeTrue();
});

it('names the delivery method once on the order\'s page', function () {
    shopUser(['view']);
    $order = placedOrder();
    $label = Shop::deliveryMethods()->find('nova-poshta')->label('en');

    expect(substr_count(orderPage($order)->html(), $label))->toBe(1);
});

it('indexes the orders placed before the update', function () {
    $order = placedOrder(['name' => 'Олена Коваль']);
    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_24_000008_add_search_index_to_shop_orders.php';
    $migration->down();
    $migration->up();

    foreach (['олена', '067 123-45-67', (string) $order->number] as $term) {
        expect(Order::query()->search($term)->pluck('id')->all())->toBe([$order->id]);
    }
})->skip(fn (): bool => DB::getDriverName() !== 'sqlite', 'changing a table ends the test\'s transaction there');

/**
 * Someone who may view orders and change them.
 */
function orderManager(): User
{
    test()->actingAs($user = User::factory()->withPermissions(['admin.access', 'shop-orders.view', 'shop-order-changes.edit'])->create(['name' => 'Mia Manager']));

    return $user;
}

it('counts and narrows the list by status', function () {
    shopUser(['view']);
    placedOrder();
    app(ChangeOrderStatus::class)->handle(placedOrder(['name' => 'Bob Other']), OrderStatus::Confirmed);

    $list = ordersList();
    foreach (['all', 'new', 'confirmed', 'shipped', 'completed', 'cancelled'] as $tab) {
        $list->assertSeeHtml("data-test=\"tab-{$tab}\"");
    }

    $badge = fn (string $tab): string => preg_match('/data-test="tab-badge-'.$tab.'"[^>]*>\s*(\d+)/', $list->html(), $found) ? $found[1] : '';
    expect(array_map($badge, ['all', 'new', 'confirmed', 'shipped']))->toBe(['2', '1', '1', '0']);

    $list->set('activeTab', 'confirmed')->assertSee('Bob Other')->assertDontSee('Ann Buyer');
});

it('moves an order to the next step with one button', function () {
    $manager = orderManager();
    $order = placedOrder();

    $page = orderPage($order)->assertActionVisible('confirm')->assertActionHidden('ship')->assertActionHidden('complete')
        ->callAction('confirm');

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($order->events()->get()->last()->user_id)->toBe($manager->id);
    $page->assertActionHidden('confirm')->assertActionVisible('ship');
    orderPage($order)->assertSee('Confirmed')->assertSee('Mia Manager');
});

it('sets any status from the menu', function () {
    orderManager();
    $order = placedOrder();

    orderPage($order)->callAction('changeStatus', data: ['status' => 'cancelled'])->assertNotified(__('hata-shop::orders.actions.changed'));
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);

    // saved as it is: nothing changed, so nothing says it did
    orderPage($order)->callAction('changeStatus', data: ['status' => 'cancelled'])
        ->assertNotNotified(__('hata-shop::orders.actions.changed'))->assertActionNotMounted();

    orderPage($order)->callAction('changeStatus', data: ['status' => 'lost'])->assertHasErrors();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('ignores a button the order has moved past', function () {
    orderManager();
    $order = placedOrder();
    $page = orderPage($order);

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled);
    $page->callAction('confirm')->assertOk()->assertNotified(__('hata-shop::orders.actions.stale'));

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('writes nothing from a status dialog opened before someone else changed the order', function (string $choice) {
    orderManager();
    $order = placedOrder();
    $page = orderPage($order)->mountAction('changeStatus')->assertActionDataSet(['status' => 'new']);

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled);
    $page->setActionData(['status' => $choice])->callMountedAction()
        ->assertNotified(__('hata-shop::orders.actions.stale'))->assertActionNotMounted();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->events()->where('type', OrderEvent::STATUS)->count())->toBe(1);
})->with(['another status' => 'shipped', 'the one it showed' => 'new', 'the one it got' => 'cancelled']);

it('lets a viewer change nothing', function () {
    shopUser(['view']);
    $order = placedOrder();
    $page = orderPage($order);

    foreach (['confirm', 'ship', 'complete', 'changeStatus', 'note'] as $action) {
        $page->assertActionHidden($action);
    }
    orderPage($order)->callAction('confirm');

    expect($order->fresh()->status)->toBe(OrderStatus::New);
});

it('keeps the manager note, as typed', function () {
    orderManager();
    $order = placedOrder();

    orderPage($order)->callAction('note', data: ['manager_note' => "<b>call</b>\nlater"]);
    expect($order->fresh()->manager_note)->toBe("<b>call</b>\nlater");
    orderPage($order)->assertSeeHtml('&lt;b&gt;call&lt;/b&gt;')->assertDontSeeHtml('<b>call</b>');

    orderPage($order)->callAction('note', data: ['manager_note' => '']);
    expect($order->fresh()->manager_note)->toBeNull();
});

it('draws the history of a change by a user who is gone', function () {
    shopUser(['view']);
    $order = placedOrder();
    $gone = User::factory()->create();
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Shipped, $gone->id);
    $gone->delete();

    $html = orderPage($order)->assertOk()->html();
    expect(preg_match('/data-test="order-history".*?<\/ul>/s', $html, $history))->toBe(1)
        ->and($history[0])->toContain('Shipped')->not->toContain('·');
});

it('offers to change the goods of a new or confirmed order, to who may change orders', function (OrderStatus $status, bool $offered) {
    orderManager();
    $order = placedOrder();
    $order->update(['status' => $status]);

    $page = orderPage($order);
    $offered ? $page->assertActionVisible('changeGoods') : $page->assertActionHidden('changeGoods');

    shopUser(['view']);
    orderPage($order)->assertActionHidden('changeGoods');
})->with([[OrderStatus::New, true], [OrderStatus::Confirmed, true], [OrderStatus::Shipped, false], [OrderStatus::Completed, false], [OrderStatus::Cancelled, false]]);

it('changes the goods in a dialog filled with the order\'s lines', function () {
    orderManager();
    $order = placedOrder();
    $crackers = Variant::query()->firstOrFail();
    $wafers = product('Wafers', category('Sweets'), variants: [['price' => '50']])->variants()->firstOrFail();

    $page = orderPage($order)->mountAction('changeGoods')
        ->assertActionDataSet(['lines.0.item' => (string) $crackers->id, 'lines.0.qty' => 2])
        ->assertSee('Crackers')->assertSee('Wafers');

    expect($page->html())->toMatch('/repeater-lines-header-0"[^>]*>\\s*Crackers\\s*</');

    $page->setActionData(['lines' => [['item' => (string) $crackers->id, 'qty' => 1], ['item' => (string) $wafers->id, 'qty' => 3]]])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(__('hata-shop::orders.actions.goods_saved'))
        ->assertActionNotMounted();

    expect($order->fresh()->total)->toBe('270.00');
    orderPage($order)->assertSee('Wafers')->assertSee(__('hata-shop::orders.history.goods'))
        ->assertSee($order->total()->format())->assertSee($order->fresh()->total()->format());
});

it('shows what is wrong with a row or with the whole list, and writes nothing', function () {
    orderManager();
    $order = placedOrder();
    $crackers = (string) Variant::query()->firstOrFail()->id;

    $page = orderPage($order)->mountAction('changeGoods');
    $page->setActionData(['lines' => [['item' => $crackers, 'qty' => 0]]])->callMountedAction()
        ->assertHasErrors(['mountedActionsData.0.lines.0.qty']);
    $page->setActionData(['lines' => [['item' => $crackers, 'qty' => 999], ['item' => $crackers, 'qty' => 1]]])->callMountedAction()
        ->assertHasErrors(['mountedActionsData.0.lines']);
    $page->setActionData(['lines' => []])->callMountedAction()->assertHasErrors(['mountedActionsData.0.lines']);

    expect($order->fresh()->total)->toBe('240.00');
});

it('writes nothing from a goods dialog opened before someone else changed the order', function () {
    orderManager();
    $order = placedOrder();
    $page = orderPage($order)->mountAction('changeGoods');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed);
    $page->setActionData(['lines' => [['item' => (string) Variant::query()->firstOrFail()->id, 'qty' => 9]]])->callMountedAction()
        ->assertNotified(__('hata-shop::orders.actions.stale'))->assertActionNotMounted();

    expect($order->fresh()->total)->toBe('240.00');
});

it('lists what can be added with the same queries for any number of products', function () {
    orderManager();
    $order = placedOrder();
    $queries = function () use ($order): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        app(ChangeOrderGoods::class)->options($order);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $before = $queries();

    foreach (['Wafers', 'Cookies', 'Sticks'] as $title) {
        product($title, category("{$title} shelf"), variants: [['price' => '50']]);
    }

    expect($queries())->toBeLessThanOrEqual($before);
});

it('says the order changed, rather than failing, when it was shipped under an open goods dialog', function () {
    orderManager();
    $order = placedOrder();
    $page = orderPage($order)->mountAction('changeGoods');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Shipped);
    $page->callMountedAction()->assertOk()->assertNotified(__('hata-shop::orders.actions.stale'))->assertActionNotMounted();

    expect($order->fresh()->total)->toBe('240.00');
});

it('does not write over a note someone else has changed, and keeps what was typed', function () {
    orderManager();
    $order = placedOrder();
    $page = orderPage($order)->mountAction('note');
    $order->update(['manager_note' => 'Theirs']);

    $page->setActionData(['manager_note' => 'Mine'])->callMountedAction()
        ->assertSee(__('hata-shop::orders.actions.note_stale'));

    expect($order->fresh()->manager_note)->toBe('Theirs');
});

it('shows and keeps an old order in the currency it was placed in', function () {
    orderManager();
    $order = placedOrder();
    config(['hata-shop.currency' => 'EUR']);
    $order = $order->fresh();

    expect($order->total()->format('en'))->toContain('UAH')
        ->and($order->items[0]->total()->format('en'))->toContain('UAH')
        ->and($order->items[0]->unitPrice()->format('en'))->toContain('UAH')
        ->and(ChangeOrderGoods::allows($order))->toBeFalse();

    orderPage($order)->assertSee('UAH')->assertDontSee('€');
    ordersList()->assertSee('UAH')->assertDontSee('€');
    $this->get(parse_url((string) app(ShopPages::class)->thanksUrl($order->token, 'en'), PHP_URL_PATH))->assertOk()->assertSee('UAH')->assertDontSee('€');
});

it('warns of an order that looks like a robot\'s until it is confirmed', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'shop-orders.view', 'shop-order-changes.edit'])->create());
    placedOrder();
    $order = placedOrder(['suspect' => true]);
    $list = fn (): string => Livewire::test('hata::admin.resources.index', ['resource' => 'shop-orders'])->assertOk()->html();

    expect(substr_count($list(), 'data-test="order-suspect"'))->toBe(1);
    orderPage($order)->assertSee(__('hata-shop::orders.suspect_text'))->callAction('confirm');

    expect($list())->not->toContain('data-test="order-suspect"');
    orderPage($order)->assertDontSee(__('hata-shop::orders.suspect_text'));
});

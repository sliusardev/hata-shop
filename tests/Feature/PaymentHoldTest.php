<?php

use Hata\Hata;
use Hata\Models\PaymentGateway;
use Hata\Payments\PaymentMode;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Models\Order;
use HataShop\Pages\ShopPaymentSettingsPage;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\OrderPaymentFilter;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use HataShop\Payment\PaymentMoment;
use HataShop\Shop;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\FakeProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    Hata::payments()->add(FakeProvider::class);
    FakeProvider::$down = false;
    $this->gateway = PaymentGateway::factory()->create();
});

/**
 * An order of 240 hryvnia whose money is held.
 */
function heldOrder(): Order
{
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);
    pay($order);

    return Order::query()->findOrFail($order->id);
}

function growGoods(Order $order): Order
{
    $goods = app(ChangeOrderGoods::class);
    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => 3]], null, $goods->fingerprint($order));

    return Order::query()->findOrFail($order->id);
}

/**
 * @return list<int> the orders the list's payment filter leaves
 */
function filtered(string $value): array
{
    $query = Order::query();
    OrderPaymentFilter::apply($query, $value);

    return $query->pluck('id')->all();
}

it('reserves the sum at checkout and offers nothing more to pay', function () {
    $order = onlineOrder('hold');
    expect($order->payments()->sole()->mode)->toBe(PaymentMode::Hold);

    pay($order);
    $payments = app(OrderPayments::class);
    $order->load('payments.attempts');

    expect($payments->state($order))->toBe(OrderPaymentState::Held)
        ->and($payments->held($order))->toBe(24000)
        ->and($payments->owed($order))->toBe(0)
        ->and($payments->forBuyer($order)['url'])->toBeNull();
});

it('lists a held order under held and not under awaiting payment or paid', function () {
    $held = heldOrder();
    $waiting = onlineOrder('hold');

    expect(filtered('held'))->toBe([$held->id])
        ->and(filtered('awaiting'))->toBe([$waiting->id])
        ->and(filtered('paid'))->toBe([]);
});

it('leaves the difference to pay when the goods grow, to be charged', function () {
    $order = growGoods(heldOrder());
    $payments = app(OrderPayments::class);

    expect($payments->state($order))->toBe(OrderPaymentState::PartlyPaid)
        ->and($payments->owed($order))->toBe(12000)
        ->and(filtered('awaiting'))->toBe([$order->id])
        ->and(filtered('held'))->toBe([]);

    $difference = $payments->request($order);

    expect($difference->mode)->toBe(PaymentMode::Charge)->and($difference->amount)->toBe(12000);
});

it('keeps the payment method of a repeat once money is held', function () {
    $order = heldOrder();
    $key = $order->payment_method;
    app(SiteSettings::class)->put(['shop_payment' => [$key, 'card']]);

    $again = placedOrder(['key' => $order->idempotency_key, 'paymentMethod' => 'card', 'email' => 'ann@example.com']);

    expect($again->id)->toBe($order->id)->and($again->payment_method)->toBe($key);
});

it('takes a saved hold as at checkout where the service cannot hold', function () {
    $gateway = PaymentGateway::factory()->create(['type' => 'fake']);
    $key = "online-{$gateway->id}";
    app(SiteSettings::class)->put(['shop_payment' => [$key]]);
    Shop::paymentMethods()->all();
    app(SiteSettings::class)->put(["shop_payment_{$key}_when" => 'hold']);
    $method = Shop::paymentMethods()->find($key);

    expect($method)->toBeInstanceOf(OnlineMethod::class)->and($method->when())->toBe(PaymentMoment::AtCheckout);

    shopUser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-settings.edit'));

    Livewire::test(ShopPaymentSettingsPage::class)->call('save')->assertHasNoErrors();
});

it('offers the hold with its days only where the service holds', function () {
    PaymentGateway::factory()->create(['type' => 'fake']);
    shopUser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-settings.edit'));

    $page = Livewire::test(ShopPaymentSettingsPage::class);

    expect(substr_count($page->html(), 'value="hold"'))->toBe(1);
    $page->assertSee('7 days');
});

it('tells the buyer the sum is reserved on the thank-you page and in the account', function () {
    $user = buyer();
    $order = heldOrder();
    $order->forceFill(['user_id' => $user->getKey()])->save();
    $words = __('hata-shop::shop.payment.state.held', [], 'en');

    foreach (["/cart/{$order->token}", "/account/{$order->number}"] as $path) {
        $this->get($path)->assertOk()->assertSee($words)->assertDontSee('/pay/', false);
    }
});

it('says at checkout that the sum is reserved', function () {
    $order = onlineOrder('hold');

    expect(Shop::paymentMethods()->find($order->payment_method)->instructions('en'))->toBe(__('hata-shop::shop.payment.online.held', [], 'en'));
});

<?php

use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Events\PaymentChanged;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\OutgoingSetting;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentState;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Actions\FollowOrderStatus;
use HataShop\Actions\SendPaymentLink;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPaymentFilter;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use HataShop\Widgets\LatestOrdersWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\FakeProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    FakeProvider::$down = false;
    $this->gateway = PaymentGateway::factory()->create();
});

/**
 * An order of 240 hryvnia paid online by a gateway.
 *
 * @param  array<string, mixed>  $changes
 */
function reviewedOrder(PaymentGateway $gateway, string $when = 'confirmation', array $changes = []): Order
{
    $key = "online-{$gateway->id}";
    app(SiteSettings::class)->put(['shop_payment' => [$key]]);
    Shop::paymentMethods()->all();
    app(SiteSettings::class)->put(["shop_payment_{$key}_when" => $when]);

    return placedOrder(['paymentMethod' => $key, 'email' => 'ann@example.com', ...$changes]);
}

function confirmOrder(Order $order): ?string
{
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed);

    return app(FollowOrderStatus::class)->handle($order, OrderStatus::New, null);
}

function payOnTestPage(Payment $payment): void
{
    app(Cashier::class)->start($payment);
    test()->post(route('payments.test', $payment->attempts()->value('reference')), ['answer' => 'pay'])->assertRedirect();
}

function changeQty(Order $order, int $qty): void
{
    $goods = app(ChangeOrderGoods::class);
    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => $qty]], null, $goods->fingerprint($order));
}

function teamIsTold(): void
{
    $channel = ChannelConnection::factory()->create();
    $setting = OutgoingSetting::for('shop.order-paid');
    $setting->save();
    $setting->channels()->sync([$channel->id]);
}

it('closes the open link once money is given back on another payment', function () {
    $order = reviewedOrder($this->gateway, 'checkout');
    $first = $order->payments()->sole();
    payOnTestPage($first);
    changeQty($order->refresh(), 3);
    $second = app(OrderPayments::class)->request($order->refresh());

    app(Cashier::class)->refund($first->refresh(), 24000, null);

    expect($second->refresh()->state)->toBe(PaymentState::Cancelled);
});

it('closes the open payment when late money arrives on another', function () {
    $order = reviewedOrder($this->gateway, 'checkout');
    $first = $order->payments()->sole();
    $other = PaymentGateway::factory()->create();
    $key = "online-{$other->id}";
    app(SiteSettings::class)->put(['shop_payment' => ["online-{$this->gateway->id}", $key]]);
    app(Cashier::class)->start($first);
    $order->update(['payment_method' => $key]);
    app(OrderPayments::class)->sync($order);
    $second = app(OrderPayments::class)->request($order);

    // the service takes the money of the payment that was closed: the core flags it and tells of it
    $first->refresh()->forceFill(['state' => PaymentState::Paid, 'captured_amount' => 24000, 'flag' => PaymentFlag::Late])->save();
    PaymentChanged::dispatch($first, PaymentState::Cancelled);

    expect($second->refresh()->state)->toBe(PaymentState::Cancelled);
});

it('sends the link after confirmation when the start at checkout failed', function () {
    Hata::payments()->add(FakeProvider::class);
    $gateway = PaymentGateway::factory()->create(['type' => 'fake']);
    $order = reviewedOrder($gateway, 'checkout');
    FakeProvider::$down = true;
    expect(app(OrderPayments::class)->start($order))->toBeNull();
    FakeProvider::$down = false;

    confirmOrder($order);

    expect($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(1);
});

it('does not tell the team again when an extra payment is given back', function () {
    teamIsTold();
    $order = reviewedOrder($this->gateway, 'checkout');
    payOnTestPage($order->payments()->sole());
    $extra = Payment::query()->sole()->replicate();
    $extra->forceFill(['token' => str_repeat('x', 26), 'captured_amount' => 24000, 'flag' => PaymentFlag::cases()[0]])->save();
    PaymentChanged::dispatch($extra, PaymentState::Pending);
    $sent = fn (): int => ChannelDelivery::query()->count();
    $before = $sent();

    $extra->forceFill(['refunded_amount' => 24000, 'flag' => null])->save();
    PaymentChanged::dispatch($extra, PaymentState::Paid);

    expect($sent())->toBe($before);
});

it('finds a paid order whose sum floating point cannot hold', function () {
    $order = reviewedOrder($this->gateway, 'checkout');
    $order->update(['total' => '64.01']);
    $order->payments()->update(['captured_amount' => 6401]);
    $numbers = function (string $value): array {
        $query = Order::query();
        OrderPaymentFilter::apply($query, $value);

        return $query->pluck('number')->all();
    };

    expect($numbers('paid'))->toBe([$order->number])->and($numbers('awaiting'))->toBe([]);
});

it('does not promise a link in the letter that carries it', function () {
    $order = reviewedOrder($this->gateway);

    confirmOrder($order);
    app(Deliverer::class)->due();

    expect(Mail::sent(LetterMail::class)->sole()->letter->html)->not->toContain('send you a link')
        ->and(Mail::sent(LetterMail::class)->sole()->letter->text)->not->toContain('send you a link');
    test()->get("/cart/{$order->token}")->assertDontSee('send you a link');
});

it('keeps the link of a suspect order to itself', function () {
    shopUser(['view']);
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-order-changes.edit'));
    $order = reviewedOrder($this->gateway);
    $order->forceFill(['is_suspect' => true])->save();

    expect(fn () => app(SendPaymentLink::class)->handle($order, null))->toThrow(PaymentFailed::class);
    Livewire\Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id])->assertActionHidden('paymentLink');
});

it('asks nothing of a cancelled order', function () {
    $order = reviewedOrder($this->gateway, 'checkout');
    $order->update(['status' => 'cancelled']);
    $payments = app(OrderPayments::class);

    expect($payments->state($order))->toBeNull()->and($payments->owed($order))->toBe(0);

    $order->payments()->update(['captured_amount' => 100]);

    expect($payments->owed($order->refresh()->load('payments')))->toBe(0);
});

it('tells the manager to pass the link on when the letter is switched off', function () {
    $setting = OutgoingSetting::for('shop.order-payment');
    $setting->is_active = false;
    $setting->save();
    $order = reviewedOrder($this->gateway);

    expect(confirmOrder($order))->toContain('/pay/'.Payment::query()->sole()->token);
});

it('costs the latest orders widget the same however many there are', function () {
    shopUser(['view']);
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire\Livewire::test(LatestOrdersWidget::class)->assertSee('Ann Buyer');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    reviewedOrder($this->gateway, 'checkout');
    $count();
    $one = $count();

    foreach (range(1, 4) as $i) {
        reviewedOrder($this->gateway, 'checkout');
    }

    expect($count())->toBe($one);
});

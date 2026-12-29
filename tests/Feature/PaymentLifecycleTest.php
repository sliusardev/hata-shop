<?php

use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Events\PaymentChanged;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\OutgoingSetting;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentState;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Actions\FollowOrderStatus;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use HataShop\Shop;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    $this->gateway = PaymentGateway::factory()->create();
});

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

function move(Order $order, OrderStatus $to): ?string
{
    $from = $order->status;
    expect(app(ChangeOrderStatus::class)->handle($order, $to))->toBeTrue();

    return app(FollowOrderStatus::class)->handle($order, $from, null);
}

/**
 * @return list<string> the messages that went to anyone
 */
function sentMessages(string $key): array
{
    return ChannelDelivery::query()->get()->filter(fn (ChannelDelivery $delivery): bool => str_contains((string) json_encode($delivery->getAttributes()), $key))->values()->all();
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

function linksSent(Order $order): int
{
    return $order->events()->where('type', OrderEvent::PAYMENT_LINK)->count();
}

it('sends the link once when an order paid after confirmation is confirmed', function () {
    $order = onlineOrder();
    expect(Payment::query()->count())->toBe(0);

    expect(move($order, OrderStatus::Confirmed))->toBeNull()
        ->and(Payment::query()->sole()->amount)->toBe(24000)
        ->and(linksSent($order))->toBe(1)
        ->and(ChannelDelivery::query()->count())->toBe(1);

    move($order, OrderStatus::New);
    move($order, OrderStatus::Confirmed);

    expect(linksSent($order))->toBe(1)->and(ChannelDelivery::query()->count())->toBe(1);
});

it('sends it too for an order paid at checkout whose buyer was never sent to pay', function () {
    // placed by hand, past the controller, so nothing was started
    $order = onlineOrder('checkout');
    expect($order->payments()->count())->toBe(1);

    move($order, OrderStatus::Confirmed);

    expect(linksSent($order))->toBe(1);
});

it('sends nothing by itself to a buyer who was sent and did not pay', function () {
    $order = onlineOrder('checkout');
    app(OrderPayments::class)->start($order);

    move($order, OrderStatus::Confirmed);

    expect(linksSent($order))->toBe(0);
});

it('tells the manager to copy the link when there is no email', function () {
    $order = onlineOrder(changes: ['email' => null]);

    $warning = move($order, OrderStatus::Confirmed);

    expect($warning)->toContain('/pay/'.Payment::query()->sole()->token)->and(ChannelDelivery::query()->count())->toBe(0);
});

it('changes the status and says why when the gateway takes no money', function () {
    $order = onlineOrder();
    $this->gateway->update(['is_active' => false]);

    $warning = move($order, OrderStatus::Confirmed);

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)->and($warning)->not->toBeNull()->and(Payment::query()->count())->toBe(0);
});

it('closes the open payment of a cancelled order and keeps taken money', function () {
    $order = onlineOrder('checkout');

    expect(move($order, OrderStatus::Cancelled))->toBeNull()
        ->and(Payment::query()->sole()->state)->toBe(PaymentState::Cancelled);

    $paid = onlineOrder('checkout');
    pay($paid);
    $warning = move($paid->refresh(), OrderStatus::Cancelled);

    expect($warning)->not->toBeNull()->and($paid->payments()->sole()->state)->toBe(PaymentState::Paid);
});

it('asks for the difference once the goods of a paid order grow', function () {
    $order = onlineOrder('checkout');
    pay($order);
    $goods = app(ChangeOrderGoods::class);

    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => 3]], null, $goods->fingerprint($order));
    $order = Order::query()->findOrFail($order->id);

    expect(app(OrderPayments::class)->state($order))->toBe(OrderPaymentState::PartlyPaid)
        ->and(app(OrderPayments::class)->owed($order))->toBe(12000);
});

it('brings an open payment to the new sum', function () {
    $order = onlineOrder('checkout');
    $goods = app(ChangeOrderGoods::class);

    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => 1]], null, $goods->fingerprint($order));

    expect(Payment::query()->sole()->amount)->toBe(12000);
});

it('cancels the difference that is no longer owed', function () {
    $order = onlineOrder('checkout');
    pay($order);
    $goods = app(ChangeOrderGoods::class);
    $change = fn (int $qty) => $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => $qty]], null, $goods->fingerprint($order));

    $change(3);
    app(OrderPayments::class)->request($order);
    $change(2);

    expect($order->payments()->orderBy('id')->pluck('state')->all())->toBe([PaymentState::Paid, PaymentState::Cancelled]);
});

it('records the money and tells the team once', function () {
    $channel = ChannelConnection::factory()->create();
    $setting = OutgoingSetting::for('shop.order-paid');
    $setting->save();
    $setting->channels()->sync([$channel->id]);
    $manager = shopUser(['view']);
    auth()->logout();
    $order = onlineOrder('checkout');

    pay($order);
    $payment = Payment::query()->sole();
    PaymentChanged::dispatch($payment, PaymentState::Pending);

    $money = $order->events()->where('type', OrderEvent::MONEY)->get();

    expect($money)->toHaveCount(1)
        ->and($money[0]->data)->toMatchArray(['payment' => $payment->id, 'taken' => 24000, 'refunded' => 0])
        ->and(ChannelDelivery::query()->count())->toBe(1)
        ->and($manager->notifications()->count())->toBeGreaterThanOrEqual(1);
});

it('writes both payment letters', function () {
    $channel = ChannelConnection::factory()->create();
    $setting = OutgoingSetting::for('shop.order-paid');
    $setting->save();
    $setting->channels()->sync([$channel->id]);
    $order = onlineOrder();

    move($order, OrderStatus::Confirmed);
    app(Deliverer::class)->due();
    $url = hata_payment_url(Payment::query()->sole());

    pay($order->refresh());
    app(Deliverer::class)->due();

    [$toPay, $paid] = Mail::sent(LetterMail::class)->values()->all();

    expect($toPay->letter->subject)->toBe("Pay for order №{$order->number}")
        ->and($toPay->letter->html)->toContain($url)
        ->and($toPay->letter->text)->toContain($url)
        ->and($paid->letter->subject)->toBe("Order №{$order->number} is paid")
        ->and($paid->letter->html)->toContain('Crackers')->not->toContain($url);
});

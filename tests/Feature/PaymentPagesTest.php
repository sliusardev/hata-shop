<?php

use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Models\OutgoingSetting;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Support\Settings\SiteSettings;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->key = 'online-'.PaymentGateway::factory()->create()->id;
    app(SiteSettings::class)->put(['shop_payment' => [$this->key]]);
});

/**
 * @param  array<string, mixed>  $changes
 */
function paidOnline(array $changes = []): Order
{
    return placedOrder(['paymentMethod' => 'online-'.PaymentGateway::query()->value('id'), ...$changes]);
}

function thanks(Order $order)
{
    return test()->get("/cart/{$order->token}")->assertOk();
}

it('offers to pay while something is owed', function () {
    $order = paidOnline();
    $url = hata_payment_url(Payment::query()->sole());

    thanks($order)->assertSee('href="'.$url.'"', false)->assertSee('To pay: ')->assertViewHas('money');
});

it('says paid, and offers nothing', function () {
    $order = paidOnline();
    Payment::query()->update(['state' => 'paid', 'captured_amount' => 24000]);

    thanks($order)->assertSee('Paid')->assertDontSee('/pay/', false);
});

it('offers nothing for a cancelled order, a suspect one or one without a payment', function (Closure $make) {
    $order = $make();

    thanks($order)->assertDontSee('/pay/', false);
})->with([
    'cancelled' => [function () {
        $order = paidOnline();
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled);

        return $order;
    }],
    'suspect' => [fn () => paidOnline(['suspect' => true])],
    'no payment' => [function () {
        $order = paidOnline();
        Payment::query()->delete();

        return $order;
    }],
]);

it('makes no payment by opening a page', function () {
    $order = paidOnline();
    Payment::query()->delete();

    thanks($order);

    expect(Payment::query()->count())->toBe(0);
});

it('shows the same on the order in the account, in a fixed number of queries', function () {
    $user = buyer();
    $order = paidOnline(['userId' => $user->id]);
    $url = hata_payment_url(Payment::query()->sole());

    $this->get("/account/{$order->number}")->assertOk()->assertSee('href="'.$url.'"', false);
    $one = queriesOf("/account/{$order->number}");

    $order->items()->create($order->items()->firstOrFail()->only(['variant_id', 'title', 'unit_price', 'quantity', 'total']));

    expect(queriesOf("/account/{$order->number}"))->toBe($one);
});

it('gives a theme\'s own view the same', function () {
    useShopTheme(['shop/thanks.blade.php' => '{{ $money["state"]->value }} {{ $money["url"] }}']);
    $order = paidOnline();

    thanks($order)->assertSee('awaiting '.hata_payment_url(Payment::query()->sole()), false);
});

it('puts the link in the buyer\'s letter', function () {
    Mail::fake();
    $this->withoutDefer();
    OutgoingSetting::for('shop.order-customer')->fill(['is_active' => true])->save();

    paidOnline(['email' => 'ann@example.com']);
    app(Deliverer::class)->due();

    $letter = Mail::sent(LetterMail::class)->first()->letter;
    $url = hata_payment_url(Payment::query()->sole());

    expect($letter->html)->toContain($url)->and($letter->text)->toContain($url);
});

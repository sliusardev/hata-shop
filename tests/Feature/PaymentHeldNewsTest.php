<?php

use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\OutgoingSetting;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Actions\MoveOrder;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Fixtures\FakeHoldProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    Hata::payments()->add(FakeHoldProvider::class);
    FakeHoldProvider::reset();
    PaymentGateway::factory()->create(['type' => 'fake-hold']);
    $channel = ChannelConnection::factory()->create();
    $setting = OutgoingSetting::for('shop.order-held');
    $setting->save();
    $setting->channels()->sync([$channel->id]);
    $this->manager = shopUser(['view']);
});

/**
 * @return list<string> the subjects of the letters about reserved money
 */
function heldLetters(): array
{
    app(Deliverer::class)->due();

    return Mail::sent(LetterMail::class)->map(fn (LetterMail $mail): string => $mail->letter->subject)
        ->filter(fn (string $subject): bool => str_contains($subject, 'held') || str_contains($subject, 'зарезерв'))->values()->all();
}

/**
 * @return list<string>
 */
function bellTitles(): array
{
    return test()->manager->notifications()->get()->map(fn ($note): string => (string) $note->data['title'])->all();
}

/**
 * @return list<array<string, mixed>>
 */
function moneyLines(Order $order): array
{
    return $order->events()->where('type', OrderEvent::MONEY)->get()->pluck('data')->all();
}

it('tells the team once that money is held, with the date to confirm by', function () {
    $this->travelTo('2027-01-04 12:00:00');
    $order = reserved();
    hears($order, AttemptState::Held);

    $until = Payment::query()->sole()->held_until->tz(config('hata.panel.timezone'))->isoFormat('LL');

    expect(heldLetters())->toHaveCount(1)
        ->and(heldLetters()[0])->toContain((string) $order->number)->toContain($until)
        ->and(bellTitles())->toContain(__('hata-shop::orders.bell.title_held'))
        ->and(moneyLines($order))->toHaveCount(1)
        ->and(moneyLines($order)[0]['held'])->toBe(24000);
});

it('rings for a hold that came after the confirmation and captures nothing', function () {
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed);

    $order = hears($order, AttemptState::Held);

    expect(app(OrderPayments::class)->state($order))->toBe(OrderPaymentState::Held)
        ->and(heldLetters())->toBe([])
        ->and(bellTitles())->toContain(__('hata-shop::orders.bell.title_held_late'))
        ->and(FakeHoldProvider::$calls)->toBe([]);
});

it('records held, then taken, in the history and shows both', function () {
    $order = reserved();
    app(MoveOrder::class)->handle($order, OrderStatus::Confirmed, null);

    [$held, $taken] = moneyLines($order);

    expect([$held['held'], $held['taken']])->toBe([24000, 0])
        ->and([$taken['held'], $taken['taken'], $taken['released']])->toBe([0, 24000, false]);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id])
        ->assertSee('Reserved ')->assertSee('Received ');
});

it('records a hold that ended', function () {
    $order = hears(reserved(), AttemptState::Released);

    expect(moneyLines($order))->toHaveCount(2)
        ->and(moneyLines($order)[1]['released'])->toBeTrue()
        ->and(heldLetters())->toHaveCount(1);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id])
        ->assertSee(__('hata-shop::orders.history.released'));
});

it('does not ask to confirm by a date when the reserved sum is wrong', function () {
    reserved(100);

    expect(heldLetters())->toBe([]);
});

it('rings when the hold of a confirmed order ends untaken', function () {
    $order = reserved();
    FakeHoldProvider::$answer = 'silent';
    app(MoveOrder::class)->handle($order, OrderStatus::Confirmed, null);

    hears($order->refresh(), AttemptState::Released);

    expect(bellTitles())->toContain(__('hata-shop::orders.bell.title_hold_lost'));
});

it('does not ring of a lost hold as the order is cancelled', function () {
    $order = reserved();
    app(MoveOrder::class)->handle($order, OrderStatus::Cancelled, null);

    expect(bellTitles())->not->toContain(__('hata-shop::orders.bell.title_hold_lost'));
});

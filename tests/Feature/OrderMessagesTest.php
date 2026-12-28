<?php

use Hata\Channels\Deliverer;
use Hata\Channels\LetterMail;
use Hata\Enums\DeliveryStatus;
use Hata\Hata;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\OutgoingSetting;
use Hata\Outbox\Composer;
use Hata\Support\Settings\SiteSettings;
use HataShop\Messages\OrderForCustomer;
use HataShop\Messages\OrderForTeam;
use HataShop\Models\Order;
use HataShop\Shop;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    useLanguages('uk', 'en');
    config(['app.locale' => 'uk']);
    Mail::fake();
    $this->withoutDefer();
});

/**
 * The team's message goes to one email channel.
 */
function tellTheTeam(): ChannelConnection
{
    $channel = ChannelConnection::factory()->create();
    $setting = OutgoingSetting::for('shop.order-team');
    $setting->save();
    $setting->channels()->sync([$channel->id]);

    return $channel;
}

function tellTheBuyer(): void
{
    OutgoingSetting::for('shop.order-customer')->fill(['is_active' => true])->save();
}

/**
 * @return list<LetterMail> what went out, after whatever was due
 */
function letters(): array
{
    app(Deliverer::class)->due();

    return Mail::sent(LetterMail::class)->values()->all();
}

it('tells the team of an order once', function () {
    tellTheTeam();
    $key = (string) Str::uuid();
    $order = placedOrder(['key' => $key, 'email' => 'ann@example.com', 'ip' => '203.0.113.7']);
    placedOrder(['key' => $key, 'email' => 'ann@example.com', 'ip' => '203.0.113.7']);

    $sent = letters();

    expect($sent)->toHaveCount(1)->and(ChannelDelivery::query()->count())->toBe(1);
    $letter = $sent[0]->letter;
    expect($letter->subject)->toContain("№{$order->number}")->toContain('Ann Buyer')
        ->and($letter->html)->toContain('Crackers')->toContain('CR-1')->toContain('Call after six')->toContain('+380671234567')->not->toContain('tel:')
        ->toContain('href="mailto:ann@example.com"')->toContain("/admin/resources/shop-orders/{$order->id}/edit")->not->toContain('203.0.113')
        ->and($letter->text)->toContain('Crackers')->toContain('+380671234567')
        ->and($letter->replyTo)->toBe('ann@example.com');
});

it('sends a corrected order again, marked, and nothing for a repeat that changes nothing', function () {
    tellTheTeam();
    $key = (string) Str::uuid();
    placedOrder(['key' => $key]);
    placedOrder(['key' => $key]);
    expect(letters())->toHaveCount(1);

    placedOrder(['key' => $key, 'phone' => '+380509998877']);
    $sent = letters();

    expect($sent)->toHaveCount(2)
        ->and($sent[1]->letter->subject)->toStartWith(__('hata-shop::shop.messages.corrected', locale: 'en'))
        ->and($sent[1]->letter->html)->toContain('+380509998877');
});

it('writes to the buyer only when switched on and an email was left, in the order\'s language', function () {
    config(['hata-shop.reply_to' => 'shop@example.com']);
    Shop::phonesUsing(fn () => ['+380 44 000 00 00']);

    placedOrder(['email' => 'ann@example.com']);
    expect(letters())->toBe([]);

    tellTheBuyer();
    placedOrder();
    expect(letters())->toBe([]);

    $order = placedOrder(['email' => 'ann@example.com', 'locale' => 'uk']);
    $sent = letters();

    expect($sent)->toHaveCount(1)->and($sent[0]->hasTo('ann@example.com'))->toBeTrue()
        ->and($sent[0]->letter->subject)->toBe("Замовлення №{$order->number} прийнято")
        ->and($sent[0]->letter->html)->toContain('Crackers')->toContain('+380 44 000 00 00')->not->toContain('/admin/')
        ->and($sent[0]->letter->replyTo)->toBe('shop@example.com');
});

it('tells the team alone of an order that looks like a robot\'s, and says so', function () {
    tellTheTeam();
    tellTheBuyer();

    $order = placedOrder(['email' => 'stranger@example.com', 'suspect' => true]);
    $sent = letters();

    expect($sent)->toHaveCount(1)->and($sent[0]->hasTo('stranger@example.com'))->toBeFalse()
        ->and($sent[0]->letter->subject)->toStartWith(__('hata-shop::shop.messages.suspect', locale: 'en'))
        ->and((new OrderForTeam)->payload($order)['suspect'])->toBeTrue();
});

it('prints what the buyer typed as it was typed', function () {
    tellTheTeam();
    placedOrder(['name' => '<b>{total}</b>', 'comment' => "first\nsecond"]);

    $letter = letters()[0]->letter;

    expect($letter->subject)->toContain('<b>{total}</b>')
        ->and($letter->html)->toContain('&lt;b&gt;{total}&lt;/b&gt;')->not->toContain('<b>{total}')->toContain("first<br />\nsecond");
});

it('draws both letters for an order without delivery or comment', function () {
    config(['hata-shop.delivery' => []]);
    tellTheTeam();
    tellTheBuyer();
    placedOrder(['email' => 'ann@example.com', 'deliveryMethod' => null, 'delivery' => [], 'comment' => null]);

    expect(letters())->toHaveCount(2)
        ->and(ChannelDelivery::query()->where('status', DeliveryStatus::Sent)->count())->toBe(2);
});

it('keeps the order when its message cannot be written', function () {
    tellTheTeam();
    app()->bind(OrderForTeam::class, fn () => throw new RuntimeException('broken'));

    expect(placedOrder()->exists)->toBeTrue();
});

it('previews both messages on an invented order', function (string $class) {
    $message = app($class);

    foreach (['uk', 'en', 'ru'] as $locale) {
        $composed = app(Composer::class)->compose($message, OutgoingSetting::for($message::key()), $message->sample(), $locale);

        expect($composed->title)->not->toContain('{')->and($composed->letter?->html)->toContain('<table')->not->toContain('hata-shop::')
            ->and($composed->letter?->fellBack)->toBeFalse();
    }

    expect(Order::query()->count())->toBe(0);
})->with([OrderForTeam::class, OrderForCustomer::class]);

it('gives a webhook the order for programs', function () {
    $order = placedOrder();
    $message = app(OrderForTeam::class);

    expect($message->payload($order))->toMatchArray(['number' => $order->number, 'total' => '240.00', 'currency' => 'UAH', 'name' => 'Ann Buyer', 'phone' => '+380671234567', 'corrected' => false])
        ->and($message->payload($order)['items'][0])->toMatchArray(['title' => 'Crackers', 'quantity' => 2, 'total' => '240.00'])
        ->and($message->payload($order)['url'])->toContain("/shop-orders/{$order->id}/edit")
        ->and(Hata::outbox()->message('shop.order-team'))->toBeInstanceOf(OrderForTeam::class);
});

it('names the delivery method once', function () {
    config(['app.locale' => 'en']);
    app()->setLocale('en');
    $label = Shop::deliveryMethods()->find('nova-poshta')->label('en');

    expect(app(OrderForTeam::class)->values(placedOrder())['delivery'])->toBe("{$label}: Kyiv, 4");
});

it('tells both letters how the order is paid, and the buyer what to do', function () {
    tellTheTeam();
    tellTheBuyer();
    app(SiteSettings::class)->put(['shop_payment' => ['card'], 'shop_payment_card' => ['uk' => 'Картка 0000']]);
    placedOrder(['email' => 'ann@example.com', 'locale' => 'uk']);

    $letters = collect(letters())->map(fn (LetterMail $mail) => $mail->letter);
    $buyer = $letters->firstOrFail(fn ($letter): bool => str_contains($letter->text, 'Картка 0000'));
    $team = $letters->firstOrFail(fn ($letter): bool => $letter !== $buyer);

    expect($letters)->toHaveCount(2)
        ->and($buyer->html)->toContain('Переказ на картку')->toContain('Картка 0000')
        ->and($team->html)->toContain('Transfer to a card')->not->toContain('Картка 0000')
        ->and($team->text)->toContain('Transfer to a card');
});

it('draws the team\'s letter in each of its layouts, whatever the order lacks', function (string $layout, array $changes) {
    $message = app(OrderForTeam::class);
    $order = $message->sample()->forceFill($changes);
    $letter = app(Composer::class)->compose($message, new OutgoingSetting(['key' => OrderForTeam::key(), 'layout' => $layout]), $order, 'uk')->letter;

    expect($letter->fellBack)->toBeFalse()
        ->and($letter->html)->toContain('Crackers')->toContain('CR-12')->toContain('+380500000000')->not->toContain('tel:')
        ->and(str_contains($letter->html, 'mailto:'))->toBe($order->email !== null)
        ->and($letter->text)->toContain('Crackers');
})->with(['table', 'full'])->with([
    'whole' => [[]],
    'the least' => [['email' => null, 'delivery_method' => null, 'delivery' => [], 'payment_method' => null]],
    'a delivery method that is gone' => [['delivery_method' => 'pigeon', 'delivery' => ['roof' => '7']]],
]);

it('sends the team the table until another layout is chosen', function () {
    expect(array_key_first(app(OrderForTeam::class)->layouts()))->toBe('table')
        ->and(array_keys(app(OrderForTeam::class)->layoutLabels()))->toBe(['table', 'full']);
});

it('lists the goods with their quantities in the messengers\' text', function () {
    $message = app(OrderForTeam::class);
    $order = $message->sample();
    $second = $order->items->first()->replicate()->forceFill(['title' => 'Wafers {phone}', 'variant_name' => null, 'quantity' => 3]);
    $order->setRelation('items', $order->items->push($second));
    $text = app(Composer::class)->compose($message, new OutgoingSetting(['key' => OrderForTeam::key()]), $order, 'uk')->text(4096);

    expect($text)->toContain("\n\n• Crackers (12 × 100 g)\n   2 × ")->toContain("\n• Wafers {phone}\n   3 × ");
});

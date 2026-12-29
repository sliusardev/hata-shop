<?php

use Hata\Contracts\BotCheck;
use Hata\Models\SecurityEvent;
use Hata\Security\SecurityEventType;
use HataShop\Models\Order;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

/**
 * Passes whoever answers "ok", and counts how often it was asked.
 */
final class AskedBotCheck implements BotCheck
{
    public int $asked = 0;

    public bool $active = true;

    /** What happens while the service is being asked. */
    public ?Closure $meanwhile = null;

    public function isActive(): bool
    {
        return $this->active;
    }

    public function widget(string $action): Htmlable
    {
        return new HtmlString($this->active ? "<i data-bot-widget=\"{$action}\"></i>" : '');
    }

    public function snippet(string $action): string
    {
        return '';
    }

    public function passes(Request $request): bool
    {
        $this->asked++;

        if (($meanwhile = $this->meanwhile) !== null) {
            $this->meanwhile = null;
            $meanwhile();
        }

        return $request->input('_bot_check') === 'ok';
    }
}

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10]]);
    $this->variant = $this->product->variants[0];
    app()->instance(BotCheck::class, $this->check = new AskedBotCheck);
    config(['hata-shop.bot_check' => true]);
});

it('asks nobody while the shop\'s switch is off', function () {
    config(['hata-shop.bot_check' => false]);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect($this->check->asked)->toBe(0);
});

it('asks nobody while the check is not set up', function () {
    $this->check->active = false;

    ask('orders', orderForm($this->variant))->assertCreated();

    expect($this->check->asked)->toBe(0);
});

it('refuses who does not pass, stores nothing and counts it', function () {
    ask('orders', orderForm($this->variant))->assertUnprocessable()
        ->assertJsonPath('errors', ['_bot_check' => __('hata-shop::shop.errors.bot_check')]);

    expect(Order::query()->count())->toBe(0)
        ->and(SecurityEvent::query()->where('type', SecurityEventType::BotCheck)->sum('count'))->toEqual(1);
});

it('takes the order of who passes', function () {
    ask('orders', orderForm($this->variant, 1, ['_bot_check' => 'ok']))->assertCreated();

    expect(Order::query()->count())->toBe(1)->and($this->check->asked)->toBe(1);
});

it('names a wrong field before asking, since an answer is good for one question', function () {
    ask('orders', orderForm($this->variant, 1, ['name' => '', '_bot_check' => 'ok']))->assertUnprocessable()->assertJsonValidationErrors('name');

    expect($this->check->asked)->toBe(0);
});

it('does not ask again for an order whose answer was lost', function () {
    $form = orderForm($this->variant, 1, ['_bot_check' => 'ok']);
    $first = ask('orders', $form)->assertCreated()->json('url');

    ask('orders', [...$form, '_bot_check' => ''])->assertCreated()->assertJsonPath('url', $first);

    expect($this->check->asked)->toBe(1)->and(Order::query()->count())->toBe(1);
});

it('stops asking after twenty refusals from one address', function () {
    foreach (range(1, 20) as $try) {
        ask('orders', orderForm($this->variant))->assertUnprocessable();
    }

    ask('orders', orderForm($this->variant, 1, ['_bot_check' => 'ok']))->assertTooManyRequests();

    expect($this->check->asked)->toBe(20)->and(Order::query()->count())->toBe(0);
});

it('counts a question before it is answered, so requests at once cannot pass the twenty', function () {
    foreach (range(1, 19) as $try) {
        ask('orders', orderForm($this->variant))->assertUnprocessable();
    }

    $second = null;
    $this->check->meanwhile = function () use (&$second) {
        $second = ask('orders', orderForm($this->variant))->status();
    };

    ask('orders', orderForm($this->variant))->assertUnprocessable();

    expect($second)->toBe(429)->and($this->check->asked)->toBe(20);
});

it('does not count who passes among the refusals', function () {
    // the orders' own limit is five: the repeats of one order count against neither
    $form = orderForm($this->variant, 1, ['_bot_check' => 'ok']);

    foreach (range(1, 19) as $try) {
        ask('orders', orderForm($this->variant))->assertUnprocessable();
    }

    ask('orders', $form)->assertCreated();
    ask('orders', orderForm($this->variant))->assertUnprocessable();

    expect($this->check->asked)->toBe(21);
});

it('asks before it corrects a placed order', function () {
    $form = orderForm($this->variant, 1, ['_bot_check' => 'ok']);
    ask('orders', $form)->assertCreated();

    ask('orders', [...$form, 'name' => 'Somebody Else', '_bot_check' => ''])->assertUnprocessable()->assertJsonValidationErrors('_bot_check');
    expect(Order::query()->sole()->name)->not->toBe('Somebody Else');

    ask('orders', [...$form, 'name' => 'Somebody Else'])->assertCreated();
    expect(Order::query()->sole()->name)->toBe('Somebody Else')->and($this->check->asked)->toBe(3);
});

it('draws the widget in the order form only when it is asked for', function () {
    $this->get('/cart/checkout')->assertSee('data-bot-widget="order"', false)->assertSee('data-shop-error="_bot_check"', false);
    $this->get($this->product->publicUrl())->assertSee('data-bot-widget="order"', false);

    config(['hata-shop.bot_check' => false]);
    $this->get('/cart/checkout')->assertDontSee('data-bot-widget', false);
});

it('tells a buyer whose check never appeared what to do', function (string $locale, string $reload, string $call) {
    expect(__('hata-shop::shop.errors.bot_check', locale: $locale))->toContain($reload)->toContain($call);
})->with([
    ['en', 'reload the page', 'call us'],
    ['uk', 'оновіть сторінку', 'зателефонуйте нам'],
    ['ru', 'обновите страницу', 'позвоните нам'],
]);

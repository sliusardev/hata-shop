<?php

use App\Models\User;
use Hata\Actions\Users\DeleteOwnAccount;
use Hata\Hata;
use Hata\Models\SignUp;
use HataShop\Actions\EraseOrderBuyer;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Customer;
use HataShop\Models\Order;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120.50']])->variants[0];
});

/**
 * @return list<int>
 */
function ordersOf(User $user): array
{
    return Order::query()->ofBuyer($user->fresh())->orderBy('id')->pluck('id')->all();
}

/**
 * The address was their own when they were read last, or is not known to be.
 */
function confirmEmail(User $user, bool $confirmed = true): void
{
    $user->forceFill(['email_verified_at' => $confirmed ? now() : null])->save();
}

it('ties an order to the signed-in buyer', function () {
    $user = buyer();

    ask('orders', orderForm($this->variant))->assertCreated()->assertHeaderMissing('Set-Cookie');

    expect(Order::query()->sole()->user_id)->toBe($user->id)->and(ordersOf($user))->toHaveCount(1);
});

it('takes the buyer from the session, never from the request', function () {
    $other = User::factory()->create();
    Hata::features()->switch(['customer-accounts' => true]);

    ask('orders', orderForm($this->variant, 1, ['user_id' => $other->id, 'userId' => $other->id]))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
});

it('places a guest\'s order when the session has ended', function () {
    buyer();
    app('session')->driver()->flush();
    app('session')->driver()->save();

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
});

it('places a guest\'s order when the password was changed elsewhere', function () {
    $user = buyer();
    ask('orders', orderForm($this->variant))->assertCreated();
    $user->update(['password' => 'another-password']);
    app('auth')->forgetGuards();

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->orderBy('id')->pluck('user_id')->all())->toBe([$user->id, null]);
});

it('places a guest\'s order when the sessions cannot be read', function () {
    buyer();
    Exceptions::fake();
    app('session')->extend('broken', fn (): Session => throw new RuntimeException('no store'));
    config(['session.driver' => 'broken']);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
    Exceptions::assertReported(RuntimeException::class);
});

it('ties nothing to a manager, who types in orders for buyers', function () {
    $manager = shopUser(['view']);
    Hata::features()->switch(['customer-accounts' => true]);
    signIn($manager);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
});

it('ties nothing to who has yet to confirm the email', function () {
    config(['hata.panel.registration_confirms_email' => true]);
    $user = buyer(['email_verified_at' => null]);
    SignUp::record($user, '127.0.0.1');

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
});

it('ties nothing while the shop has no accounts', function () {
    buyer();
    Hata::features()->switch(['customer-accounts' => false]);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->user_id)->toBeNull();
});

it('keeps the buyer when the order is sent again', function () {
    $user = buyer();
    $form = orderForm($this->variant);
    ask('orders', $form)->assertCreated();
    $this->defaultCookies = [];
    app('auth')->forgetGuards();

    ask('orders', [...$form, 'phone' => '0501112233'])->assertCreated();

    expect(Order::query()->sole()->only(['user_id', 'phone']))->toBe(['user_id' => $user->id, 'phone' => '+380501112233']);
});

it('shows a guest\'s order by a confirmed email alone', function () {
    $user = User::factory()->create(['email' => 'vira@example.com']);
    $order = placedOrder(['email' => 'Vira@Example.com']);
    placedOrder(['email' => 'somebody@example.com']);
    placedOrder();

    confirmEmail($user, false);
    expect(ordersOf($user))->toBe([]);

    confirmEmail($user);
    expect(ordersOf($user))->toBe([$order->id]);

    $user->update(['email' => 'other@example.com']);
    expect(ordersOf($user))->toBe([]);
});

it('does not show another\'s order that has the same email', function () {
    $user = User::factory()->create(['email' => 'vira@example.com']);
    placedOrder(['email' => 'vira@example.com', 'userId' => User::factory()->create()->id]);

    expect(ordersOf($user))->toBe([]);
});

it('does not show an order that looks like spam by its email until the shop confirms it', function () {
    $user = User::factory()->create(['email' => 'vira@example.com']);
    $order = placedOrder(['email' => 'vira@example.com', 'suspect' => true]);
    expect(ordersOf($user))->toBe([]);

    $order->update(['status' => OrderStatus::Confirmed]);
    expect(ordersOf($user))->toBe([$order->id]);

    // refused by the shop, it was never this person's
    $order->update(['status' => OrderStatus::Cancelled]);
    expect(ordersOf($user))->toBe([]);
});

it('never shows an order by its phone', function () {
    $user = User::factory()->create();
    Customer::of($user)->fill(['phone' => '+380671234567'])->save();
    placedOrder(['phone' => '+380671234567']);

    expect(ordersOf($user))->toBe([]);
});

it('forgets the buyer when their data is erased', function () {
    $user = buyer();
    $order = placedOrder(['userId' => $user->id, 'email' => 'vira@example.com']);
    $order->update(['status' => OrderStatus::Completed]);

    expect(app(EraseOrderBuyer::class)->handle($order, null))->toBeTrue()
        ->and($order->fresh()->user_id)->toBeNull()
        ->and(ordersOf($user))->toBe([]);
});

it('keeps the orders of a deleted account, and not its details', function () {
    $user = User::factory()->create();
    $order = placedOrder(['userId' => $user->id]);
    expect(Customer::query()->count())->toBe(1);

    app(DeleteOwnAccount::class)->handle($user);

    expect($order->fresh()->user_id)->toBeNull()->and($order->fresh()->name)->toBe('Ann Buyer')->and(Customer::query()->count())->toBe(0);
});

it('keeps an unconfirmed account that has an order', function () {
    config(['hata.panel.registration_confirms_email' => true]);
    [$ordered, $idle] = User::factory()->count(2)->create(['email_verified_at' => null])->each(fn (User $user) => SignUp::record($user, '127.0.0.1'))->all();
    placedOrder(['userId' => $ordered->id]);

    $this->travel(30)->days();
    $this->artisan('hata:users-prune-unconfirmed')->assertSuccessful();

    expect(User::query()->find($ordered->id))->not->toBeNull()->and(User::query()->find($idle->id))->toBeNull();
});

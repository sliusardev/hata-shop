<?php

use App\Models\User;
use Hata\Hata;
use HataShop\Models\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    Hata::features()->switch(['customer-accounts' => true]);
    $this->user = User::factory()->create(['name' => 'Vira Buyer', 'email' => 'vira@example.com']);
    $this->actingAs($this->user);
});

function sendForm(string $form, array $data = [], string $locale = 'en'): TestResponse
{
    return test()->post("/_shop/{$locale}/account/{$form}", $data);
}

it('saves name, phone and delivery', function () {
    $delivery = ['nova-poshta' => ['city' => 'Kyiv', 'branch' => '4', 'extra' => 'x'], 'ukrposhta' => ['city' => 'Lviv']];
    sendForm('details', ['name' => '  Vira   New ', 'phone' => '067 123-45-67', 'delivery_method' => 'nova-poshta', 'delivery' => $delivery])
        ->assertRedirect(url('/account/details'))->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->toBe('Vira New')
        ->and(Customer::of($this->user))->phone->toBe('+380671234567')->delivery_method->toBe('nova-poshta')->delivery->toEqual(['city' => 'Kyiv', 'branch' => '4']);
    $this->get('/account/details')->assertSee('Saved')->assertSee('value="+380671234567"', false)->assertSee('value="Kyiv"', false);

    // emptied, there is no usual delivery
    sendForm('details', ['name' => 'Vira', 'phone' => '', 'delivery_method' => 'nova-poshta', 'delivery' => ['nova-poshta' => ['city' => '', 'branch' => '']]])->assertSessionHasNoErrors();
    expect(Customer::of($this->user)->only(['phone', 'delivery_method', 'delivery']))->each->toBeNull();
});

it('refuses wrong details under their fields and stores nothing', function () {
    sendForm('details', ['name' => '', 'phone' => '12', 'delivery_method' => 'pigeon', 'delivery' => ['pigeon' => ['city' => 'Kyiv']]], 'uk')
        ->assertRedirect(url('/uk/kabinet/moi-dani').'#shop-account-details')->assertSessionHasErrorsIn('details', ['name', 'phone', 'delivery_method']);
    // asked anew: the assertion above has aged what the session shows once
    sendForm('details', ['name' => '', 'phone' => '12'], 'uk');
    $this->get('/uk/kabinet/moi-dani')->assertSee('Вкажіть ім’я')->assertSee('value="12"', false);

    sendForm('details', ['name' => ['a'], 'phone' => ['b'], 'delivery_method' => ['c'], 'delivery' => 'd'])->assertRedirect();
    sendForm('details', ['name' => "Vi\0ra", 'delivery_method' => 'nova-poshta', 'delivery' => ['nova-poshta' => ['city' => ['x']]]])
        ->assertSessionHasErrorsIn('details', ['name', 'delivery.nova-poshta.city']);
    $this->get('/account/details')->assertOk();

    expect($this->user->fresh()->name)->toBe('Vira Buyer')->and(Customer::query()->count())->toBe(0);
});

it('changes the email with the current password', function () {
    Notification::fake();
    sendForm('email', ['email' => 'new@example.com', 'current_password' => 'wrong'])->assertSessionHasErrorsIn('email', ['current_password']);
    expect($this->user->fresh()->email)->toBe('vira@example.com');

    $other = User::factory()->create(['email' => 'taken@example.com']);
    sendForm('email', ['email' => $other->email, 'current_password' => 'password'])->assertSessionHasErrorsIn('email', ['email']);

    sendForm('email', ['email' => 'New@Example.com', 'current_password' => 'password'])->assertSessionHasNoErrors()->assertRedirect(url('/account/details'));
    expect($this->user->fresh())->email->toBe('new@example.com')->email_verified_at->toBeNull();
    Notification::assertCount(1);
});

it('changes the password and ends other sessions', function () {
    signIn($this->user);
    $here = app('session')->getId();
    $visit = function (string $session): TestResponse {
        app('auth')->forgetGuards();

        return $this->withCookie(app('session')->getName(), $session)->get('/account');
    };
    $visit($here)->assertOk();
    signIn($this->user);
    $there = app('session')->getId();
    $visit($there)->assertOk();

    app('auth')->forgetGuards();
    $this->withCookie(app('session')->getName(), $here);
    sendForm('password', ['current_password' => 'password', 'password' => 'a-new-Password-1', 'password_confirmation' => 'other'])->assertSessionHasErrorsIn('password', ['password']);
    app('auth')->forgetGuards();
    sendForm('password', ['current_password' => 'password', 'password' => 'a-new-Password-1', 'password_confirmation' => 'a-new-Password-1'])->assertSessionHasNoErrors();

    expect(Hash::check('a-new-Password-1', $this->user->fresh()->password))->toBeTrue();
    $visit($here)->assertOk();
    $visit($there)->assertRedirect(route('login'));
});

it('deletes the account and leaves its orders', function () {
    $order = placedOrder(['userId' => $this->user->id]);
    sendForm('delete', ['current_password' => 'wrong'])->assertSessionHasErrorsIn('delete', ['current_password']);
    expect($this->user->fresh())->not->toBeNull();

    sendForm('delete', ['current_password' => 'password'], 'uk')->assertRedirect(url('/uk'));

    $this->assertGuest();
    expect(User::query()->find($this->user->id))->toBeNull()->and($order->fresh())->user_id->toBeNull()->phone->toBe('+380671234567');
});

it('refuses to delete the last super admin', function () {
    Role::findOrCreate('super-admin');
    $this->user->assignRole('super-admin');

    sendForm('delete', ['current_password' => 'password'])->assertSessionHasErrorsIn('delete', ['current_password']);

    $this->assertAuthenticated();
    expect($this->user->fresh())->not->toBeNull();
});

it('asks for the password, and counts wrong ones', function () {
    foreach (['email', 'password', 'delete'] as $form) {
        sendForm($form, ['email' => 'new@example.com', 'password' => 'a-new-Password-1', 'password_confirmation' => 'a-new-Password-1'])->assertSessionHasErrorsIn($form, ['current_password']);
    }

    foreach (range(1, 5) as $try) {
        sendForm('delete', ['current_password' => 'wrong']);
    }

    sendForm('delete', ['current_password' => 'password'])->assertSessionHasErrorsIn('delete', ['current_password']);
    expect($this->user->fresh())->not->toBeNull();
});

it('takes ten forms a minute', function () {
    foreach (range(1, 10) as $try) {
        sendForm('details', ['name' => 'Vira'])->assertRedirect();
    }

    sendForm('details', ['name' => 'Vira'])->assertTooManyRequests();
});

it('refuses a form without a token', function () {
    $this->app['env'] = 'local';

    sendForm('details', ['name' => 'Another'])->assertStatus(419);
    expect($this->user->fresh()->name)->toBe('Vira Buyer');
});

it('refuses a guest', function (string $form) {
    auth()->logout();

    sendForm($form, ['name' => 'Another'])->assertRedirect(route('login'));
})->with(['details', 'email', 'password', 'confirm', 'delete']);

it('sends the letter within the limits', function () {
    Notification::fake();
    $this->user->forceFill(['email_verified_at' => null])->save();

    sendForm('confirm')->assertRedirect(url('/account'))->assertSessionHasNoErrors();
    Notification::assertCount(1);
    $this->get('/account')->assertSee('sent');

    foreach (range(1, 12) as $try) {
        $this->travel(61)->seconds();
        $last = sendForm('confirm');
    }
    $last->assertSessionHasErrorsIn('confirm', ['email']);
    expect(count(Notification::sentNotifications()[User::class][$this->user->id] ?? []))->toBeLessThan(12);
});

it('sends no letter to an email that is confirmed', function () {
    Notification::fake();

    sendForm('confirm')->assertRedirect(url('/account'));
    Notification::assertNothingSent();
});

it('leaves the link that confirms the email its own limit', function () {
    config(['hata.panel.registration_confirms_email' => true]);
    $this->user->forceFill(['email_verified_at' => null])->save();

    foreach (range(1, 7) as $time) {
        sendForm('details', ['name' => 'Vira'])->assertRedirect(url('/account/details'));
    }

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $this->user->id, 'hash' => sha1('vira@example.com')]))->assertRedirect();
    expect($this->user->fresh()->hasVerifiedEmail())->toBeTrue();

    foreach (range(8, 10) as $time) {
        sendForm('details', ['name' => 'Vira'])->assertRedirect();
    }
    sendForm('details', ['name' => 'Vira'])->assertTooManyRequests();
});

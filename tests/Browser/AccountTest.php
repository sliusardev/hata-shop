<?php

use App\Models\User;
use Hata\Hata;
use HataShop\Models\Customer;

beforeEach(function () {
    useLanguages('en', 'uk');
    Hata::features()->switch(['customer-accounts' => true]);
    $this->user = User::factory()->create(['name' => 'Vira Buyer', 'email' => 'vira@example.com']);
    $this->product = product('Oats', category('Food'), [], [['price' => '10', 'units' => 10], ['price' => '20', 'units' => 25], ['price' => '30', 'units' => 50]]);
    $this->actingAs($this->user);
});

it('puts an order into the cart again, beside what is there, without what is gone', function () {
    [$small, $middle, $large] = $this->product->variants->all();
    placedOrder(['userId' => $this->user->id, 'items' => [['id' => $small->id, 'qty' => 2], ['id' => $middle->id, 'qty' => 1], ['id' => $large->id, 'qty' => 3]], 'seenTotal' => $small->price()->times(13)]);
    $middle->delete();
    $large->update(['is_active' => false]);

    $page = visit('/account')->assertNoJavaScriptErrors();
    $page->assertNoAccessibilityIssues();
    $this->withCart($page, [$small->id => 1], '/account');
    $page->click('[data-shop-again]');
    $this->waitUntil($page, 'location.pathname === "/cart" && document.querySelector("[data-shop-status]")?.textContent.includes("no longer available")');

    expect($page->script('JSON.parse(localStorage.getItem("hata-shop")).items'))->toBe([['id' => $small->id, 'qty' => 3]]);
});

it('shows the fields of the chosen delivery, and an order', function () {
    $order = placedOrder(['userId' => $this->user->id]);
    $page = visit("/account/{$order->number}")->assertNoJavaScriptErrors();
    $page->assertNoAccessibilityIssues();

    $page->navigate('/account/details');
    $page->assertNoAccessibilityIssues();
    $shown = '[...document.querySelectorAll("[data-shop-method]")].filter((group) => !group.hidden).map((group) => group.dataset.shopMethod).join()';
    $this->waitUntil($page, "{$shown} === 'nova-poshta'");
    $page->click('input[value="ukrposhta"]');
    $this->waitUntil($page, "{$shown} === 'ukrposhta'");
    $page->fill('[name="delivery[ukrposhta][city]"]', 'Lviv')->click('#shop-account-details [type=submit]');
    $this->waitUntil($page, 'document.body?.textContent.includes("Saved")');

    expect(Customer::of($this->user)->only(['delivery_method', 'delivery']))->toBe(['delivery_method' => 'ukrposhta', 'delivery' => ['city' => 'Lviv']]);
});

it('says what is wrong under the field of the form that was sent', function () {
    $page = visit('/account/details')->assertNoJavaScriptErrors();
    $page->fill('#shop-account-details-phone', '12')->click('#shop-account-details [type=submit]');
    $this->waitUntil($page, 'document.querySelector("#shop-account-details-phone-error")?.textContent.includes("looks wrong")');
    expect($page->script('document.querySelector("#shop-account-details-phone").value'))->toBe('12');
    $page->assertNoAccessibilityIssues();

    $page->script('document.querySelector(".shop-account-delete").open = true');
    $page->fill('#shop-account-delete-current-password', 'wrong')->click('#shop-account-delete [type=submit]');
    $this->waitUntil($page, 'document.querySelector(".shop-account-delete[open] .shop-error") !== null');
    expect($this->user->fresh())->not->toBeNull();
});

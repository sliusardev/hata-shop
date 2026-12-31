<?php

use HataShop\Models\Order;

const CART_ITEMS = '(JSON.parse(localStorage.getItem("hata-shop") || "{}").items || []).map((item) => item.id + "x" + item.qty).join()';

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10], ['price' => '99.99', 'units' => 25]]);
    [$this->small, $this->large] = $this->product->variants->all();
    $this->path = parse_url($this->product->publicUrl(), PHP_URL_PATH);
});

it('adds a variant, counts it in every tab and orders it', function () {
    $page = visit($this->path)->assertNoJavaScriptErrors();
    // another document of the same browser hears of the change as another tab does
    $page->script('(() => { const frame = document.createElement("iframe"); frame.id = "tab"; frame.src = location.pathname; document.body.append(frame); })()');
    $this->waitUntil($page, 'document.querySelector("#tab").contentDocument?.querySelector("[data-shop-count]")?.textContent === "0"');

    $page->click('.shop-buy [data-shop-step="1"]')->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "2"');
    $this->waitUntil($page, 'document.querySelector("#tab").contentDocument.querySelector("[data-shop-count]").textContent === "2"');
    expect($page->script(CART_ITEMS))->toBe("{$this->small->id}x2");

    $page->navigate('/cart/checkout');
    $this->waitUntil($page, 'document.querySelector("[data-shop-total]").textContent.includes("241")');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '067 123 45 67')->click('[data-shop-form] [type=submit]');
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');

    expect($page->script(CART_ITEMS))->toBe('')
        ->and(Order::query()->with('items')->sole()->items[0]->quantity)->toBe(2);
});

it('changes and removes lines, and keeps the focus where it was', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->waitUntil($page, '!document.querySelector("[data-shop-empty]").hidden');
    $this->withCart($page, [$this->small->id => 1, $this->large->id => 1], '/cart');
    $this->waitUntil($page, 'document.querySelectorAll("[data-shop-line]").length === 2');

    $line = "[data-shop-line=\"{$this->small->id}\"]";
    $page->click("{$line} [data-shop-step=\"1\"]");
    $this->waitUntil($page, 'document.querySelector("[data-shop-total]").textContent.includes("340.99")');
    expect($page->script("document.activeElement.matches('{$line} [data-shop-step=\"1\"]')"))->toBeTrue();

    $page->click("{$line} [data-shop-remove]");
    $this->waitUntil($page, 'document.querySelectorAll("[data-shop-line]").length === 1');
    expect($page->script(CART_ITEMS))->toBe("{$this->large->id}x1");
});

it('counts every press while the answers are slow', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->small->id => 1], '/cart');
    $this->waitUntil($page, 'document.querySelectorAll("[data-shop-line]").length === 1');
    $page->script('(() => { const send = window.fetch; window.fetch = async (...of) => { const answer = await send(...of); await new Promise((done) => setTimeout(done, 400)); return answer; }; const press = () => document.querySelector("[data-shop-line] [data-shop-step=\"1\"]").click(); press(); setTimeout(press, 450); setTimeout(press, 1000); })()');
    $this->waitUntil($page, 'document.querySelector("[data-shop-total]").textContent.includes("482")');

    expect($page->script(CART_ITEMS))->toBe("{$this->small->id}x4");
});

it('drops what is no longer sold and says so', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->large->update(['is_active' => false]);
    $this->withCart($page, [$this->small->id => 1, $this->large->id => 3], '/cart');
    $this->waitUntil($page, 'document.querySelector("[data-shop-status]").textContent.includes("no longer available")');

    expect($page->script(CART_ITEMS))->toBe("{$this->small->id}x1")
        ->and($page->script('document.querySelectorAll("[data-shop-line]").length'))->toBe(1);
});

it('takes a storage with garbage for an empty cart', function (string $stored) {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $page->script('localStorage.setItem("hata-shop", '.json_encode($stored).')');
    $page->navigate($this->path);
    $page->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "1"');
    $page->assertNoJavaScriptErrors();
})->with(['x{', 'null', '{"items":5}', '{"items":[null,1,{"id":"a","qty":1},{"id":1,"qty":-2},{"id":[1],"qty":{}}]}']);

it('works while the storage is blocked', function () {
    $page = visit($this->path)->assertNoJavaScriptErrors();
    $this->withInitScript($page, 'for (const name of ["localStorage", "sessionStorage"]) Object.defineProperty(window, name, { get() { throw new DOMException("blocked", "SecurityError"); } });');
    $page->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "1"');
    $page->assertNoJavaScriptErrors();
});

it('has no accessibility issues in the cart', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->small->id => 1], '/cart');
    $this->waitUntil($page, 'document.querySelector("[data-shop-line]") !== null');
    $page->assertNoAccessibilityIssues();
});

it('shows the cart at a glance under the mouse, the last added first', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->small->id => 1, $this->large->id => 1], $this->path);
    $page->script('(() => { window.asked = 0; const send = window.fetch; window.fetch = (...of) => { window.asked++; return send(...of); }; })()');
    $open = 'document.querySelector("[data-shop-panel]").hidden === false';
    expect($page->script('document.querySelector("[data-shop-panel]").hidden'))->toBeTrue();

    $page->hover('.shop-cart-link > a');
    $this->waitUntil($page, $open);
    expect($page->script('[...document.querySelectorAll("[data-shop-panel] [data-shop-line]")].map((line) => Number(line.dataset.shopLine))'))->toBe([$this->large->id, $this->small->id]);
    $this->waitUntil($page, 'document.querySelector("[data-shop-panel]").getAnimations().length === 0');
    // the trail of Hata's built-in layout has a contrast of 4.41, which is not this panel's
    $page->script('document.querySelector("[data-test=breadcrumbs]").remove()');
    $page->assertNoAccessibilityIssues();

    // the mouse goes into the panel: it stays, and its buttons work
    $page->click("[data-shop-panel] [data-shop-line=\"{$this->small->id}\"] [data-shop-remove]");
    $this->waitUntil($page, 'document.querySelectorAll("[data-shop-panel] [data-shop-line]").length === 1');
    expect($page->script($open))->toBeTrue();

    $page->hover('.shop-variants');
    $this->waitUntil($page, 'document.querySelector("[data-shop-panel]").hidden');
    $page->hover('.shop-cart-link > a');
    $this->waitUntil($page, $open);
    // the first look and the removal; the second look had nothing new to ask
    expect($page->script('window.asked'))->toBe(2);

    $page->click('.shop-cart-link > a');
    $this->waitUntil($page, 'location.pathname === "/cart"');
});

it('shows the cart for a while after adding', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->small->id => 1, $this->large->id => 1], $this->path);
    $page->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-panel]").hidden === false');
    expect($page->script('document.querySelector("[data-shop-panel] [data-shop-line] input").value'))->toBe('2')
        ->and($page->script(CART_ITEMS))->toBe("{$this->large->id}x1,{$this->small->id}x2");

    // five seconds, as long as one wait may take: so in two
    $page->script('setTimeout(() => { window.later = true; }, 2500)');
    $this->waitUntil($page, 'window.later === true');
    expect($page->script('document.querySelector("[data-shop-panel]").hidden'))->toBeFalse();
    $this->waitUntil($page, 'document.querySelector("[data-shop-panel]").hidden');
    $page->assertNoJavaScriptErrors();
});

it('keeps what is added while the storage is full, until another tab changes the cart', function () {
    $page = visit($this->path)->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->large->id => 1], $this->path);
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "1"');
    $page->script('(() => { Storage.prototype.setItem = () => { throw new DOMException("full", "QuotaExceededError"); }; })()');

    $page->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "2"');

    $page->script('window.dispatchEvent(new StorageEvent("storage", { key: "hata-shop" }))');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "1"');
});

it('takes the stored cart, not an older one kept in memory, when the page comes back', function () {
    $page = visit($this->path)->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->large->id => 1], $this->path);
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "1"');
    $page->script('(() => { Storage.prototype.setItem = () => { throw new DOMException("full", "QuotaExceededError"); }; })()');
    $page->click('[data-shop-add]');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "2"');

    $page->script('(() => { localStorage.removeItem("hata-shop"); window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true })); })()');
    $this->waitUntil($page, 'document.querySelector("[data-shop-count]").textContent === "0"');
});

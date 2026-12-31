<?php

use App\Models\User;
use Hata\Analytics\Tracker;
use Hata\Contracts\BotCheck;
use Hata\Hata;
use HataShop\Models\Customer;
use HataShop\Models\Order;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Pest\Browser\Api\AwaitableWebpage;

const SUBMIT = '[data-shop-form] [type=submit]';
const STATUS = 'document.querySelector("[data-shop-form] [data-shop-status]").textContent';

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10], ['price' => '99.99', 'units' => 25]]);
    [$this->small, $this->large] = $this->product->variants->all();
    $this->path = parse_url($this->product->publicUrl(), PHP_URL_PATH);
});

function checkout(): AwaitableWebpage
{
    $page = visit('/cart/checkout')->assertNoJavaScriptErrors();
    test()->withCart($page, [test()->small->id => 1], '/cart/checkout');
    test()->waitUntil($page, 'document.querySelector("[data-shop-total]").textContent.includes("120.5")');

    return $page;
}

it('buys one at once and leaves the cart alone', function () {
    $page = visit('/cart')->assertNoJavaScriptErrors();
    $this->withCart($page, [$this->large->id => 4], $this->path);
    $page->click('.shop-buy [data-shop-step="1"]')->click('[data-shop-buy]');
    $this->waitUntil($page, 'document.querySelector("dialog[open] [data-shop-total]")?.textContent.includes("241")');
    $page->assertNoAccessibilityIssues();
    $page->fill('#shop-quick-name', 'Ann Buyer')->fill('#shop-quick-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');

    expect($page->script('JSON.parse(localStorage.getItem("hata-shop")).items'))->toBe([['id' => $this->large->id, 'qty' => 4]])
        ->and(Order::query()->sole()->source)->toBe('quick');
});

it('shows the new price and waits for a second press', function () {
    $page = checkout();
    $this->small->update(['price' => '130']);
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, STATUS.'.includes("have changed") && document.querySelector("[data-shop-total]").textContent.includes("130")');
    expect(Order::query()->count())->toBe(0);

    $page->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');
    expect(Order::query()->sole()->total)->toBe('130.00');
});

it('makes one order of a double click', function () {
    $page = checkout();
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567');
    $page->script('(() => { const button = document.querySelector("[data-shop-form] [type=submit]"); button.click(); button.click(); })()');
    $this->waitUntil($page, 'document.body?.textContent.includes("is placed")');

    expect(Order::query()->count())->toBe(1);
});

it('sends the same key after an answer that was lost', function () {
    $page = checkout();
    // the first order is stored, but its answer never arrives
    $page->script('(() => { const send = window.fetch; let lost = false; window.fetch = async (url, options) => { const answer = await send(url, options); if (!lost && String(url).includes("/orders")) { lost = true; throw new TypeError("lost"); } return answer; }; })()');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, STATUS.'.includes("was not sent")');
    $page->fill('#shop-cart-phone', '0501112233')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');

    expect(Order::query()->sole()->phone)->toBe('+380501112233');
});

it('keeps what the buyer typed and goes to the first wrong field', function () {
    $page = checkout();
    $page->fill('#shop-cart-phone', '12')->fill('#shop-cart-comment', 'Ring twice')->click(SUBMIT);
    $this->waitUntil($page, 'document.activeElement.id === "shop-cart-name"');

    expect($page->script('[...document.querySelectorAll("[aria-invalid]")].map((field) => field.name + ": " + document.getElementById(field.getAttribute("aria-describedby")).textContent).join("; ")'))
        ->toBe('name: Enter your name; phone: Check the phone: it looks wrong')
        ->and($page->script('document.querySelector("#shop-cart-comment").value'))->toBe('Ring twice');
    $page->assertNoAccessibilityIssues();
});

it('chooses a city and a branch by the keyboard, or takes what is typed', function () {
    $city = '8d5a980d-391c-11dd-90d9-001a92567626';
    Http::fake(fn ($request) => Http::response(['success' => true, 'data' => $request['calledMethod'] === 'getWarehouses'
        ? [['Number' => '5', 'Description' => 'Branch 5'], ['Number' => '6', 'Description' => 'Branch 6']]
        : [['Addresses' => [['Present' => 'Kyiv', 'DeliveryCity' => $city, 'Warehouses' => 9]]]]]));
    $page = checkout();
    $list = fn (string $field): string => "document.querySelector('#shop-cart-nova-poshta-{$field}-options:not([hidden]) li') !== null";

    $page->typeSlowly('#shop-cart-nova-poshta-city', 'ky');
    $this->waitUntil($page, $list('city'));
    $page->keys('#shop-cart-nova-poshta-city', ['ArrowDown', 'Enter']);
    $page->click('#shop-cart-nova-poshta-branch');
    $this->waitUntil($page, $list('branch'));
    $page->keys('#shop-cart-nova-poshta-branch', ['ArrowDown', 'ArrowDown', 'Enter']);
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("is placed")');
    expect(Order::query()->sole()->delivery)->toBe(['city' => 'Kyiv', 'branch' => 'Branch 6']);

    $page = checkout();
    $page->click('input[value="ukrposhta"]')->fill('#shop-cart-ukrposhta-city', 'Lviv')->fill('#shop-cart-ukrposhta-address', '79000');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 2 is placed")');
    expect(Order::query()->latest('id')->first()->delivery)->toBe(['city' => 'Lviv', 'address' => '79000']);
});

it('sends a new quantity at once, but shows a new price or missing goods first', function () {
    $page = checkout();
    $this->withCart($page, [$this->small->id => 1, $this->large->id => 1], '/cart/checkout');
    $this->waitUntil($page, 'document.querySelectorAll("[data-shop-line]").length === 2');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567');
    $press = '(() => { document.querySelector("[data-shop-line=\"'.$this->small->id.'\"] [data-shop-step=\"1\"]").click(); document.querySelector("[data-shop-form] [type=submit]").click(); })()';

    $this->small->update(['price' => '900']);
    $page->script($press);
    $this->waitUntil($page, STATUS.'.includes("have changed") && document.querySelector("[data-shop-total]").textContent.replace(/\\D/g, "").includes("189999")');

    $this->large->update(['is_active' => false]);
    $page->script($press);
    $this->waitUntil($page, STATUS.'.includes("have changed") && document.querySelectorAll("[data-shop-line]").length === 1');
    expect(Order::query()->count())->toBe(0);

    $page->script($press);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');
    expect(Order::query()->sole()->total)->toBe('3600.00');
});

it('says what is wrong when there is nothing to show', function () {
    $outside = '[...document.querySelectorAll("[data-shop-status]")].find((place) => !place.closest("[hidden]")).textContent';
    $page = checkout();
    $this->small->update(['is_active' => false]);
    $page->navigate('/cart/checkout');
    $this->waitUntil($page, $outside.'.includes("no longer available")');

    $this->withCart($page, [$this->large->id => 1], '/cart/checkout');
    $this->withInitScript($page, 'const send = window.fetch; window.fetch = (url, options) => String(url).includes("/quote") ? Promise.reject(new TypeError("down")) : send(url, options);');
    $this->waitUntil($page, $outside.'.includes("could not be counted")');
});

it('keeps what was put in the cart while the order was on its way', function () {
    $page = checkout();
    $items = json_encode(json_encode(['v' => 1, 'items' => [['id' => $this->small->id, 'qty' => 3], ['id' => $this->large->id, 'qty' => 1]]]));
    $page->script('(() => { const send = window.fetch; window.fetch = async (url, options) => { const answer = await send(url, options); if (String(url).includes("/orders")) localStorage.setItem("hata-shop", '.$items.'); return answer; }; })()');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');

    expect($page->script('JSON.parse(localStorage.getItem("hata-shop")).items'))->toBe([['id' => $this->small->id, 'qty' => 2], ['id' => $this->large->id, 'qty' => 1]]);
});

it('closes "Buy now" on a page the browser brings back', function () {
    $page = visit($this->path)->assertNoJavaScriptErrors();
    $page->click('[data-shop-buy]');
    $this->waitUntil($page, 'document.querySelector("dialog[open] [data-shop-line]") !== null');
    $page->script('window.dispatchEvent(new PageTransitionEvent("pageshow", { persisted: true }))');
    $this->waitUntil($page, 'document.querySelector("dialog[open]") === null');
});

it('orders the same goods anew when the lost answer is hours old', function () {
    $page = checkout();
    $page->script('(() => { const send = window.fetch; let lost = false; window.fetch = async (url, options) => { const answer = await send(url, options); if (!lost && String(url).includes("/orders")) { lost = true; throw new TypeError("lost"); } return answer; }; })()');
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, STATUS.'.includes("was not sent")');
    Order::query()->sole()->update(['status' => 'completed']);

    $page->script('(() => { const now = Date.now; Date.now = () => now() + 4 * 3600 * 1000; })()');
    $page->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 2 is placed")');

    expect(Order::query()->count())->toBe(2);
});

it('fills in what the shop knows of a signed-in buyer, and nothing over what was typed', function () {
    Hata::features()->switch(['customer-accounts' => true]);
    $user = User::factory()->create(['name' => 'Vira Buyer', 'email' => 'vira@example.com']);
    Customer::of($user)->fill(['phone' => '+380671234567', 'delivery_method' => 'ukrposhta', 'delivery' => ['city' => 'Lviv', 'address' => '79000']])->save();
    $this->actingAs($user);
    $value = fn (string $field): string => "document.querySelector('#shop-cart-{$field}').value";

    $page = checkout();
    $this->waitUntil($page, $value('phone').' === "+380671234567"');
    expect($page->script("[{$value('name')}, {$value('email')}, {$value('ukrposhta-city')}, {$value('ukrposhta-address')}]"))->toBe(['Vira Buyer', 'vira@example.com', 'Lviv', '79000'])
        ->and($page->script('document.querySelector("[name=delivery_method]:checked").value + document.querySelector("[data-shop-method=ukrposhta]").hidden'))->toBe('ukrposhtafalse');

    // the answer comes after the buyer has begun
    $this->withInitScript($page, 'const send = window.fetch; window.fetch = async (url, options) => { if (String(url).includes("/buyer")) await new Promise((go) => { window.goOn = go; }); return send(url, options); };');
    $page->navigate('/cart/checkout');
    $this->waitUntil($page, 'typeof window.goOn === "function"');
    $page->fill('#shop-cart-name', 'Ann')->script('window.goOn()');
    $this->waitUntil($page, $value('phone').' === "+380671234567"');
    expect($page->script($value('name')))->toBe('Ann');
});

it('asks for a new answer after a refused attempt, so a second press goes through', function () {
    // stands in for Cloudflare: no answer at first, one once the page asks for a new one
    app()->instance(BotCheck::class, new class implements BotCheck
    {
        public function isActive(): bool
        {
            return true;
        }

        public function widget(string $action): Htmlable
        {
            return new HtmlString('<input type="hidden" name="_bot_check"><script>document.addEventListener("hata-bot-check-reset", (event) => { event.target.querySelector("[name=_bot_check]").value = "ok"; });</script>');
        }

        public function snippet(string $action): string
        {
            return '';
        }

        public function passes(Request $request): bool
        {
            return $request->input('_bot_check') === 'ok';
        }
    });
    config(['hata-shop.bot_check' => true]);

    $page = checkout();
    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.querySelector("[data-shop-error=_bot_check]").textContent !== ""');
    expect(Order::query()->count())->toBe(0);

    $page->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("Order No. 1 is placed")');
});

const EVENTS = 'JSON.parse(localStorage.getItem("events") || "[]").map(([name, data]) => name + ":" + data.items.map((item) => item.quantity + "x" + item.item_id).join("+")).join(" ")';

it('tells the trackers what was seen, added, checked out and bought, the purchase once', function () {
    config(['hata.analytics.consent' => false]);
    Hata::trackers()->add(Tracker::make('record')->start('void 0')
        ->event('function(name,data){const all=JSON.parse(localStorage.getItem("events")||"[]");all.push([name,data]);localStorage.setItem("events",JSON.stringify(all));}'));
    $id = $this->small->id;

    $page = visit($this->path)->assertNoJavaScriptErrors();
    $this->waitUntil($page, EVENTS." === 'view_item:1x{$id}'");

    $page->click('.shop-buy [data-shop-step="1"]')->click('[data-shop-add]');
    $this->waitUntil($page, EVENTS." === 'view_item:1x{$id} add_to_cart:2x{$id}'");

    $page->script('localStorage.removeItem("events")');
    $page->navigate('/cart/checkout');
    $this->waitUntil($page, EVENTS." === 'begin_checkout:2x{$id}'");

    $page->fill('#shop-cart-name', 'Ann Buyer')->fill('#shop-cart-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("is placed") && '.EVENTS." === 'begin_checkout:2x{$id} purchase:2x{$id}'");

    $page->script('window.gone = true; location.reload()');
    $this->waitUntil($page, '!window.gone && document.readyState === "complete"');
    expect($page->script(EVENTS))->toBe("begin_checkout:2x{$id} purchase:2x{$id}");
});

it('tells of "Buy now" as a checkout and a purchase of its one variant', function () {
    config(['hata.analytics.consent' => false]);
    Hata::trackers()->add(Tracker::make('record')->start('void 0')
        ->event('function(name,data){const all=JSON.parse(localStorage.getItem("events")||"[]");all.push([name,data]);localStorage.setItem("events",JSON.stringify(all));}'));
    $id = $this->small->id;

    $page = visit($this->path)->assertNoJavaScriptErrors();
    $page->click('[data-shop-buy]');
    $this->waitUntil($page, EVENTS." === 'view_item:1x{$id} begin_checkout:1x{$id}'");
    $page->fill('#shop-quick-name', 'Ann Buyer')->fill('#shop-quick-phone', '0671234567')->click(SUBMIT);
    $this->waitUntil($page, 'document.body?.textContent.includes("is placed") && '.EVENTS." === 'view_item:1x{$id} begin_checkout:1x{$id} purchase:1x{$id}'");
});

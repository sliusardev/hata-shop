# Online payment in the shop (release 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A buyer pays an order online through any Hata payment gateway, at checkout or after the manager confirms.

**Architecture:** Each gateway is a `PaymentMethod` worked out when the registry is read. `Order` is Hata's `Payable`; only `Cashier` writes money, and what an order owes is derived from its payments by one class, `OrderPayments`, which every page, filter and action asks.

**Tech Stack:** PHP 8.4, Laravel 13, Hata (`Hata\Payments`, `Hata\Outbox`), Pest + Testbench.

**Spec:** `docs/superpowers/specs/2026-12-29-online-payment-design.md`; read with `hata/docs/specs/payments.md`.

## Global Constraints

- `sliusardev/hata` `^0.54.1`. A gap found in Hata is fixed in Hata.
- `Cashier` is the only writer of payments; a service is never called inside a database transaction.
- No service's name in the shop's code; no query at boot for payments; no new query per catalogue page view (the gateways are cached).
- A failed payment never loses or refuses an order.
- Views make no query; the order list costs a fixed number of queries more.
- Every translation key in `resources/lang/{en,uk}` in the same commit; the specs in `docs/specs/` change with the code.
- Artisan output and code in English. Merge, push and tag only on the owner's yes. `php artisan migrate` in nyam-nyam only on the owner's word.
- hata-shop's vendor holds a copy of Hata: until v0.54.1 is tagged, link `vendor/sliusardev/hata` to `../hata` for test runs.

## Review Focus

1. A refunded order is never asked to pay again, by page, letter or button (Task 2 `it asks for nothing after a refund`).
2. The same order key sent twice gives one payment (Task 2 `it keeps one payment for a repeated order`).
3. A payment service that throws at checkout: the buyer still gets the thank-you page (Task 2 `it keeps the order when the service fails`).
4. Goods lowered to what is already paid leave no open payment for the difference (Task 3 `it cancels the difference that is no longer owed`).
5. A status moved back and forth, or a repeated `PaymentChanged`, sends each letter once (Task 3 `it sends each payment letter once`).

---

### Task 1: Hata v0.54.1

**Repo:** `~/Herd/hata`, branch `logo-only` (the logo without the name is committed there, `d5851ab7`).

**Files:**
- Modify: `src/Outbox/OutgoingMessage.php`, `src/Models/OutgoingSetting.php`, `docs/specs/outbox.md`, the website's outbox guide, `docs/roadmap.md` if it lists releases
- Test: `tests/Feature/Outbox/OutboxRegistryTest.php`, `tests/Feature/Admin/AppearanceSettingsPageTest.php` (or the file that holds the Appearance tests)

**Interfaces:**
- Produces: `OutgoingMessage::startsActive(): bool`, default `static::audience() === Audience::Team`; used by `OutgoingSetting::sync()` and `::for()`.

- [ ] **Step 1:** Tests: `it switches a buyer's message on at the start when it says so` (a fixture with `startsActive()` true: `OutgoingSetting::for($key)->is_active` is true, and after `sync()` the row's is true; an ordinary customer message stays false; a stored "off" row stays off). `it shows the logo without the name` (setting on and a stored logo: the sidebar brand has no name text and keeps the `alt`; setting on without a logo: the name stays). The logo test is written only after the owner has seen the toggle.
- [ ] **Step 2:** Run them; the first fails on the missing method.
- [ ] **Step 3:** Add the method and use it in both places.
- [ ] **Step 4:** `composer test` passes.
- [ ] **Step 5:** Commit; ask the owner, then merge, push, tag `v0.54.1`.

---

### Task 2: Methods, the order's payments, paying at checkout

**Repo:** `~/Herd/hata-shop`, branch `online-payment`.

**Files:**
- Create: `src/Payment/{OnlineMethod,Gateways,PaymentMoment,OrderPayments,OrderPaymentState}.php`, `database/migrations/2026_12_29_000015_give_shop_orders_a_payment_moment.php`
- Modify: `src/Payment/{PaymentMethod,PaymentMethods}.php`, `src/Models/Order.php`, `src/Actions/PlaceOrder.php`, `src/Http/Controllers/OrderController.php`, `src/Pages/ShopPaymentSettingsPage.php`, `src/HataShopServiceProvider.php`, `composer.json`, `docs/specs/{delivery-payment,settings,cart-checkout,orders}.md`
- Test: `tests/Feature/{OnlineMethodTest,OrderPaymentsTest,CheckoutPaymentTest}.php`

**Interfaces:**
- `enum PaymentMoment: string { case AtCheckout = 'checkout'; case AfterConfirmation = 'confirmation'; }`
- `Gateways::all(): list<array{id:int, name:string, type:string, active:bool, test:bool}>`: `Cache::memo()->rememberForever('hata-shop:gateways', …)`, forgotten on `PaymentGateway` `saved` and `deleted`; `[]` while the table is missing.
- `OnlineMethod extends PaymentMethod`: key `online-{id}`; `when(): PaymentMoment` (setting `when`, default checkout). Name: setting `shop_payment_{key}_name` → `hata-shop.payment_names.{key}` (`array`, per language), empty → `shop.payment.online.label` with `:service` = the provider's label.
- `PaymentMethod::isOffered(): bool` (true); `OnlineMethod`: ticked aside, gateway active, provider installed and `supports(Shop::currency())`, feature `payments` on, not (production and test gateway). `PaymentMethods::enabled()` keeps only offered ones.
- `PaymentMethods::extraEntries()` yields an `OnlineMethod` per gateway and calls its setting definitions once per key (`SiteSettings::define()` after boot applies at once). `labelOf()` of a gone `online-*` key → `shop.payment.online.gone` ("Online payment").
- `Order implements Payable`, `use HasPayments`; column `payment_moment` `string(20)` nullable, written by `PlaceOrder` (and its corrections) from the method. `paymentReturnUrl()` is `ShopPages::thanksUrl()`; description "Order :number"; lines from the items.
- `enum OrderPaymentState: string { NeedsCheck, Refunded, PartlyRefunded, Overpaid, Paid, PartlyPaid, Awaiting }` (snake_case values).
- `OrderPayments`:
  - `state(Order $order): ?OrderPaymentState`: null for an offline method with no payment.
  - `paid(Order $order): int` (taken less refunds, minor), `owed(Order $order): int` (0 unless Awaiting or PartlyPaid).
  - `request(Order $order): ?Payment`: `Cashier::request(…, PaymentMode::Charge)` only when `owed() > 0` and the gateway still exists. Throws `PaymentFailed`.
  - `sync(Order $order): void`: an open payment follows the total and the method; nothing owed or another gateway → `Cashier::cancel()`.
  - `start(Order $order): ?string`: the provider's address for a `Redirect`, `hata_payment_url()` for a form or view, null when nothing can be started (never throws; reports).
  - All read `payments.attempts`, eager loaded where a list calls them.

**State rule** (first that fits; only payments in the order's currency that `countsAsMoney()`; taken = Σ`captured_amount`, refunded = Σ`refunded_amount`):

```
any flag                               -> NeedsCheck
refunded > 0 && taken-refunded < total -> taken-refunded == 0 ? Refunded : PartlyRefunded
taken-refunded > total                 -> Overpaid
taken-refunded == total                -> Paid
taken > 0                              -> PartlyPaid
online method                          -> Awaiting
else                                   -> null
```

- [ ] **Step 1:** `OnlineMethodTest`: a gateway is listed as `online-{id}` with the default name; `it offers it only when it can take money` (dataset: inactive, unknown type, feature off, test in production, unticked); settings saved on the page come back per language; `it asks nothing of the database twice` (second read of methods makes no query).
- [ ] **Step 2:** `OrderPaymentsTest`: one case per state line, plus `it asks for nothing after a refund` (owed 0, `request()` null).
- [ ] **Step 3:** `CheckoutPaymentTest` with the test provider: at checkout the answer's `url` is the payment's page and one payment of the order's total exists; a fake provider returning `Redirect` gives its address; `it keeps the order when the service fails` (201, thank-you url); `it keeps one payment for a repeated order`; a repeat with another method cancels the old payment; a suspect order gets no payment; after-confirmation gets none; the payment exists when `OrderPlaced` fires.
- [ ] **Step 4:** Run; they fail.
- [ ] **Step 5:** Implement. In `PlaceOrder`, `request()` runs after the transaction, before `OrderPlaced`, rescued; the controller calls `start()` for an at-checkout order that owes. The settings card of an online method: name (translatable), instructions, `Select` `when` preset to checkout; a link to "Payment gateways" when there is none.
- [ ] **Step 6:** The three test files and `tests/Feature/{PlaceOrder,OrderEndpoint,Payment,ShopSettingsPage,CatalogueCost,ProductPage}Test.php` pass.
- [ ] **Step 7:** Commit.

---

### Task 3: Confirmation, messages, and "Pay" for the buyer

**Files:**
- Create: `src/Actions/{SendPaymentLink,FollowOrderStatus}.php`, `src/Messages/{OrderPaymentDue,OrderPaid}.php`, `src/Listeners/RecordPayment.php`, `resources/views/mail/shop-order-{payment,paid}/…`
- Modify: `src/Messages/{OrderMessage,OrderForTeam,OrderForCustomer}.php`, `src/Actions/{ChangeOrderGoods,EraseOrderBuyer}.php` (only if a test asks), `src/Resources/OrderResource.php` (the status closure), `src/Support/{ShopPages,AccountPages}.php`, `resources/views/site/{thanks,account/order}.blade.php`, `resources/views/site/partials/payment.blade.php`, the history partial, `docs/specs/{messages,account,orders}.md`
- Test: `tests/Feature/{PaymentLifecycleTest,PaymentPagesTest}.php`

**Interfaces:**
- Consumes: `OrderPayments` from Task 2.
- `SendPaymentLink::handle(Order $order, ?int $userId): string`: requests the payment, sends `OrderPaymentDue` when there is an email, records `OrderEvent::PAYMENT_LINK`, returns the page's address. Throws `PaymentFailed`.
- `FollowOrderStatus::handle(Order $order, OrderStatus $from, ?int $userId): ?string`: called after a successful change. Leaving `new` for confirmed, shipped or completed, with something owed, no `PAYMENT_LINK` event yet, and (moment after-confirmation or no payment of the order has an attempt) → `SendPaymentLink`. To cancelled → cancel open payments. Returns the warning for the manager (no email: copy the link; the payment's refusal; money to give back), else null.
- `ChangeOrderGoods` calls `OrderPayments::sync()` after its transaction.
- Messages: `shop.order-payment` (customer, `startsActive()` true), `shop.order-paid` (team). Placeholder `{payment_url}`; layouts get `payUrl` (null when nothing is owed). The team's new-order message says "awaiting payment" for an online method.
- `RecordPayment implements ShouldQueue` on `Hata\Events\PaymentChanged`, payments of `shop_order` only: history `OrderEvent::MONEY` (`data`: payment id, taken, refunded); order newly `Paid` → `OrderPaid` and the bell, once per payment id; a flag → the bell.
- `OrderPayments::forBuyer(Order $order): ?array{state: OrderPaymentState, url: ?string, owed: Money}`: `url` only for an open payment that exists, the order not cancelled and not suspect-and-new, something owed. A view receives it; it creates nothing.

- [ ] **Step 1:** `PaymentLifecycleTest`: confirm sends the link once after-confirmation and records it; an at-checkout order with no attempt gets it, one with an attempt does not; `it sends each payment letter once` (back to new and confirm again; `PaymentChanged` handled twice); no email → warning with the address; gateway off → status changes, warning; cancel closes the open payment and leaves paid money; goods up after payment → PartlyPaid; `it cancels the difference that is no longer owed`; paying through the test provider records history, sends `shop.order-paid`, rings once.
- [ ] **Step 2:** `PaymentPagesTest`: thank-you and account order show "Pay" with the payment's address while owed, "paid" after, nothing when cancelled, suspect or without a payment; a theme view gets the same data; opening either page creates no payment; the account page's query count does not grow with lines.
- [ ] **Step 3:** Run; they fail.
- [ ] **Step 4:** Implement.
- [ ] **Step 5:** Those two and `tests/Feature/{OrderStatus,OrderGoods,OrderMessages,AccountPages,ShopPages,TranslationParity}Test.php` pass.
- [ ] **Step 6:** Commit.

---

### Task 4: The manager's side, nyam-nyam, release

**Files:**
- Create: `resources/views/admin/order/payment.blade.php`
- Modify: `src/Resources/OrderResource.php`, `src/Exports/OrderExporter.php`, `docs/specs/orders.md`, `docs/setup.md`, `README.md`; in `~/Herd/nyam-nyam` (branch `payments` off `site`): the theme's checkout, "Buy now", thank-you and account views, `composer.json`
- Test: `tests/Feature/OrderResourceTest.php`, `OrderExportAndWidgetsTest.php`

**Interfaces:**
- Consumes: `OrderPayments`, `SendPaymentLink`.
- Card: aside section "Payment" (state, paid, left, the link to copy, a link to the payment for `payments.view`); shown when `state()` is not null.
- Action `paymentLink` "Send payment link": `shop-order-changes.edit`, visible for an online method with something owed and the order not cancelled.
- List: the payment's badge beside the status; `SelectFilter` `payment_state`: `awaiting` (online method, not cancelled, no flag, no refund, taken < total), `paid` (kept ≥ total, no flag), `check` (any flag). In SQL, over `payments`; the total is turned into minor units with the shop currency's factor.
- Export: columns `payment_state` and `paid`, off at the start.

- [ ] **Step 1:** Tests: the card shows state and link; the action needs the permission and sends one letter a press; each filter value picks exactly its orders among one of each state plus an offline one; the list's query count is the same for 1 and 20 orders; the export's columns.
- [ ] **Step 2:** Run; they fail. Implement. Run; they pass.
- [ ] **Step 3:** `composer test`, then MySQL and PostgreSQL. Commit.
- [ ] **Step 4:** nyam-nyam: pin `0.54.x-dev`, update the theme, its tests pass. Ask for the owner's word, then `php artisan migrate`. Browser pass at 1280 and 390 px with the test gateway: checkout at both moments, thank-you, account, the card, the filter.
- [ ] **Step 5:** After the final review: ask the owner, then merge and push hata-shop, push nyam-nyam `site`.

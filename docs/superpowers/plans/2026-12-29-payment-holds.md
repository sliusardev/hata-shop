# Payment holds Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An online method may reserve the sum at checkout; confirming the order takes it, cancelling releases it.

**Architecture:** A third `PaymentMoment` decides the `PaymentMode` of the payment `OrderPayments` asks `Cashier` for. A new `MoveOrder` action wraps the status change: settle the hold, change the status, follow with the letters. The order's state is still read from the payments alone.

**Tech Stack:** hata-shop on `sliusardev/hata` ^0.54.1 (`Hata\Payments\Cashier::capture()/release()`), Pest. No migration, no change in Hata.

**Spec:** `docs/superpowers/specs/2026-12-29-online-payment-design.md`, sections "Release 2: holds" and the release 1 rules above it.

## Global Constraints

- Nothing moves money by itself but capture on "Confirm" and release on "Cancel".
- A service is never called inside a database transaction. Views make no queries. Catalogue pages: no new queries.
- uk and en lines together; other shipped languages too (`TranslationParityTest`).
- The specs `delivery-payment.md`, `cart-checkout.md`, `orders.md`, `messages.md`, `account.md`, `settings.md` change with the code they describe.
- Theme-facing data of `OrderPayments::forBuyer()` keeps its shape: `state`, `url`, `owed`.

## Review Focus

- A hold paid after the order was confirmed (late notice): no capture by itself, the bell rings. (Task 3)
- A page left open: "Confirm" on an order already cancelled elsewhere captures nothing. (Task 2)
- A buyer repeats the order with another method after the money is held: the method stays. (Task 1)
- A method set to "hold" whose gateway then changes to a service that cannot hold: it behaves as "at checkout". (Task 1)
- A flagged hold (wrong sum) does not block "Confirm" for ever: the status changes with a warning. (Task 2)

---

### Task 1: A method can hold, and the order says "held"

**Files:**
- Modify: `src/Payment/{PaymentMoment,OnlineMethod,OrderPayments,OrderPaymentState,OrderPaymentFilter}.php`, `src/Actions/PlaceOrder.php`, `src/Http/Controllers/OrderController.php`, `src/Resources/OrderResource.php` (filter option), `resources/views/admin/order/payment.blade.php`, `resources/views/site/{partials/payment,account/order}.blade.php`, `resources/lang/*/{panel,orders,shop}.php`
- Test: `tests/Feature/PaymentHoldTest.php`

**Interfaces:**
- Produces: `PaymentMoment::HoldAtCheckout = 'hold'`, `PaymentMoment::isAtCheckout(): bool` (true for both checkout cases); `OrderPaymentState::Held = 'held'` (color `sky`); `OrderPayments::held(Order): int` (minor units reserved in the counted payments); `OrderPayments::mode(Order): PaymentMode`.

Rules:
- `OnlineMethod` offers the `hold` option only when `Hata::payments()->provider(type)` is a `HoldsPayments`; its label names `holdDays()`. `when()` answers `AtCheckout` for a saved `hold` on a provider that cannot. `defaultInstructions()` for hold: the reserved-sum words.
- `mode()` is `Hold` when `payment_moment === 'hold'`, status is `New`, `paid() === 0` and `held() === 0`; else `Charge`. `request()` passes it.
- `sync()` also cancels an open payment whose `mode` differs from `mode($order)`.
- `state()`: after flagged, refunded, overpaid, paid: `Held` when `held > 0 && paid + held >= total`; `PartlyPaid` when `taken > 0 || held > 0`; then as now. `owed()` = `total - paid - held`, never below 0.
- Filter value `held`; `awaiting` compares `kept + held` with the total.
- `PlaceOrder::corrections()` drops `payment_method` when `paid() + held() > 0`; lines 128 and the controller's 108 use `isAtCheckout()`.

- [ ] **Step 1: Write the failing tests** (reuse `onlineOrder()`/`pay()` from `PaymentLifecycleTest.php`; move them to `tests/Pest.php`)

```php
it('reserves the sum at checkout and offers nothing more to pay', function () {
    $order = onlineOrder('hold');
    expect($order->payments()->sole()->mode)->toBe(PaymentMode::Hold);
    pay($order);
    $payments = app(OrderPayments::class);
    $order->load('payments.attempts');
    expect($payments->state($order))->toBe(OrderPaymentState::Held)
        ->and($payments->held($order))->toBe(24000)
        ->and($payments->owed($order))->toBe(0)
        ->and($payments->forBuyer($order)['url'])->toBeNull();
});
it('lists a held order under held and not under awaiting payment');
it('leaves the difference to pay when the goods grow', fn () => /* held 24000, total 36000: PartlyPaid, owed 12000, the new payment is Charge */);
it('keeps the payment method of a repeat once money is held');
it('takes a saved hold as at checkout where the service cannot hold', fn () => /* gateway of FakeProvider: when() === AtCheckout */);
it('tells the buyer the sum is reserved on the thank-you page and in the account');
```

- [ ] **Step 2:** `vendor/bin/pest tests/Feature/PaymentHoldTest.php` — FAIL (`hold` is not a moment).
- [ ] **Step 3:** Implement the rules above, with the lines and the two specs `delivery-payment.md`, `cart-checkout.md`.
- [ ] **Step 4:** `vendor/bin/pest tests/Feature/PaymentHoldTest.php tests/Feature/PaymentLifecycleTest.php tests/Feature/OnlineMethodTest.php tests/Feature/OrderPaymentAdminTest.php` — PASS.
- [ ] **Step 5:** Commit "Payment holds: a method may reserve the sum at checkout".

### Task 2: Confirm takes the money, cancel releases it

**Files:**
- Create: `src/Actions/SettleHold.php`, `src/Actions/MoveOrder.php`, `tests/Fixtures/FakeHoldProvider.php`
- Modify: `src/Actions/FollowOrderStatus.php`, `src/Resources/OrderResource.php:172-180`, `resources/lang/*/orders.php`
- Test: `tests/Feature/PaymentCaptureTest.php`

**Interfaces:**
- Consumes: `OrderPayments::paid()/held()`, `PaymentMoment`.
- Produces: `SettleHold::handle(Order $order, OrderStatus $to, ?HataUser $user): ?string` (a warning; throws `PaymentFailed` on a clear refusal); `MoveOrder::handle(Order $order, OrderStatus $to, ?HataUser $user, ?OrderStatus $expected = null): array{bool, string|null}`.
- `FakeHoldProvider` (`HoldsPayments`): `public static string $answer = 'ok'|'refuse'|'silent'`, type `fake-hold`.

Rules:
- `MoveOrder` holds `Cache::lock("hata-shop:order-status:{$order->id}", 60)`, re-reads the status, returns `[false, null]` when it is not `$expected` or already `$to` (before any call), then `SettleHold`, `ChangeOrderStatus`, `FollowOrderStatus`; warnings joined with a space.
- `SettleHold`, from `New` to a working status: each payment in state `Held`, oldest first, `capture(min(held attempt amount, total - paid), $user)`; nothing left to owe: leave it held and warn. To `Cancelled` from any status: `release()` each.
- `PaymentFailed` with `unanswered`, or `busy` while the payment's `operation` is already the same one: warn "being checked" and go on. Any other: throw.
- A flagged hold not in state `Held`: warn, go on.
- `FollowOrderStatus::due()` for moment `hold`: true when `paid + held === 0` and every attempt is unopened or one is `Released`; a difference left after a capture warns the manager to send the link.
- The resource's `$change` calls `MoveOrder`; a `PaymentFailed` is shown as a danger notification and the status stays.

- [ ] **Step 1: Write the failing tests**

```php
it('captures the order total when a held order is confirmed');        // payment Paid, captured 24000
it('captures the smaller total when the goods shrank');                // captured 12000
it('releases the hold when the order is cancelled');                   // payment Released
it('leaves the status when the service refuses');                      // answer refuse: status New, PaymentFailed thrown
it('changes the status and says the capture is being checked');        // answer silent: Confirmed, operation = capture, warning
it('captures nothing from a page that is behind');                     // expected New, stored Cancelled: [false, null]
it('sends the link when the hold ended before the confirmation');      // Notice Released, then confirm: linksSent 1, mode Charge
it('closes an unpaid hold payment when the order is confirmed');       // old payment Cancelled, one link for a Charge payment
it('confirms an order whose hold has the wrong sum, with a warning');
```

- [ ] **Step 2:** `vendor/bin/pest tests/Feature/PaymentCaptureTest.php` — FAIL (`MoveOrder` missing).
- [ ] **Step 3:** Implement; `move()` of the lifecycle tests goes through `MoveOrder`. Update `orders.md`.
- [ ] **Step 4:** `vendor/bin/pest tests/Feature/Payment*Test.php tests/Feature/Order*Test.php` — PASS.
- [ ] **Step 5:** Commit "Payment holds: captured on confirm, released on cancel".

### Task 3: The team hears of the hold

**Files:**
- Create: `src/Messages/OrderHeld.php`
- Modify: `src/Listeners/RecordPayment.php`, `src/HataShopServiceProvider.php:69`, `src/Models/OrderEvent.php` (docblock), the view or class that prints `MONEY` lines, `resources/lang/*/{orders,shop}.php`, `docs/specs/{orders,messages,account,settings}.md`, `README.md`
- Test: `tests/Feature/PaymentHeldNewsTest.php`

**Interfaces:**
- Produces: message `shop.order-held` (team; layouts and `url()` as `OrderPaid`; payload adds `until`, the payment's `held_until` in the site's timezone); `MONEY` data gains `held` (int, absent in old lines = 0).

Rules:
- A line is written when `held`, `taken`, `refunded` or `flag` says something new; a release (held back to 0 with nothing taken) is a line.
- Held for an order in `New`: the message once per payment, bell `title_held`. In any other working status: no message, bell `title_held_late`.

- [ ] **Step 1: Write the failing tests**

```php
it('tells the team once that money is held, with the date to confirm by');
it('rings for a hold that came after the confirmation and captures nothing'); // state stays Held, bell title_held_late
it('records held, then taken, in the history');
it('records a hold that ended');
```

- [ ] **Step 2:** `vendor/bin/pest tests/Feature/PaymentHeldNewsTest.php` — FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** `composer test`, then the MySQL and PostgreSQL suites — PASS.
- [ ] **Step 5:** Commit "Payment holds: message, bell and history".

### Task 4: nyam-nyam and the browser

**Files:** `~/Herd/nyam-nyam`, a branch off `site`: the theme's checkout, thank-you and account views; the lock.

- [ ] **Step 1:** Link nyam-nyam to the branch; give the theme the reserved-sum words for `OrderPaymentState::Held`.
- [ ] **Step 2:** Browser pass at 1280 and 390 px with the test gateway set to hold: order, pay, confirm (captured); a second order, cancel (released).
- [ ] **Step 3:** Theme tests PASS; commit. Release only on the owner's yes.

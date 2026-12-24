# Order Statuses Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A manager moves an order through its statuses and keeps a note on it.

**Architecture:** One action class writes the status and its history under a row lock. The read-only `OrderResource` gains
tabs, a badge and header actions; nothing else of the order becomes editable.

**Tech Stack:** Laravel, Hata ^0.45 (`Hata\Actions\Action`, `Hata\Tables\Tab`), Pest.

**Spec:** `docs/superpowers/specs/2026-12-24-order-statuses-design.md`

## Global Constraints

- Statuses: `new`, `confirmed`, `shipped`, `completed`, `cancelled` (`HataShop\Enums\OrderStatus`, exists).
- Permissions: `shop-orders.view`; `shop-order-changes.edit`; the panel without the plugin has no `shop-` permission.
- Admin lines in `uk` and `en`. No migration (`status`, `manager_note`, `shop_order_events` exist).
- The repository is public: no client's name or data.
- Nothing is sent to anyone on a change.

## Review Focus

- Two managers on one order: the second one's "Confirm" on an already cancelled order changes nothing (Task 2).
- A user with `view` only: no buttons, and a forged call changes nothing (Task 2).
- The buyer repeats an order that was confirmed meanwhile: it is not corrected (Task 1).
- History of a change made by a user deleted since, and events written before this step, still draw (Task 2).
- A note with HTML and line breaks shows as typed; an emptied note is stored as null (Task 2).

---

### Task 1: The change and its history

**Files:**
- Create: `src/Actions/ChangeOrderStatus.php`, `tests/Feature/OrderStatusTest.php`
- Modify: `src/Enums/OrderStatus.php`, `src/Models/OrderEvent.php`, `resources/lang/{uk,en}/orders.php`

**Interfaces:**
- Produces: `ChangeOrderStatus::handle(Order $order, OrderStatus $to, ?int $userId = null): bool` (false when the order
  already has that status); `OrderStatus::label(?string $locale = null): string`, `color(): string`,
  `next(): ?self` (New→Confirmed→Shipped→Completed, else null); `OrderEvent::STATUS = 'status'`, `data` =
  `['from' => string, 'to' => string]`.

- [ ] **Step 1: Write the failing tests** in `OrderStatusTest.php`:
  - `it('changes the status and records from, to and who')`: `handle($order, Confirmed, $user->id)` is true; status
    `confirmed`; one `status` event with `['from' => 'new', 'to' => 'confirmed']` and that `user_id`.
  - `it('records nothing for the status the order already has')`: false, no event.
  - `it('starts from what is stored, not from what the caller holds')`: two instances of one order; cancel by the first,
    confirm by the second → the event's `from` is `cancelled`.
  - `it('offers the next step')`: dataset New→Confirmed, Confirmed→Shipped, Shipped→Completed, Completed→null,
    Cancelled→null.
  - `it('does not correct an order that was confirmed meanwhile')`: `placedOrder(['key' => $key])`, confirm,
    `placedOrder(['key' => $key, 'phone' => '+380509998877'])` → phone unchanged.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/OrderStatusTest.php` — Expected: FAIL (`ChangeOrderStatus` not found).
- [ ] **Step 3: Implement.** Inside `DB::transaction`, `Order::query()->lockForUpdate()->findOrFail($order->id)`, then
  update and create the event; refresh `$order`. Labels `orders.status.<value>`: uk `Нове`, `Підтверджене`,
  `Відправлене`, `Виконане`, `Скасоване`. Colors: new `sky`, confirmed `amber`, shipped `violet`, completed `green`,
  cancelled `zinc`.
- [ ] **Step 4: Run** the same — Expected: PASS.
- [ ] **Step 5: Commit** "An order's status changes under a lock and is recorded".

### Task 2: The admin

**Files:**
- Modify: `src/Resources/OrderResource.php`, `src/ShopPlugin.php`, `resources/views/admin/order/{summary,history,buyer}.blade.php`,
  `resources/lang/{uk,en}/{orders,permissions,resources}.php`, `docs/setup.md`, `tests/Feature/OrderResourceTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: header actions `confirm`, `ship`, `complete` (each shown only in the status before it), `changeStatus`
  (dialog, `Select` `status`), `note` (dialog, `Textarea` `manager_note`, max 2000).

- [ ] **Step 1: Write the failing tests** in `OrderResourceTest.php` (users: `shopUser(['view'])` for a viewer; a helper
  for one who also has `shop-order-changes.edit`):
  - `it('counts and narrows the list by status')`: tabs `all`, `new`, `confirmed`, `shipped`, `completed`, `cancelled`;
    `set('activeTab', 'confirmed')` shows only the confirmed buyer; the badge `Підтверджене`/`Confirmed` is in the row.
  - `it('moves an order to the next step with one button')`: `callAction('confirm')` → `confirmed`, event with the
    user's id, the card shows `Confirmed` and the user's name; `confirm` then hidden, `ship` visible.
  - `it('sets any status from the menu')`: `callAction('changeStatus', data: ['status' => 'cancelled'])` → `cancelled`;
    `['status' => 'lost']` is a validation error and changes nothing.
  - `it('ignores a button the order has moved past')`: open the card of a new order, cancel it elsewhere, call
    `confirm` → still `cancelled`.
  - `it('lets a viewer change nothing')`: all five actions hidden; calling `confirm` changes nothing.
  - `it('keeps the manager note, as typed')`: `callAction('note', data: ['manager_note' => "<b>a</b>\nb"])` → stored as
    typed, shown escaped; an empty string stores null.
  - `it('draws the history of a change by a user who is gone')`.
  - update the permissions test: `shop-order-changes.edit` registered.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/OrderResourceTest.php` — Expected: the new tests FAIL.
- [ ] **Step 3: Implement.** `$automaticTabs = false` and `getTabs()` (`Tab::make(…)->modifyQueryUsing(…)->badge()`);
  `TextColumn::make('status')->badge($colors)->labels($labels)` after the number; `getHeaderActions('edit')` with each
  action `authorize()`d by `shop-order-changes.edit` and `confirm`/`ship`/`complete` `visible()` by the record's status;
  register `shop-order-changes` `['edit']` in `ShopPlugin::register`. Status in the summary card, the note in the buyer
  card, status events in the history (`Confirmed · <name>`; the users of all events in one query).
- [ ] **Step 4: Run** `composer test`, then MySQL and PostgreSQL — Expected: PASS.
- [ ] **Step 5: Commit** "Order statuses and the manager's note in the admin".
- [ ] **Step 6:** on the site, in a browser at 390 and 1280 px, light and dark: tabs, a card moved through the steps,
  the note. Then one final review of the branch; fix what it finds, each with a test.

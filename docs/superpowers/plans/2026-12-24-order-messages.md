# Order messages and the first orders page: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The team hears of an order, the buyer may get it by email, and the order is read in the admin.

**Architecture:** Two `OutgoingMessage` classes on Hata's `Hata::outbox()`, sent by listeners of the order's events, and a
read-only `OrderResource` with Hata's deliveries list under an order. Two small additions to Hata come first (v0.45.0).

**Tech Stack:** PHP 8.4, Laravel 13, Hata 0.45, Livewire 4, Flux free, Pest 5 on Testbench.

**Spec:** `docs/superpowers/specs/2026-12-24-order-messages-design.md`; Hata's `docs/specs/outbox.md`.

## Global Constraints

- `sliusardev/hata` `^0.45`.
- This repository is public: no client's name, address, phone, colour or wording; examples are invented.
- Messages: `shop.order-team` (team, starts on), `shop.order-customer` (buyer, email only, starts **off**).
- Placeholders of both: `{number}`, `{total}`, `{name}`, `{phone}`, `{delivery}`.
- Permissions: `shop-orders.view`, `shop-orders.edit` (sends again). No create, no delete, nothing to edit.
- No IP in any letter or payload.
- Admin lines in `uk`, `en`; what a buyer reads in `uk`, `en`, `ru`.
- One migration (the search index, below); a shipped migration is never edited.
- Commits end with `Co-Authored-By: Claude Sonnet 5.6 <noreply@anthropic.com>`. Ask the owner before any push, tag, merge
  or `php artisan migrate`.

## Review Focus

- A name or comment holding HTML, `{total}` or line breaks: printed as typed, never expanded or run (Task 3).
- An order with no email, no delivery, no comment, or a good whose product is gone: both letters and the page still draw (Tasks 2, 3).
- The phone searched as a person types it, `067 123-45-67`, finds the order stored as `+380671234567` (Task 2).
- A message or a bell that fails never fails the order (Task 3).
- Orders placed before the update are found by search (Task 2).

## Files

| Path | Responsibility |
|---|---|
| Hata `src/Outbox/{OutgoingMessage,Composer}.php` | a notice before the subject and the short text |
| Hata `src/Resources/{Resource.php,RelationManagers/DeliveriesRelationManager.php}` | "Send again" by a permission |
| `src/Resources/OrderResource.php`, `resources/views/admin/order/*.blade.php` | the list and the card |
| `src/Models/Order.php`, `database/migrations/2026_12_24_000008_add_search_index_to_shop_orders.php` | deliveries, search |
| `src/Listeners/RingTheBell.php` | the bell |
| `src/Messages/{OrderForTeam,OrderForCustomer,OrderMessage}.php` | the two messages and what they share |
| `resources/views/mail/shop-order-{team,customer}/full.blade.php`, `.../full-text.blade.php` | the letters |
| `src/Events/OrderCorrected.php`, `src/Listeners/SendOrderMessages.php` | when they go |

---

### Task 1: Two additions to Hata, released as v0.45.0

Repository `/Users/vitalii/Herd/hata`, branch `shop-messages` from `main`.

**Files:**
- Modify: `src/Outbox/OutgoingMessage.php`, `src/Outbox/Composer.php`, `src/Resources/Resource.php`,
  `src/Resources/RelationManagers/DeliveriesRelationManager.php`, `docs/specs/outbox.md`, `docs/roadmap.md`
- Test: `tests/Feature/Outbox/SendTest.php`, `tests/Feature/Admin/OutgoingMessageResourceTest.php`

**Interfaces:**
- Produces: `OutgoingMessage::notice(Model $record): ?string` (default null; asked in the letter's language; put before the
  subject and before the short text, joined by one space);
  `Resource::sendAgainPermission(): ?string` (default null: `edit` on the record; else who has this permission and may
  view the record, on a read-only resource too).

- [ ] **Step 1:** failing tests, with a subclass of the workbench's team message and a read-only subclass of its
  `ReviewResource`:
  - `it('puts a message\'s notice before its subject and short text')`: notice `Again:` gives
    `title` `Again: New review from Olena` and `text()` starting with `Again: `; no notice leaves both as they were.
  - `it('offers "Send again" on a read-only record by the permission it names')`: with `users.delete` named, a user with
    `reviews.view` and `users.delete` sees `sendAgain` on a failed delivery and it sends; with `reviews.view` alone it is
    hidden and calling it is refused.
- [ ] **Step 2:** run them: `vendor/bin/pest tests/Feature/Outbox tests/Feature/Admin/OutgoingMessageResourceTest.php` → the two fail.
- [ ] **Step 3:** implement; add both to `docs/specs/outbox.md`.
- [ ] **Step 4:** the same command passes; `composer test` passes.
- [ ] **Step 5:** commit. Ask the owner: merge, push, tag `v0.45.0` (the shop installs Hata from the tag).

### Task 2: The orders page and the bell

Repository `/Users/vitalii/Herd/hata-shop`, branch `orders`.

**Files:**
- Create: `src/Resources/OrderResource.php`, `resources/views/admin/order/{summary,goods,buyer,history}.blade.php`,
  `database/migrations/2026_12_24_000008_add_search_index_to_shop_orders.php`, `src/Listeners/RingTheBell.php`,
  `resources/lang/{uk,en}/orders.php`, `tests/Feature/OrderResourceTest.php`
- Modify: `composer.json`, `src/Models/Order.php`, `src/ShopPlugin.php`, `src/HataShopServiceProvider.php`,
  `config/hata-shop.php` (`resources.orders`), `resources/lang/{uk,en}/{permissions,panel}.php`, `tests/Pest.php`

**Interfaces:**
- Consumes: `Resource::sendAgainPermission()` (Task 1), `Hata\Resources\RelationManagers\DeliveriesRelationManager`.
- Produces: `OrderResource` (key `shop-orders`, `readOnly()` true, menu group `shop` before categories);
  `Order` with `HasDeliveries` and `Searchable`; test helper `placedOrder(array $changes = []): Order` in `tests/Pest.php`
  (a product and variant, then `PlaceOrder` with `orderForm()`).

- [ ] **Step 1:** `composer require sliusardev/hata:^0.45 -W`; the suite stays green.
- [ ] **Step 2:** failing tests in `OrderResourceTest`:
  - `it('lists orders newest first and finds them by number, name and phone')`, the phone searched as
    `067 123-45-67` and as `0671234567`.
  - `it('shows an order\'s goods, buyer, delivery and history')`, with a `tel:+380671234567` link.
  - `it('draws an order without email, delivery or comment, whose product is gone')`.
  - `it('has no way to create, change or delete an order, a super admin included')`.
  - `it('registers view and edit, and only edit may send again')`.
  - `it('rings the bell of everyone who may view orders, once an order is placed')`: one `database` notification for a
    user with `shop-orders.view`, none for another, none for a repeat of the same key.
  - `it('keeps the order when the bell cannot be rung')`.
- [ ] **Step 3:** run `vendor/bin/pest tests/Feature/OrderResourceTest.php` → all fail.
- [ ] **Step 4:** implement.
  - The migration adds `search_index` with `$table->searchable()` and fills it for the rows already there.
  - `Order` fills it on `saving`: number, name, phone. `scopeSearch()` of its own strips a phone-like term
    (`^[\d\s()+-]+$`) to digits before matching.
  - The card is `Section`s of `Placeholder::make(…)->blade(…)` in `form()`; `getRelations()` gives the deliveries;
    `sendAgainPermission()` gives `shop-orders.edit`, registered by the plugin's `register()`, so a panel without the
    plugin has no `shop-` permission.
  - The bell follows Hata's `MessageBell`: after the response, number and total only (no contacts: a notification outlives
    the order), link `getUrl('edit', ['record' => $order])`.
- [ ] **Step 5:** `composer test` passes. Commit.

### Task 3: The two messages

**Files:**
- Create: `src/Messages/{OrderMessage,OrderForTeam,OrderForCustomer}.php`, `src/Events/OrderCorrected.php`,
  `src/Listeners/SendOrderMessages.php`, `resources/views/mail/shop-order-team/{full,full-text}.blade.php`,
  `resources/views/mail/shop-order-customer/{full,full-text}.blade.php`, `tests/Feature/OrderMessagesTest.php`
- Modify: `src/Actions/PlaceOrder.php`, `src/HataShopServiceProvider.php`, `config/hata-shop.php` (`reply_to` => null),
  `resources/lang/{uk,en,ru}/shop.php`, `resources/lang/{uk,en}/orders.php`, `docs/setup.md`

**Interfaces:**
- Consumes: `OutgoingMessage` (with `notice()`), `placedOrder()`, `OrderResource::getUrl()`.
- Produces: `OrderCorrected(Order $order)`, dispatched after the commit when a repeat changed something;
  `abstract class OrderMessage extends OutgoingMessage` with `placeholders()`, `values()`, `viewData()` (`order`, `items`,
  `delivery` as `?string`, `phones`), `sample()` (an unsaved invented order with `items` and `events` set).

Words until the admin writes others (`uk`):

| | subject | intro | outro | short |
|---|---|---|---|---|
| team | `Замовлення №{number}, {name}, {total}` | `Нове замовлення з сайту.` | empty | `Замовлення №{number}, {total}. {name}, {phone}` |
| buyer | `Замовлення №{number} прийнято` | `Дякуємо за замовлення, {name}!` | `Менеджер зателефонує вам найближчим часом, щоб підтвердити деталі.` | empty |

Team `notice()`: `Виправлено:` / `Corrected:` once the order has a `corrected` event, else null.
Payload: `number`, `total`, `currency`, `name`, `phone`, `items` (`title`, `variant`, `quantity`, `total`), `url`, `corrected`.

- [ ] **Step 1:** failing tests in `OrderMessagesTest` (`Mail::fake()`, a ticked email channel):
  - `it('tells the team of an order once')`: one delivery; the letter has the number, total, both goods, the comment,
    `tel:` and the admin link, no IP; Reply-To the buyer.
  - `it('sends a corrected order again, marked, and nothing for a repeat that changes nothing')`.
  - `it('writes to the buyer only when switched on and an email was left')`, in the order's language, with `Shop::phones()`
    and `reply_to`.
  - `it('prints what the buyer typed as it was typed')`: name `<b>{total}</b>`, a two-line comment.
  - `it('draws both letters for an order without delivery or comment')`.
  - `it('keeps the order when its message cannot be written')`.
  - `it('previews both messages on an invented order')`: `Composer::compose()` of `sample()` for each locale.
  - `it('gives a webhook the order for programs')`: the payload's keys above.
- [ ] **Step 2:** run `vendor/bin/pest tests/Feature/OrderMessagesTest.php` → all fail.
- [ ] **Step 3:** implement. Layouts use `<x-hata::mail.frame|button|panel|rows>`; the goods are a table whose price and
  quantity sit under the title, so a phone needs no media query. Register both in the service provider's `boot()`.
- [ ] **Step 4:** `composer test` passes; MySQL and PostgreSQL suites pass. `docs/setup.md` gets the channels, the switch,
  `reply_to` and the layouts' folder. Commit.

### Task 4: The site, the browser pass, the review

The site's repository, on its own branch.

**Files:**
- Create: `resources/views/hata/mail/shop-order-team/full.blade.php`, `.../shop-order-customer/full.blade.php`
- Modify: `config/hata-shop.php` (`reply_to`, if the owner gives an address), `composer.lock`

- [ ] **Step 1:** `composer update sliusardev/hata sliusardev/hata-shop`. Ask the owner for `php artisan migrate`, then
  run `php artisan hata:permissions-sync`.
- [ ] **Step 2:** the site's two layouts, in the brand of its theme.
- [ ] **Step 3:** in a browser: place an order, open it from the bell, preview and test both messages, the card and the
  letters at 390 and 1280 px, light and dark.
- [ ] **Step 4:** one final review of both repositories' branches by a fresh reviewer; fix what it finds, each with a test.
- [ ] **Step 5:** ask the owner to look; then whether to merge and push `hata-shop` and push the site.

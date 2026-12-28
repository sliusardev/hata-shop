# The customers' area: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A buyer signs in on the shop's own pages, sees their orders and keeps their details for the checkout.

**Architecture:** Hata learns to confirm any user's email, to lead a user without a panel to an address of the site's, and to speak the
site's languages on the sign-in pages. The shop ties orders to the signed-in buyer and draws the account as a second `PublicSource` beside
`ShopPages`, with plain POST forms.

**Tech Stack:** PHP 8.4, Laravel 13, Hata 0.50, Fortify 1.45, Blade, plain JavaScript, Pest 5 on Testbench.

**Spec:** `docs/superpowers/specs/2026-12-28-customers-area-design.md`; Hata's `docs/specs/{security,account,languages}.md`;
this package's `docs/specs/{orders,cart-checkout}.md`.

## Global Constraints

- Hata is released as v0.50.0; then this package needs `sliusardev/hata` `^0.50`. Until then `vendor/sliusardev/hata` here is a link to `../hata`.
- Both repositories are public: no client's name, address, phone or wording. Nothing from the site goes into them.
- Visitor lines in `en`, `uk`, `ru`; admin lines in `en`, `uk`. Code, docs and commits in English.
- The feature is `customer-accounts`, category `shop`, off at the start.
- Bases: `account` (en), `kabinet` (uk), `kabinet` (ru). Segments of "My details": `details`, `moi-dani`, `moi-dannye`.
- 20 orders a page. Account forms: 10 a minute.
- An order is never refused because of the account. A guest's page costs no query and no request more.
- A shipped migration is never edited. The spec of a section changes in the same commit as its code.
- Ask the owner before any merge, push, tag or `php artisan migrate`.
- Commits end with `Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>`.

## Review Focus

- A buyer opens another's order by its number, or posts a form for another: 404, or only their own data changes (Task 3).
- The session ended or the password was changed elsewhere while the checkout was open: the order is placed, as a guest's (Task 2).
- "Order again" on an order whose variant was deleted or switched off: the rest goes to the cart, nothing breaks (Task 3).
- An admin opens or saves a user whose language is `ru` in an admin without Russian: no error, and the language is not lost (Task 1).
- The usual delivery names a method the shop has switched off: the checkout opens with the first method and an empty delivery (Task 2).

## Files

| Path | Responsibility |
|---|---|
| Hata `src/Http/Controllers/ConfirmEmailController.php` | Fortify's link, for anyone with an unconfirmed email |
| Hata `src/Actions/Users/ChangeOwnEmail.php` | the one way a user's own email changes |
| Hata `src/Support/Auth/SignInLanguages.php` | which languages the sign-in pages speak |
| Hata `resources/lang/ru/`, `resources/lang-framework/ru/` | the lines of those pages |
| `src/Http/Middleware/KnowsBuyer.php` | who is signed in, for requests without the `web` group |
| `src/Models/Customer.php`, `src/Actions/RememberBuyer.php` | the buyer's phone and usual delivery |
| `src/Http/Controllers/BuyerController.php` | what fills an order form in |
| `src/Support/AccountPages.php` | the addresses and pages of the account |
| `src/Http/Controllers/AccountController.php`, `src/Http/Middleware/ShopLanguage.php` | its forms |
| `resources/views/site/account/{orders,order,details}.blade.php`, `resources/views/site/partials/account-nav.blade.php` | the package's own views |
| the site's theme `shop/account/*.blade.php`, `auth.blade.php` | the theme's |

---

### Task 1: What Hata needs

Repository `/Users/vitalii/Herd/hata`, branch `customer-accounts` from `main`.

**Files:**
- Create: `src/Http/Controllers/ConfirmEmailController.php`, `src/Actions/Users/ChangeOwnEmail.php`,
  `src/Support/Auth/SignInLanguages.php`, `resources/lang/ru/{auth,common,settings,security}.php` (only the lines the sign-in pages, their
  refusals and letters use), `resources/lang-framework/ru/{auth,pagination,passwords,validation}.php`,
  `tests/Feature/Auth/{SignInLanguagesTest,HomeForUsersTest}.php`, `tests/Feature/Security/ChangeOwnEmailTest.php`
- Modify: `src/HataServiceProvider.php`, `src/Hata.php`, `routes/web.php` (`dashboard`), `src/Http/Middleware/{SetLocale,GuardGuestForms}.php`,
  `src/Actions/Fortify/CreateNewUser.php` (`keepLanguage`), `src/Livewire/Account/{ProfilePage,ProfileResource}.php`,
  `docs/specs/{security,account,languages,panels}.md`, `docs/decisions.md` and `CLAUDE.md` (decision 143), `docs/roadmap.md` (item 16), the
  guide in `website/`
- Test: also `tests/Feature/Security/ConfirmedEmailsTest.php`, `tests/Feature/Localization/{SetLocaleTest,FrameworkTranslationsTest}.php`

**Interfaces (produces):**
- `Hata::homeUsing(?Closure $url): void`, `Closure(HataUser, Request): ?string`; asked by `/dashboard` only for a user no panel lets in.
- `ChangeOwnEmail::handle(HataUser $user, string $email, Request $request): void`: stores the address in lower case, clears the
  confirmation (`SignUp::confirmed()` first when the old one was confirmed), and sends the letter unless `GuestLimits::confirmation()` refuses.
  The caller validates. A static `ChangeOwnEmail::forget(HataUser $user): void` holds the clearing, which `ProfileResource::beforeSave()` calls too.
- `SignInLanguages::has(string $code): bool`: an admin language, or an active content language with `hata::auth` lines of its own
  (`Lang::hasForLocale`); `SignInLanguages::serves(Request $request): bool`: the routes of `AuthPage`, `verification.*`, and the POSTs of both.
- `ConfirmEmailController extends VerifyEmailController`, bound in the container in its place, since the route is Fortify's.

- [ ] **Step 1:** failing tests:
  - `it('sends the letter to a signed-in user who was never asked, and its link confirms the email')`: a user made without a `sign_ups` row,
    `hasVerifiedEmail()` true; `POST verification.send` sends one `VerifyEmail`, following the link makes `hasConfirmedEmail()` true.
  - `it('sends nothing to a user with a confirmed email')`.
  - `it('does not hold a user who was never asked')`: the Profile page still answers 200.
  - `it('leads a user without a panel to the address of the site')`, `it('keeps the Profile page when the site names none')`,
    `it('leads an admin to the admin whatever the site names')`, `it('goes back to the page the user was sent from')`.
  - `it('speaks the site\'s language on the sign-in pages though the admin has none')`: content languages uk and ru, admin uk and en;
    after a visit to `/ru`, `/login`, `/register` and `/forgot-password` have `<html lang="ru">` and the Russian heading; a wrong password is answered in Russian.
  - `it('keeps that language for the letters of who signs up')`: `users.locale` is `ru`; the confirmation letter's subject is Russian.
  - `it('leaves the admin in its own language for such a user')`: `/settings/profile` is in the default admin language.
  - `it('lets an admin save a user whose language the admin has not')`: `locale` is still `ru` afterwards.
  - `it('has every line the sign-in pages use in Russian')`: each `hata::` key found in `resources/views/auth` and `resources/views/layouts/auth*`,
    and each of `auth.mail` and `auth.vendor`, passes `Lang::hasForLocale($key, 'ru')`.
  - `it('changes the email, forgets the confirmation and writes to the new address')`, `it('changes the email when the letters\' limit is reached, without a letter')`.
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/Auth tests/Feature/Security/ConfirmedEmailsTest.php tests/Feature/Security/ChangeOwnEmailTest.php tests/Feature/Localization` → the new ones fail.
- [ ] **Step 3:** implement. `GuardGuestForms::confirmation()` asks `hasConfirmedEmail()`; it answers itself, so Fortify's own controller is not reached.
  `SetLocale`, on a request `SignInLanguages::serves()`, takes the user's `locale`, for a guest the last site language, when `has()` it; every other request is as now.
- [ ] **Step 4:** the same command passes; then specs, decision 143 ("The sign-in pages speak the site's languages, and a user without a panel goes where the site says"),
  roadmap and guide; `composer test` passes.
- [ ] **Step 5:** commit. Not released yet: tasks 2 to 4 try it first.

### Task 2: Whose order it is, and the filled-in checkout

Repository `/Users/vitalii/Herd/hata-shop`, branch `customers-area`.

**Files:**
- Create: `database/migrations/2026_12_28_000012_give_shop_orders_a_buyer.php`, `database/migrations/2026_12_28_000013_create_shop_customers_table.php`,
  `src/Models/Customer.php`, `src/Actions/RememberBuyer.php`, `src/Http/Middleware/KnowsBuyer.php`, `src/Http/Controllers/BuyerController.php`,
  `tests/Feature/{OrderBuyerTest,BuyerEndpointTest}.php`
- Modify: `src/Models/Order.php`, `src/Cart/OrderRequest.php`, `src/Actions/{PlaceOrder,EraseOrderBuyer}.php`, `src/Http/Controllers/OrderController.php`,
  `routes/shop.php`, `src/{Shop,HataShopServiceProvider}.php`, `resources/js/shop.js`, `resources/lang/{en,uk}/features.php`,
  `docs/specs/{orders,cart-checkout}.md`, `tests/Feature/SchemaTest.php`, `tests/Browser/CheckoutTest.php`

**Interfaces:**
- Produces:
  - `Order::scopeOfBuyer(Builder $query, HataUser $user): void`: the rule of the spec's section 2; `Order::buyer(): BelongsTo`.
  - `OrderRequest` gets a last parameter `?int $userId = null`.
  - `KnowsBuyer::user(Request $request): ?HataUser`: null for a guest, for who has to confirm the email, while the feature is off, and for who may
    `shop-orders.view`.
  - `RememberBuyer::handle(Order $order): void`: fills only empty `phone`, and empty `delivery_method` together with `delivery`.
  - `Customer` (`shop_customers`), `Customer::of(HataUser $user): self` (unsaved when there is none).
  - `GET /_shop/{locale}/buyer`, `hata-shop.buyer`: `{name, phone, email, delivery_method, delivery}`, or `{}`.
  - In the script's config a key `buyer` (the address), only for a signed-in visitor.

- [ ] **Step 1:** failing tests.
  - `OrderBuyerTest`: `it('ties an order to the signed-in buyer')` (through the endpoint with a real session cookie);
    `it('takes the buyer from the session, never from the request')` (`user_id` in the JSON is ignored);
    `it('places a guest\'s order when the session has ended, its password was changed, or its store fails')` (three cases, each 201 and `user_id` null);
    `it('ties nothing to a manager, to who has yet to confirm the email, or while the feature is off')`;
    `it('keeps the buyer when the order is sent again')`;
    `it('shows a guest\'s order by a confirmed email alone')` (before confirming none, after it one, after the email is changed none);
    `it('finds an order whatever the case of its email')` (`Vira@Example.com`);
    `it('does not show an order that looks like spam by its email')` (shown once confirmed by the shop);
    `it('never shows an order by its phone')`;
    `it('forgets the buyer when their data is erased')`; `it('keeps the orders of a deleted account')`;
    `it('keeps an unconfirmed account that has an order')` (`hata:users-prune-unconfirmed`).
  - `BuyerEndpointTest`: `it('gives a signed-in buyer their details, and a guest nothing')`;
    `it('remembers the phone and delivery of the first order, and no later one')`;
    `it('leaves out a delivery method the shop has switched off')`;
    `it('names the address only to a signed-in visitor')` (`Shop::scripts()`);
    `it('sets no cookie')` on `orders` and `buyer`.
  - `CheckoutTest` (browser): a signed-in buyer's name, phone, city and branch are filled in; a name typed first stays.
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/OrderBuyerTest.php tests/Feature/BuyerEndpointTest.php` → all fail.
- [ ] **Step 3:** the migrations. 000012: `user_id` nullable, indexed, a foreign key to the table of `Hata::userModel()`, `nullOnDelete`; an index on `email`; the stored
  emails to lower case. 000013: `user_id` unique, a foreign key, `cascadeOnDelete`; `phone` 20, `delivery_method` 64, `delivery` JSON, all nullable; timestamps.
  `PlaceOrder` stores the email with `Str::lower()`.
- [ ] **Step 4:** `KnowsBuyer`, on `orders` and `buyer` only. Without a session or "remember me" cookie (`LookUpContent::mayBeSignedIn()`) it does nothing. Else
  it runs `EncryptCookies`, `StartSession` and `AuthenticateSession` in a pipeline of its own whose response is thrown away, so no cookie leaves, reads the user inside it, and only
  then calls `$next`. Any exception there is reported and means a guest.
- [ ] **Step 5:** the rest: `PlaceOrder`, `RememberBuyer` (after the transaction, in `rescue()`), the feature, the endpoint. The script asks once a page, when a form of an order is opened,
  with `X-Requested-With` (so the session keeps no such "previous page"), fills only empty fields, and picks the delivery method before its fields.
- [ ] **Step 6:** `composer test` and `vendor/bin/pest --testsuite=Browser` pass; specs updated; commit.

### Task 3: The pages of the account

**Files:**
- Create: `src/Support/AccountPages.php`, `src/Http/Controllers/AccountController.php`, `src/Http/Middleware/ShopLanguage.php`, the four views,
  `docs/specs/account.md`, `tests/Feature/{AccountPagesTest,AccountFormsTest}.php`, `tests/Browser/AccountTest.php`
- Modify: `src/{Shop,HataShopServiceProvider}.php`, `src/Http/Middleware/ShopRequest.php` (the language part moves to `ShopLanguage`), `routes/shop.php`, `config/hata-shop.php`,
  `src/Enums/OrderStatus.php`, `resources/lang/{en,uk,ru}/shop.php`, `resources/lang/{en,uk}/orders.php`, `resources/css/shop.css`, `resources/js/shop.js`,
  `resources/views/site/thanks.blade.php`, `resources/views/admin/order/buyer.blade.php`, `docs/setup.md`, `docs/specs/{README,orders}.md`, `README.md`

**Interfaces:**
- Consumes: `Order::ofBuyer()`, `Customer::of()`, `ChangeOwnEmail`, `Hata::homeUsing()`.
- Produces:
  - `AccountPages extends PublicSource` (key `shop-account`): `ordersUrl(string $locale): ?string`, `orderUrl(Order $order, string $locale): ?string`,
    `detailsUrl(string $locale): ?string`.
  - `Shop::accountUrl(): ?string`, in the page's language; null while the feature is off or in a language without a base.
  - `OrderStatus::buyerLabel(): string`, from `hata-shop::shop.status.*`:

    | | en | uk | ru |
    |---|---|---|---|
    | new | Received | Прийнято | Принят |
    | confirmed | Confirmed | Підтверджено | Подтверждён |
    | shipped | Shipped | Відправлено | Отправлен |
    | completed | Completed | Виконано | Выполнен |
    | cancelled | Cancelled | Скасовано | Отменён |

  - Views: `shop.account.orders` gets `$orders` (a paginator, each with `pieces`), `$again` (order id => list of `[variant id, quantity]`), `$askToConfirm` (bool);
    `shop.account.order` gets `$order`, `$steps` (list of `[OrderStatus, Carbon]`), `$pictures` and `$links` (by line id), `$again`; `shop.account.details` gets `$customer`,
    `$methods`. Each also gets `$user`, `$ordersUrl`, `$detailsUrl`. No view runs a query.
  - Routes `hata-shop.account.{details,email,password,confirm,delete}`, all POST under `/_shop/{locale}/account/`, middleware `web`, `auth`, `verified`,
    `ShopLanguage`, `throttle:10,1`.
  - Markup for a theme: `data-shop-again='[[12,2],[15,1]]'` on a link to the cart.

- [ ] **Step 1:** failing tests.
  - `AccountPagesTest`: `it('leads a guest to the sign-in and back')`; `it('leads who has yet to confirm the email to the notice page')`;
    `it('lists the buyer\'s orders, newest first, twenty a page')`; `it('answers another\'s order as one that does not exist')`;
    `it('shows an order with its steps, goods, delivery and payment')`;
    `it('never shows the manager\'s note, the IP, the spam mark or who changed the order')`;
    `it('draws an order without delivery, email or comment, whose product is gone')`;
    `it('offers the letter to a buyer with an unconfirmed email')`; `it('has no account while the feature is off')` (404, `accountUrl()` null);
    `it('is never cached or indexed')`; `it('costs the same queries for one line and for fifty')`;
    `it('leads a buyer who signs in to their orders, in the language they last saw')`;
    `it('offers a guest an account after an order only while sign-up is open')`; `it('draws the theme\'s page instead')`;
    `it('links the order\'s card to the user, for who may see users')`.
  - `AccountFormsTest`: `it('saves name, phone and delivery')` (the phone normalized, a wrong one refused under its field);
    `it('changes the email with the current password')`; `it('changes the password and ends other sessions')`;
    `it('deletes the account and leaves its orders')`; `it('refuses to delete the last super admin')`;
    `it('asks for the password, and counts wrong ones')`; `it('refuses a form without a token')`; `it('sends the letter within the limits')`.
  - `AccountTest` (browser): "Order again" with one deleted variant puts the others into the cart beside what was there, and opens the cart.
- [ ] **Step 2:** `vendor/bin/pest tests/Feature/AccountPagesTest.php tests/Feature/AccountFormsTest.php` → all fail.
- [ ] **Step 3:** `AccountPages`: `lookup()` runs before the session and tells only the shape of the address (list, `\d{1,18}`, details); `respond()` asks who it is, then
  whose order. Headers as in `ShopPages`. Then the controller; its errors go back to the form they came from (an error bag per form).
- [ ] **Step 4:** the views and CSS: every class starts with `shop-`; each field on a row of its own; the list becomes cards on a phone; the current page of the menu is marked with
  `aria-current`. Without variants left or without the cart, no "Order again".
- [ ] **Step 5:** `composer test` and the browser suite pass; `setup.md` tells how to switch the account on (the feature, sign-up, confirming) and what a theme
  gets; commit.

### Task 4: The site's theme, the look in a browser, the release

Repository `the site`, branch `site`. `design/` is never committed.

**Files:**
- Create: `shop/account/{orders,order,details}.blade.php`, `auth.blade.php`
- Modify: `partials/header.blade.php`, `shop/thanks.blade.php`, `assets/css/theme.css`, `lang/{uk,ru,en}/trans.php`,
  the site's tests

- [ ] **Step 1:** ask the owner for `php artisan migrate` here (000012 and 000013). Without it, orders on the local site fail while the branch is in use.
- [ ] **Step 2:** a failing test: the header links to the account when the feature is on and not when it is off; the three pages and `/login` are drawn by the theme.
- [ ] **Step 3:** the theme's pages, by the approved mockups' cards, buttons and fields; `auth.blade.php` with `@hataAuthHead` and `@hataAuthScripts`, by the example of Hata's theme guide.
- [ ] **Step 4:** in a browser at 1280 and 390 px, in uk and ru: sign up, confirm, order while signed in, the list, the order, "Order again", each form, sign out, a wrong password. Fix what
  is found, then the owner looks.
- [ ] **Step 5:** both packages' suites on SQLite, MySQL and PostgreSQL, and the browser suites. One final review of the three branches by a fresh reviewer; fix its findings.
- [ ] **Step 6:** ask the owner, then in this order: Hata merged, pushed, tagged `v0.50.0`; this package's `composer.json` to `^0.50`, merged, pushed; the site's Hata pin to
  `0.50.x-dev`, pushed. The next project is the standard theme of the shop, its design first.

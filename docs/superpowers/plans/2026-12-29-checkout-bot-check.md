# The check for robots at checkout — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An order from the checkout page or "Buy now" passes `Hata\Contracts\BotCheck`, behind a shop setting.

**Architecture:** Hata's widget learns to draw when visible and to reset on a page event. hata-shop draws it in the
order form, checks in `OrderController` and resets after a refused attempt. nyam-nyam's theme draws it in its two forms.

**Tech Stack:** Laravel 13, Pest 5 (+ browser plugin), plain JS, Cloudflare Turnstile.

**Spec:** `docs/superpowers/specs/2026-12-29-checkout-bot-check-design.md`

## Global Constraints
- The switch is off by default; with it off, or `BotCheck::isActive()` false, nothing changes: no markup, no call.
- The event is named `hata-bot-check-reset`; the field is `_bot_check` (`Turnstile::FIELD`).
- Hata ships as v0.54.2; hata-shop requires `^0.54.2`.
- Every new line goes into every language of the package; specs change in the same commit.
- No merge, push or tag without the owner's yes.

## Review Focus
- A refused or failed attempt, then a second press: it must pass with a new answer (Task 2, browser test).
- A lost answer resent: the order is returned without a check (Task 2).
- A flood of refused requests: stops at 429 and no longer calls Cloudflare (Task 2).
- "Buy now" opened, closed, opened again: one widget, no second script (Task 3, browser pass).
- Cloudflare's script blocked in the browser: the buyer gets the message and the shop's phones, not a dead button
  (Task 3, browser pass).

---

### Task 1: Hata — the widget draws when seen and resets when asked

**Files (repo `hata`, branch `bot-check-widget`):**
- Modify: `resources/views/partials/bot-check.blade.php`, the docblock of `src/Contracts/BotCheck.php`,
  `docs/specs/security.md` ("The check for robots")
- Test: the test file that already covers `Turnstile::widget()`

**Produces:** a `hata-bot-check-reset` event dispatched on any element resets every drawn widget inside it. A custom
`BotCheck` whose answers are single-use is expected to honour it (say so in the contract's docblock).

- [ ] Failing test: the widget's HTML contains `hata-bot-check-reset` and `IntersectionObserver`, and no `<script src`
      for Cloudflare.
- [ ] One `document` listener, added once beside the `pageshow` one:
      `event.target.querySelectorAll('[data-hata-bot-check]')` → `window.turnstile.reset(box.hataDrawn)`.
- [ ] Load the API script and draw only for boxes that an `IntersectionObserver` has seen; where the observer is
      missing, draw at once. `wire:navigate` and dark mode behave as now.
- [ ] Focused tests, phpstan and pint on the touched paths; `npm run build` is not needed (a Blade partial).
- [ ] Browser: sign-up and "Forgot password" in the demo with Cloudflare's test key `1x00000000000000000000AA` still
      draw the widget. Commit `v0.54.2: the robot check's widget resets on request and loads when seen`.

### Task 2: hata-shop — the switch, the check, the form

**Files (branch `checkout-bot-check`):**
- Create: `src/Pages/ShopOrderSettingsPage.php`, `tests/Feature/CheckoutBotCheckTest.php`
- Modify: `config/hata-shop.php`, `src/HataShopServiceProvider.php`, `src/ShopPlugin.php`, `src/Shop.php`,
  `src/Http/Controllers/OrderController.php`, `resources/views/site/partials/order-form.blade.php`,
  `resources/js/shop.js`, `resources/lang/*/{shop,panel}.php`, `composer.json`, `docs/setup.md`,
  `docs/specs/{cart-checkout,settings}.md`
- Test: also `tests/Browser/CheckoutTest.php`, `tests/Feature/ShopSettingsPageTest.php`

**Consumes:** Task 1's event.

**Produces:**
- config `'bot_check' => false`; site setting `shop_bot_check` (`bool`) → `hata-shop.bot_check`.
- `Shop::asksBotCheck(): bool` — the setting and `app(BotCheck::class)->isActive()`.
- `Shop::botCheck(): Htmlable` — `widget('order')` when asked, else empty; a theme's form prints it.
- `ShopOrderSettingsPage`: a tab "Orders" (`hata-shop::panel.settings.orders`), slug `order`, sort after Payment, one
  `Toggle::make('shop_bot_check')`; helper text `bot_check_help` when the check is active ("a theme's own form must draw
  the widget"), else `bot_check_off` (enter the keys in "Site security").

- [ ] Failing feature tests (bind a fake `BotCheck` that passes only `_bot_check === 'ok'`):
      - switch off: an order without an answer is created and the fake is never asked;
      - on, no answer: 422, `errors._bot_check`, no order, one `SecurityEventType::BotCheck` counted;
      - on, `'ok'`: created; fields are invalid: 422 for the field and the fake is never asked;
      - the same key again without an answer: 201, the same order, not asked;
      - the 21st refused request in ten minutes: 429, not asked;
      - the checkout page draws the widget only when on.
- [ ] `OrderController`: between `read()` and `place->handle()`, only when `$placed === null`: over 20 refusals
      (`RateLimiter` key `hata-shop-bot:<the visitor's hash>`, `LIMIT_SECONDS`) → `limited()`; else
      `! passes($request)` → `hit`, `SecurityLog::count(SecurityEventType::BotCheck, $request->ip())`,
      `invalid(['_bot_check' => __('hata-shop::shop.errors.bot_check')])`. A limiter that fails lets through (`rescue`),
      as the other limits do. `passes()` reads the JSON body through `$request->input()`.
- [ ] Order form, above the status line: `{{ HataShop\Shop::botCheck() }}` and
      `<p class="shop-error" data-shop-error="_bot_check"></p>`.
- [ ] `shop.js` `order()`: send `_bot_check: value('_bot_check')`; after any answer that is not 201 (none included),
      `form.dispatchEvent(new CustomEvent('hata-bot-check-reset', { bubbles: true }))`. A theme without the error place
      gets the message in its status line, as `showErrors` already does.
- [ ] Browser test: a fake widget (hidden `_bot_check` input, script that sets `ok` on the reset event and counts it).
      First press is refused and shows the message; second press places the order.
- [ ] Docs: `setup.md` (what a theme's form needs), both specs. `composer.json` `^0.54.2` (link `vendor/sliusardev/hata`
      to `../hata` until Hata is tagged).
- [ ] The package's suite on SQLite, pint, phpstan. Commit.

### Task 3: nyam-nyam's theme and the browser pass

**Files (repo `nyam-nyam`, branch off `site`):** `themes/nyam/shop/checkout.blade.php`, `themes/nyam/shop/quick-order.blade.php`

- [ ] In both forms, before the status line: `{{ HataShop\Shop::botCheck() }}` and the `_bot_check` error place, styled
      as the theme's other errors.
- [ ] Browser pass at 390 and 1280 with Cloudflare's test keys (passing `1x…AA`, then failing `2x…AB`): checkout,
      "Buy now" opened twice, a product page with the dialog closed makes no request to Cloudflare, the script blocked.
      Put the keys and the switch back as they were.
- [ ] Commit; then the final review, every suite, and ask for the release.

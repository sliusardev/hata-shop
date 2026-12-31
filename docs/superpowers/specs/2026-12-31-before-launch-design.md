# Before the first launch: terms, stock, shop events, related and popular goods

Design and plan in one file. Approved by the owner on 2026-12-31 (design); the plan below waits for their review.

**Why:** the first shop (nyam-nyam) is about to go live. A buyer must see what they agree to, must not order what is not
there, the owner must see what the advertising brings, and the site must show related and best-selling goods. All of it
lives in the packages, so every later shop gets it.

**Releases:** Hata v0.57.0, hata-shop v0.3.0, then nyam-nyam. Nothing is merged, pushed or tagged without the owner's yes.

## Design

### 1. Agreement with the terms

- Shop settings → Orders: a link to the terms and a link to the privacy page, each **per content language** (as
  Analytics' privacy link: a path of the site or a full address; a language without one takes the default language's). An
  empty privacy link takes Analytics' one. A switch "require a tick", off by default.
- Under the order button (checkout and "Buy now"): "By placing the order you agree to the terms and the privacy policy",
  only the links that are set; neither set: nothing is shown and nothing asked. With the switch on, a required checkbox.
- The order keeps `terms_accepted_at` and `terms` (JSON: `terms`, `privacy` addresses as shown, `tick`). Shown on the
  admin's order page. Not asked of a manager who changes an order.

### 2. In stock

- `shop_variants.in_stock`, default true: a toggle in the variant's row, one for all languages. No quantities.
- Out of stock: the variant is still shown on the product page, marked, with no buy buttons; the page opens on the first
  variant in stock. A product with none says "out of stock" on cards too.
- A quote treats it as not sold: it leaves the cart with the message "no longer available", an order with it is refused.
  A manager changing an order may still add it.
- schema.org `Offer.availability` is `InStock` or `OutOfStock`.

### 3. Shop events

- Hata: `window.hataTrack(name, data)`. Names are GA4's: `view_item`, `add_to_cart`, `begin_checkout`, `purchase`; data is
  `{currency, value, items: [{item_id, item_name, item_variant, price, quantity}], transaction_id?}`.
- It reaches only trackers the visitor agreed to. A page's events are kept until it is left, so a yes given later on the
  same page sends them. GA4: `gtag('event', …)`; Tag Manager: `dataLayer` (`ecommerce`); Meta: `ViewContent`,
  `AddToCart`, `InitiateCheckout`, `Purchase` with `content_ids`. A site's tracker declares its own with
  `Tracker::event()`.
- No buyer's details, ever.
- `purchase` is counted once per order, when the order is taken (with online payment too, paid or not): the answer
  carries it, the browser keeps it and sends it on the next shop page, so leaving for a payment service loses nothing.

### 4. Related and popular goods

- **Related** (`Shop::related($product, 4)`): the products picked in the product (a list shared by the languages); none
  picked, those of its category and below, in the shop's order. Never itself, never one with nothing in stock.
- **Popular** (`Shop::popular(4)`): first those marked `is_featured` (the toggle that exists, renamed "Best seller"), then
  the most ordered of the last 90 days (orders not cancelled and not suspect). Cached for an hour.
- The package's product page shows "Related goods", the catalogue's first page "Best sellers". nyam's theme: related in
  place of its own "other goods" (same category, already there), "Best sellers" on the home page and in a category's side
  column in place of the one "featured" product.

### Approaches

| Question | Chosen | Rejected, and why |
|---|---|---|
| Events | `hataTrack` in Hata | Google's code in each theme: repeated on every site, ignores consent. Sending from the server: needs tokens, consent harder |
| Stock | a switch per variant | quantities: a stock ledger someone has to keep up |
| Terms | a line, a tick by setting | a tick always: in the buyer's way |
| Popular | hand marks, filled by orders | orders alone: a new shop has none; the old shop's orders hold buyers' personal data |

## Plan

Native execution in one session, one final review. Focused tests per task; full suites at the end. Every change updates
the section's spec (and `website/` for Hata) in the same commit. Lines go into every language the file's neighbours have.
A shipped migration is never edited.

**Review focus:** a variant goes out of stock while in a cart or an open "Buy now" dialog; consent given after the events
of a page; a repeated sending of an order counted twice; a theme that does not include the new partials (the order must
still be taken when no tick is required); a picked related product that was deleted or has no translation in the language.

### Task 1 — Hata: `hataTrack` (branch `shop-events`, v0.57.0)

Files: `src/Analytics/{Tracker,BuiltInTrackers,SiteAnalytics}.php`, `resources/js/consent.js`,
`resources/views/partials/site/analytics.blade.php`, `dist/`, `docs/specs/analytics.md`, `website/`,
tests `tests/Feature/Analytics/PublicPagesTest.php`, `tests/Browser/ConsentTest.php`.

Interface: `Tracker::event(string|Closure|null $code): self` — JavaScript of a `function (name, data) {…}`;
`window.hataTrack(name, data)`. The partial prints a stub before the module
(`window.hataTrack=window.hataTrack||function(n,d){(window.hataTrack.q=window.hataTrack.q||[]).push([n,d])}`) that
`consent.js` replaces, only while a tracker is on: a caller writes `window.hataTrack?.(…)`.

- [ ] Failing browser tests with a test tracker recording calls: no call before the yes; after it the earlier events of
  the page arrive once each, in order; after a no, none; with the switch off, at once.
- [ ] Failing page test: the stub and each tracker's event code are printed, nothing without a tracker.
- [ ] Implement; a tracker whose code throws does not stop the others. Meta maps the four names, others are ignored.
- [ ] `npm run build`, tests green, commit.

### Task 2 — Terms (hata-shop, branch `before-launch`)

Files: new migration `2026_12_31_000017` (orders: `terms_accepted_at`, `terms`), `ShopOrderSettingsPage`, new
`src/Support/Terms.php`, new `resources/views/site/partials/terms.blade.php` (included by `order-form`),
`OrderController`, `OrderRequest`, `PlaceOrder`, the admin order view, `resources/js/shop.js` (sends `accept`),
`resources/lang/*`, `docs/specs/{cart-checkout,settings,orders}.md`, `docs/{setup,theme-guide}.md`,
test `tests/Feature/CheckoutTermsTest.php`.

Interface: `Terms::links(string $locale): array{terms: ?string, privacy: ?string}`, `Terms::needsTick(string $locale): bool`;
`OrderRequest::$terms: ?array`. Field name `accept`, error key `accept`.

- [ ] Tests: no links → no line, order taken, both columns null; links → line with them, both columns filled; a language
  without its own takes the default's; tick on and `accept` missing → 422 on `accept`, nothing stored; a repeat of a
  placed order is not asked again.
- [ ] Implement, green, commit.

### Task 3 — Stock

Files: new migration `2026_12_31_000018` (`in_stock`), `Variant`, `Product`, `ProductResource` (toggle, publicMeta,
publicViewData), `Cart/Quote`, `ChangeOrderGoods`, views `product`, `partials/{buy,product-card}`, lang,
`docs/specs/{catalogue,cart-checkout,orders}.md`, test `tests/Feature/StockTest.php`.

Interface: `Variant::$in_stock: bool`; `Product::inStockVariants(): Collection`; `Product::defaultVariant()` is the first
in stock, else the first active; `Quote::of(array $items, string $locale, bool $anyStock = false)`.

- [ ] Tests: quote lists it in `gone`; placing answers 409 with nothing stored; `ChangeOrderGoods` adds it; the product
  page has no buy buttons for it and says so; `?variant=` of it shows it marked; `OutOfStock` in the markup; a card of a
  product with none says so.
- [ ] Implement (`gone` line reworded to "no longer available"), green, commit.

### Task 4 — Shop events (needs Task 1; `composer.json` `^0.57`)

Files: new `src/Support/ShopEvents.php`, `resources/js/shop.js`, new `partials/view-item.blade.php` (in `product`),
`QuoteAnswer` (items gain `sku`), `OrderController` (answer gains `purchase`), `docs/specs/cart-checkout.md`,
`docs/theme-guide.md`, tests `tests/Feature/ShopEventsTest.php`, `tests/Browser/CheckoutTest.php`.

Interface: `ShopEvents::item(Product, Variant, int $quantity = 1): array`, `ShopEvents::purchase(Order): array` (the data
shape of design 3; `item_id` is the sku, else the variant id). The partial prints `<script type="application/json"
data-shop-view>`. `localStorage` `hata-shop-purchase` holds the unsent purchase for a day; the last sent
`transaction_id` is remembered.

- [ ] Tests: the answer's `purchase` has number, total and lines and none of name, phone, email, address; browser: each of
  the four events once for its action, `purchase` once after the thank-you page is reloaded and after a repeated sending.
- [ ] Implement; `add_to_cart` asks a quote of the one line only when `window.hataTrack` exists. Green, commit.

### Task 5 — Related and popular

Files: new migration `2026_12_31_000019` (`shop_products.related` JSON of translation groups), `Product`,
`ProductResource` (`CheckboxList` `related`, shared), new `src/Support/Recommendations.php`, `Shop`, views `product`,
`catalog`, lang, `docs/specs/{catalogue,settings}.md`, test `tests/Feature/RecommendationsTest.php`.

Interface: `Shop::related(Product $product, int $limit = 4): Collection<int, Product>`,
`Shop::popular(int $limit = 4): Collection<int, Product>`: public products of the page's language with variants and
pictures loaded.

- [ ] Tests: picked ones win; none picked → the category's without itself; featured first then by quantity ordered;
  cancelled, suspect and older than 90 days not counted; nothing in stock, deleted or untranslated left out; a fixed
  number of queries.
- [ ] Implement (cache ids for an hour, per limit), green, commit.

### Task 6 — nyam-nyam (branch `before-launch` off `site`)

Files: `themes/nyam` (checkout and quick-order include the terms partial; `partials/offer` and `components/cost` show out
of stock; product page includes `view-item` and uses `Shop::related`; home gets "Best sellers"; the category's side block
uses `Shop::popular`), `themes/nyam/src/Theme.php` (`others()`, `featured()` removed), lang, CSS, tests,
`docs/admin-steps.md` (set the two links; analytics numbers).

- [ ] Tests, then the owner's word for `php artisan migrate`, then a browser pass at 1280 and 390 px.

### Finish

- [ ] Full suites (SQLite, MySQL, PostgreSQL, browser) in both packages; one final review; fixes.
- [ ] Owner's yes → release Hata v0.57.0, hata-shop v0.3.0, update and push nyam-nyam.

The texts of the terms and the privacy page are not part of this: drafts can follow, the seller's details come from the
owner, and a lawyer should look at them.

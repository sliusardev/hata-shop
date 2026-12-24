# Hata Shop: design

Date: 2026-12-22. Status: approved by the owner on 2026-12-23; brought up to Hata v0.39.1 on 2026-12-23. Package `sliusardev/hata-shop`, namespace `HataShop\`,
folder `~/Herd/hata-shop`. "Call" marks a decision made by the author, open to correction.

## Intent

An e-commerce plugin for Hata, connected as a Filament plugin is, good enough to run a small manufacturer's or
retailer's shop: a catalogue, a cart, an order the manager confirms by phone, letters. The first site on it proves it.

**Goals**
- A site gets a working shop by requiring the package, listing one plugin and drawing (or not) its theme views.
- An order is never lost: it is a database record first and a letter second.
- Prices are always the server's.
- Catalogue pages cost no cart query and no Livewire, and no session beyond the one Hata starts for any record's page.
- Everything in the admin stands on Hata's Resource/Page/Form/Action/Widget API, extendable through its registries.

**Non-goals of v1** (each has a seam, none is built): online payment, discounts and coupons, stock, customer accounts,
waybills (TTN), reviews, several currencies, product filters, product import, migration of another shop's orders.

**Anti-goals:** anything about one client in this package; a price, title or total accepted from the browser; a second
form or table engine beside Hata's; shop code inside Hata's core.

## Approaches

1. **A separate Composer package from the start: chosen by the owner (2026-12-22).** Clean border, reusable; costs a
   second repository and a small plugin API in Hata.
2. The shop inside the first site, extracted later. Faster start, then a rewrite.
3. The shop in Hata's core. Ruled out earlier by the owner: the shop is a module.

## What stands on Hata (v0.39.1), and what Hata still needs

| Need | From Hata |
|---|---|
| Connecting to a panel | `Hata\Panels\Plugin` (v0.34.0); the test package `workbench/packages/reviews` is the pattern |
| Switches | features `cart` and `quick-order`, category `shop` (v0.35.0). Off is off on the server too: a 404 for the pages and endpoints |
| `Product` structured data | `PageMeta::schema()` in the product's `publicMeta()` (v0.38.0) |
| Orders as a file | an `OrderExporter` on the resource (v0.39.0) |
| Telegram, Slack, webhook for a new order | the shared channels, `Hata::channels()` and `ChannelMessage` (v0.33.0) |

The site connects the shop in its subclass of `AdminPanelProvider`:

```php
return parent::panel($panel)->plugins([ShopPlugin::make()]);
```

`HataShopServiceProvider` (auto-discovered) loads config, migrations, translations, views, routes, features
and the public source; `ShopPlugin` places resources, pages, widgets and the menu group on a panel.

**Part 0, a change in Hata, first:** `Repeater::make('variants')->relationship()->sharedByTranslations()`: the rows belong
to the translation group. Read from Hata's code on 2026-12-23: saving takes the relation's `getParentKey()`, so editing works from
every language, but
- the form of a **new translation** is filled without rows, so shared variants are not seen, and "Copy from" brings them
  without ids, so saving would insert them **a second time** into the group;
- a row's id is refused on a record not saved yet.

With the method, a new translation shows the group's rows with their ids, and saving updates them. Spec, tests and guide in Hata, a
release of its own (v0.41.0, after the sign-in pages).

## Data

Money is `decimal(12,2)`, computed in integer minor units by one `Money` class; one currency from the config (`UAH`).

**`shop_categories`** (`translatable`, `publishable`, `softDeletes`, `sluggable`): `parent_id` (nullable), `title`,
`description`, `image_id` (shared), `position` (shared).

**`shop_products`** (the same four): `category_id` (one category, of the product's language), `title`, `summary`, `body`,
`sections` (rows of title + rich text, the tabs of a product page), `image_id`, `gallery`, `weight_g`, `is_featured`,
`position` (the last five shared).

**`shop_variants`**: `product_group` (ULID, indexed), `sku` (nullable, unique), `units` (nullable int: packs in a box),
`label` (nullable, for what `units` cannot say), `price`, `old_price` (nullable), `is_active`, `position`.
- **Variants belong to the translation group, not to a product row**, so a price is entered once for all languages:
  `hasMany(Variant::class, 'product_group', 'translation_group')`, edited by a relationship `Repeater` with `sharedByTranslations()` (Part 0). **The first test of the package proves it**:
  create, add a translation (empty and copied), edit from another language, replicate.
- The form says under the rows that they are shared by every language.
- A product always has at least one variant; the first active one is the default. None active: "not available", no button.
- The visible name comes from a language line ("Box of :count packs"), else `label`.
- With more than one active variant each has a visible name, and no two the same: the form refuses the rest. An old price is
  higher than the price.
- Products do not leave or join a translation group (`allowsTranslationRegrouping()` is false), so variants are never orphaned or
  mixed (Call: `UnlinkTranslation` writes past the model, so there is no place to copy them). A translation is made from the
  product's form. Deleting the last record of a group for good deletes them.

**`shop_orders`**: `number` (unique), `token` (ULID, the thank-you address), `idempotency_key` (unique), `status`,
`source` (`cart`, `quick`), `locale`, `name`, `phone` (normalised), `email` (nullable), `delivery_method`, `delivery`
(JSON), `payment_method` (nullable), `comment`, `currency`, `total`, `manager_note`, `page_url`, `ip`, timestamps.

**`shop_order_items`**: `order_id`, `variant_id` (nullable, `nullOnDelete`), and a **snapshot**: `title`,
`variant_name`, `sku`, `url`, `unit_price`, `quantity`, `total`. Editing or deleting a product never changes an order.

**`shop_order_events`**: `order_id`, `type`, `data` (JSON), `user_id` (nullable), `created_at`: the history.

**`shop_sequences`**: the next order number, locked in the order's transaction, so numbers have no gaps or repeats.
`shop:` is not a prefix Hata uses, so the command is `hata:shop-order-number {next}`: it sets where numbering continues.

## Public addresses

- Categories: `PublicAddress::base(config('hata-shop.catalog_bases'))`, a base per language. **Flat: a category's parent
  is not in its address** (Call: short addresses, and moving a category breaks none).
- Products: `PublicAddress::under(CategoryResource::class, 'category')` → `/<base>/<category>/<product>`.
- The base's page lists the top categories. A category's page lists its subcategories and the products of itself and
  everything below it, 24 a page.
- Cart, checkout and thank-you: a public source `shop` (`PublicSource`), with a base per language
  (`hata-shop.cart_bases`, a checkout segment per language). `noindex`, not in the sitemap, `no-store`.
- `?variant=<id>` on a product selects a variant; the canonical address never carries it.
- A site replaces a resource by its subclass through the config, as with `UserResource`.
- `Product` JSON-LD with an `Offer` per active variant is a `schema('product', …)` block of the resource's `publicMeta()`.

## Cart

In the browser: `localStorage` holds `{v: 1, items: [{id: <variant>, qty}]}` and nothing else. The header counter is
read from it, so a catalogue page needs nothing from the server. Tabs stay in step through the `storage` event.

`POST /_shop/{locale}/quote` with ids and quantities answers with names, prices, totals, what is no longer sold, and the
rendered HTML of the lines (the theme's view). Quantity 1 to 999, 50 lines at most.

The package ships one small script without dependencies (`shop.js`, `data-shop-*` attributes): add, counter, cart page,
quick order, checkout, delivery suggestions. A theme may use its own against the same endpoints. Without JavaScript the
product page shows the shop's phone numbers.

## Placing an order

Two entrances, one action (`HataShop\Actions\PlaceOrder`): the checkout page, and "Buy now", a dialog with one variant,
a quantity and the same form.

| Field | Rule |
|---|---|
| Name | required, up to 120 |
| Phone | required; Ukrainian formats become `+380…`, a foreign number needs `+` and 10 to 15 digits |
| Email | optional; when given it must be valid |
| Delivery method | the enabled ones; the choice is hidden when there is one |
| City, branch or address | optional: the manager settles it by phone |
| Payment method | shown only when the site enables more than one |
| Comment | optional, up to 2000 |

`POST /_shop/{locale}/orders`, in order:
1. The request's origin, the hidden field (a filled one gets a normal-looking success and stores nothing), the limit of
   5 placed orders per IP in 10 minutes (refused attempts do not count).
2. Validation, in the visitor's language.
3. Variants are read with their current prices. The form sends the total the buyer saw; **when it differs, or
   something is no longer sold, the answer is 409 with a new quote** and the buyer confirms again.
4. One transaction: the number, the order, the items, the event. A repeated `idempotency_key` returns the order already
   made, so a double click or a retry makes one order. While that order is `new`, other contacts or delivery in the retry replace
   its own (the buyer never saw the answer and corrected the phone); the event `corrected` keeps what they were.
5. After the commit: `OrderPlaced`, then letters and the bell, all queued. **Mail that fails never fails the order.**
6. The answer is the thank-you address (`…/<token>`): number, lines, total, what happens next. No name, phone or address
   is printed there, since the link may be shared. The cart is emptied.

## Letters

Queued, HTML and plain text, table layout with inline styles.

- **To the manager:** the proven content: number, date, source, language; a summary (total, positions, delivery); "Call"
  and "Write" buttons; buyer, delivery, comment; the table of goods with a phone layout; Reply-To the buyer; the subject
  with number, name and total. New: "Open in the admin". The IP is left out of the letter (it is in the order).
- **To the buyer**, when there is an email, in the order's language: number, goods, total, delivery, what happens next,
  the shop's phones. Reply-To the shop.
- **Channels:** in the shop's settings the manager ticks Hata's channels that hear of a new order (Telegram, Slack, webhook). A
  queued job per channel sends a `ChannelMessage` (`order.placed`: number, name, phone, goods, total, the admin link); its result is an
  event of the order too, with Send again. Hata's delivery log belongs to form messages, so it is not used here.
- Views `hata-shop::mail.*`, overridable; brand name, logo and colours from the settings.
- Each letter's result is an event of the order. After the last retry the order shows "letter not sent", with **Send
  again**. The queue needs a worker; the setup guide says how to run one from cron.

## Delivery and payment

`DeliveryMethod`: `key()`, `label($locale)`, `fields()`, `rules()`, `summary(array $data)`. Built in:
- **Nova Poshta:** city and branch suggestions through the site's own endpoints (`/_shop/delivery/…`), cached for a day,
  limited per IP; the API key stays on the server. When the service does not answer, the fields take free text.
- **Ukrposhta:** city, and postcode or address, as free text.

The buyer pays the carrier; the total holds goods only and says so.

`PaymentMethod`: `key()`, `label($locale)`, `instructions($locale)`. Built in: card transfer and bank transfer, both off
by default: payment is agreed on the phone. An online provider later adds `start(Order)` and a callback.

Both are registries a site or another module adds to.

## Admin

Menu group "Shop". Every screen meets Hata's bar for client-facing UI.

- **Orders** (`shop-orders`): export to XLSX and CSV, tabs by status with counts, search by number, name and phone, filters by date, source and
  delivery. Not created by hand in v1. The page: summary, goods, buyer, delivery, note, history; Call and Write.
  - Statuses `new`, `confirmed`, `shipped`, `completed`, `cancelled`; any change is allowed and recorded (Call: a small
    shop corrects its own mistakes).
  - While `new` or `confirmed`, the manager changes quantities, removes and adds goods at current prices; the total is
    counted again and the change is recorded.
- **Products** (`shop-products`): list with picture, category, price "from", state; form with variants; Replicate.
- **Categories** (`shop-categories`): ordered by drag.
- **Shop settings** (a `SettingsPage`): letter recipients, channels, phones (hidden when the site gives them in code,
  `Shop::phonesUsing()`, so a site with phones in its global fields enters them once), delivery and payment methods, Nova Poshta key
  (encrypted), letter branding.
- **Widgets:** new orders and this month's sum, orders by day, latest orders.
- Permissions per resource through `PermissionRegistry`; the bell reaches users who may view orders.

## Theme

Built-in plain Blade views for every page. A theme overrides categories and products at `theme::resources.<key>.*` as for
any resource, and the shop's own at `theme::shop.{cart,checkout,thanks,quick-order,lines}`, else `hata-shop::site.*`.

## Cost per request

| Page | On top of Hata |
|---|---|
| Any page | none (the counter is the browser's) |
| Category | the variants of the listed products; its subcategories; its parents in the trail, when it has some |
| Product | its variants; its category's parents in the trail, when it has some; the pictures inside its sections, when there are some |
| Quote | one query for variants, one for their products |

Asserted by tests.

## Tests

Pest on Testbench, as in Hata. First of all: a forged price or total changes nothing; a changed price gives 409; a
double submit makes one order; a failing mailer keeps the order; two orders at once get two numbers; variants are shared
across languages; an order survives its product's deletion; forged delivery and payment keys are refused. SQLite by
default, MySQL and PostgreSQL before a release. The cart in the browser suite.

## Order of work

1. `sharedByTranslations()` in Hata, released.
2. Package skeleton, categories, products, variants, public pages.
3. Cart, quote, checkout, `PlaceOrder`, delivery.
4. Letters, channels, orders in the admin with export, settings, widgets.
5. Docs, suites on three databases, final review, `v0.1.0`.

## Left to the builder

Class and file layout, index choice, the exact look of built-in views, wording of language lines (en, uk; public lines
also ru).

## The repository

**Public** (owner, 2026-12-22). So it holds no client's name, texts, prices, addresses, photos or orders, in code, tests,
fixtures, docs or commit messages: a site's data lives in the site. Examples and test data are invented.

Licence: MIT, as Hata (owner, 2026-12-22).

## Changes

- **2026-12-23, while planning the catalogue** (`docs/superpowers/plans/2026-12-23-catalogue.md`): Hata v0.41.0 lacks five general things,
  built there first (v0.42.0): the fewest rows of a relationship `Repeater`; a resource's own public view behind the
  theme's; a trail for a tree the address does not show (addresses are flat, so a subcategory's page would not name its
  parent); ordering a list by drag, which exists for form rows only; a place in the built-in layout's head for a package's styles.
- The cost table counts the queries for subcategories, parents and the sections' pictures, which it had left out.
- Categories keep their translation group too (Call): moving one to another language would leave its subcategories behind.
- Deleting a category for good leaves its products and subcategories in place without a category, with redirects (Call).
- **2026-12-23, while planning the cart** (`docs/superpowers/plans/2026-12-23-cart.md`): an order's totals are `decimal(18,2)`, since
  the largest cart does not fit in 12 digits; the IP is stored masked, as Hata's form messages store it (Call); a quote costs a third
  query, for the pictures of its lines; a repeated `idempotency_key` is answered before the price check, or a retry after a price
  change would ask to confirm an order already made; the payment methods come with the settings page, which holds their texts.
- **2026-12-23, the owner's wish:** the admin has a section of templates of the messages sent to customers, for email and for the other
  channels. It is designed together with the letters (step 4).
- **2026-12-24, after the review of the cart:** a press on "Place the order" right after a change of quantity sends the new total at once
  only when the prices and the goods are those the buyer saw; else it shows them and waits for a second press. A query the
  carrier refuses for its letters or its city is an empty list, not an outage. A language without a cart takes no orders. The
  owner's decision: a retry corrects the contacts and delivery of an order that is still `new`. The manager's letter of step 4 must
  tell of such a correction.
- **2026-12-24, the owner's wish: the cart at a glance.** Pointing at the cart with a mouse opens a panel with its goods, last added
  first, the total and "Go to the cart"; it opens for five seconds after "Add to cart" too, also on a phone. A click on the cart
  leads to the cart. A page asks for a quote only when the panel opens: one per adding, one per first look.
- **2026-12-24, the owner's decision:** the templates of messages to customers are a section of Hata itself; the shop adds its events
  to it (order accepted, confirmed, sent).
- **2026-12-24, the owner's decision while building the settings:** the payment methods are a classic shop's: pay on
  delivery (added), transfer to a card, bank transfer. All off at first. The only enabled one is stored without asking.
  Online payment stays out of v1. The settings page holds no letter recipients, channels or branding: the templates of
  Hata have them.

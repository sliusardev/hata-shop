# Setting up Hata Shop

## Install

1. Require the package (a site on Hata 0.54.2 or newer):

   ```bash
   composer require sliusardev/hata-shop
   ```
2. List the plugin in the site's panel, a class named in `config('hata.panels')`:

   ```php
   use Hata\Panels\AdminPanelProvider;
   use Hata\Panels\Panel;
   use HataShop\ShopPlugin;

   class SiteAdminPanelProvider extends AdminPanelProvider
   {
       public function panel(Panel $panel): Panel
       {
           return parent::panel($panel)->plugins([ShopPlugin::make()]);
       }
   }
   ```

3. `php artisan vendor:publish --tag=hata-shop-config`, then set the currency and the catalogue's addresses.
4. `php artisan migrate`
5. `php artisan hata:permissions-sync`, then give the roles their permissions in the admin.

The stylesheet and the script (`shop.js`) are published with Hata's own (`--tag=hata-assets`), or alone with `--tag=hata-shop-assets`.
A published copy does not change by itself: after an update of the package publish again, with `--force`, unless the site's
Composer scripts already do. An old script may not send what the server now asks for, such as the answer of the check for
robots.

After an update of the package run `php artisan migrate`: 0.2.0 adds the titles and descriptions for search engines.

## Addresses

`catalog_bases` holds the first part of every address, per content language; a language left out has no catalogue.

| Page | Address |
|---|---|
| Top categories | `/catalog` |
| A category, at any depth | `/catalog/<category>` |
| A product | `/catalog/<category>/<product>` |
| A product with a variant chosen | `…/<product>?variant=<id>` |

A category's parents are in the trail, not in the address. The canonical address never carries `?variant=`; a wrong one
opens the default variant.

Unpublishing a category, or moving it to the trash, takes its products off the lists; their own pages still open. To hide
a product, unpublish the product.

## Cart and orders

`cart_bases` and `checkout_segments` hold the addresses per content language. Nothing can be ordered in a language left
out of `cart_bases`.

`search_bases` holds the search's. A base is taken even while its feature is switched off, so no page of the site may have
it. A layout prints the box with `@include('hata-shop::site.partials.search')`, or links `HataShop\Shop::searchUrl()`,
which is null when there is no search.

A shop that had goods before the search came makes them findable once: `php artisan hata:resources-reindex-search`.

| Page | Address |
|---|---|
| Cart | `/cart` |
| Checkout | `/cart/checkout` |
| Thank you, one per order | `/cart/<token>` |

- The cart lives in the browser (`localStorage`: ids and quantities). Prices, names and totals are always the server's.
- Two features (admin, "Features") switch the entrances: `cart` and `quick-order` ("Buy now"). Off, their pages and
  endpoints answer 404; an order's thank-you page stays open.
- `php artisan hata:shop-order-number 1500` sets the number the next order gets; numbers never go back.
- An order placed dispatches `HataShop\Events\OrderPlaced`, after it is stored. A listener that fails does not fail the order.
- A new order corrected by the buyer (same key, other contacts or delivery) dispatches `HataShop\Events\OrderCorrected`.

The phones a buyer without JavaScript is told, in a provider's `boot()`:

```php
Shop::phonesUsing(fn (): array => array_column(global_field('phones', []), 'number'));
```

### Customer accounts

Off at the start. To open them:

1. `php artisan migrate`
2. Site settings → Access: open sign-up, and switch on "New users confirm their email". Without the second, somebody may sign up with
   another's address; they would still not see that person's orders until the address is confirmed.
3. "Features" → "Customer accounts".

| Page | Address |
|---|---|
| Orders | `/account` |
| An order | `/account/<number>` |
| Details | `/account/details` |

`account_bases` and `account_segments` hold the addresses per content language. They are the shop's while the feature is off too, as
the cart's are: a site with a page of its own at such an address gives the account another one, or `null`. Put the link in the site's header:

```blade
@if (HataShop\Shop::accountUrl())
    <a href="{{ HataShop\Shop::accountUrl() }}">Account</a>
@endif
```

A theme draws its own pages; none of them needs a query:

| View | Gets |
|---|---|
| `shop/account/orders` | `$orders` (a paginator, each with `pieces`), `$again` (by an order's id), `$askToConfirm` |
| `shop/account/order` | `$order`, `$steps` (`[status, when]`), `$pictures` and `$links` (by a line's id), `$again` |
| `shop/account/details` | `$customer`, `$methods` |
| all three | `$user`, `$ordersUrl`, `$detailsUrl` |

- "Order again" is a link to the cart with what to put there: `data-shop-again="{{ json_encode($again) }}"`; leave it out when the list is empty.
- `$status->buyerLabel()` is a status in the buyer's words.
- The forms post to `route('hata-shop.account.details', ['locale' => app()->getLocale()])`, and so `email`, `password`, `confirm` and `delete`. Their
  errors are in bags of these names, what was saved in `session('shop-account')`. `hata-shop::site.partials.account-field` draws a field with its error.
- `data-shop-details` on the form of the details shows only the fields of the chosen delivery, `data-shop-method` on each group.
- `shop/thanks` also gets `$accountUrl` and `$registerUrl`, each may be null.

### Orders in the admin, and messages

"Orders" is a list with a tab per status and a card: goods, buyer, delivery, history and where the messages went. The
statuses are new, confirmed, shipped, completed, cancelled; any change is recorded. The goods of a new or confirmed order
can be changed, and with them its total. Who the buyer of a closed order is can be erased for good. Permissions:
`shop-orders.view`, `shop-order-changes.edit` to change the status, the note and the goods, `shop-order-messages.send` for
"Send again" and `shop-order-buyers.erase` to erase a buyer's data; after an update run
`php artisan migrate` (until then a new order is refused) and `php artisan hata:permissions-sync`. A new order rings the bell of everyone who may view orders.

| Message ("Templates") | To | At the start |
|---|---|---|
| `shop.order-team` | the channels picked for it | on, no channel picked |
| `shop.order-customer` | the buyer's email, in the order's language | off |

A new order sends both, a corrected one the team's again, marked. Set the channel up ("Channels") and pick it for the
team's message. `reply_to` in `config/hata-shop.php` is where a buyer's answer goes. The letters are
`hata-shop::mail.shop-order-team.table` (the default) and `.full`, and `…shop-order-customer.full`; a site draws its own under `resources/views/hata/mail/`
(`hata:mail-layout`), and the words are edited in the admin.

### Export, filters and the dashboard

The list of orders is narrowed by date, delivery, payment and source, and exported to XLSX or CSV: a row an order, its
goods in one cell. The permission is `shop-orders.export`; after an update run `php artisan hata:permissions-sync`. More or
other columns: extend `HataShop\Exports\OrderExporter` and name it in your subclass of the orders resource.

The dashboard shows those who may view orders how many are new, the month's orders and their sum (cancelled ones aside),
orders by day for 30 days and the newest orders. A site removes or moves one with `Hata::dashboard()`, by the keys
`order-stats`, `orders-chart` and `latest-orders`.

### Delivery

`delivery` lists the methods offered, in order: `nova-poshta`, `ukrposhta`. Nova Poshta offers cities and branches while
the buyer types (`NOVA_POSHTA_KEY` in `.env`; it is asked without a key too); when it does not answer, the fields take any
text. A method of one's own extends `HataShop\Delivery\DeliveryMethod`:

```php
Shop::deliveryMethods()->add(new Courier('courier')); // then 'courier' in the config's `delivery`
```

### Payment and the shop's settings

Shop → Settings (permission `shop-settings.edit`) has a tab each for delivery (the methods, the Nova Poshta key),
payment (the methods and their words for the buyer in each language) and contacts (the shop's phones; only shown where the
site gives them with `Shop::phonesUsing()`). What is saved there is written over `config/hata-shop.php`.

A tab of one's own extends `HataShop\Pages\ShopSettingsPage` and is listed in the panel's `pages()`: its class
`ShopGiftsSettingsPage` is at `…/shop-settings/gifts`. Its fields are named by site settings it has defined, as on any of
Hata's settings pages.

The methods are `on-delivery`, `card` and `bank`, all off at first. Nothing is paid on the site: with more than one the
buyer chooses, the only one is taken without asking, with none the order has no payment method. The words are shown at
checkout, on the thank-you page and in the buyer's letter. A method of one's own extends
`HataShop\Payment\PaymentMethod` and is added in a provider's `boot()`:

```php
Shop::paymentMethods()->add(new Instalments('parts')); // switched on in the settings like the others
```

A theme's own thank-you page includes `hata-shop::site.partials.payment`.

### A method of one's own

Delivery and payment methods are classes, added in a provider's `boot()` of the site or of a package, and switched on
and off on the settings page like the built-in ones. A method that needs a key, an address or a switch of its own
declares the fields; they show in its card of the delivery or payment tab while it is on:

```php
final class Meest extends DeliveryMethod
{
    public function settings(): array
    {
        return [TextInput::make('token')->label('Meest token')->password()]; // a password field is stored encrypted
    }

    // label(), fields(), fieldLabel(); suggest() and suggests() for lists while the buyer types
}

Shop::deliveryMethods()->add(new Meest('meest'));
```

`$this->setting('token')` reads what was saved, else `delivery_options.meest.token` of `config/hata-shop.php` (for a
payment method `payment_options`). A field is never `required()`: the form holds it while the method is off too.

### In a theme

Page by page, what to draw and what each page must have: [theme-guide.md](theme-guide.md). The reference of the markup:

Print the script once in the layout's head: `{{ HataShop\Shop::scripts() }}`. It needs no build and no library. In a language
without a cart, or with both features off, it prints nothing. What it looks for in the markup:

| Attribute | Meaning |
|---|---|
| `data-shop-add="<variant id>"`, `data-shop-buy="<variant id>"` | "Add to cart", "Buy now"; `data-shop-qty="<selector>"` names the input with the quantity, `data-shop-added-text` the words shown for two seconds after adding |
| `data-shop-count` | the number of things in the cart; `hidden` while it is empty |
| `data-shop-peek` around the link to the cart and a `data-shop-panel` | the cart at a glance: opens under the mouse and for five seconds after adding, last added first; not on a page with its own `data-shop-cart` |
| `data-shop-cart`, `data-shop-total`, `data-shop-status` | where the lines, the total and messages go; of several places for messages the last one not inside a `hidden` part speaks, so a page keeps one outside `data-shop-filled` |
| `data-shop-filled`, `data-shop-empty` | shown while there is, or is not, anything in it |
| `data-shop-line="<variant id>"` around `data-shop-quantity`, `data-shop-remove` | one line, in the `lines` view |
| `data-shop-step="1"`, `"-1"` | a button beside an input with a quantity |
| `data-shop-dialog`, `data-shop-close` | the `<dialog>` of "Buy now" and its close button |
| `data-shop-form="cart"`, `"quick"` | the order form; `data-shop-error="<field>"` takes the error of a field |

**The terms** under the button: a theme's own order forms include `hata-shop::site.partials.terms` with `source`
(`cart`, `quick`); it prints nothing until the shop's settings name a page. A form without it gets no order through while
a tick is required.

**A theme's own order forms** (`shop/checkout`, `shop/quick-order`) print `{{ HataShop\Shop::botCheck() }}` inside the
`<form>`, with `<p data-shop-error="_bot_check"></p>` near it. It draws nothing until the check for robots is switched on in
the shop's settings; a form without it then gets no order through.

The parts are ready to include: `hata-shop::site.partials.peek` (the panel, classes `shop-peek`, `shop-peek-goods`), `hata-shop::site.partials.order-form` (`source`, `methods`) and
`hata-shop::site.quick-order`. The list of suggestions the script makes has the class `shop-options`; the wrapper of its
field needs `position: relative`.

On `document` it tells of `shop:changed` (`detail.count`) and `shop:placed` (`detail.source`, `detail.url`), for a notice or an
analytics counter.

### What the script asks

Under `/_shop/<language code>/`, JSON, only from the site's own pages, with no session:

| Request | Answer |
|---|---|
| `POST quote` `{items: [{id, qty}]}` | `{items, gone, count, total, total_text, html}` |
| `POST orders` | 201 `{ok, url}`; 409 `{error: "changed", message, quote}`; 422 `{errors}`; 429 `{message}` |
| `GET delivery/<method>/<field>?q=&refs[city]=` | `{options: [{label, ref}]}` |

## Changing a resource

Extend the package's class and name yours in `config/hata-shop.php`:

```php
'resources' => [
    'categories' => CategoryResource::class,
    'products' => App\Hata\Resources\ProductResource::class,
],
```

## A theme's own pages

Without them the package's plain pages are drawn. A theme replaces each with a view in its folder:

| View | Receives, besides Hata's variables |
|---|---|
| `resources/shop-categories/list.blade.php` | `records`: the top categories, `publicImage` loaded |
| `resources/shop-categories/show.blade.php` | `subcategories` (public, `publicImage` loaded); `records`: the products of the category and of everything below it, 24 a page, `publicImage` and `variants` loaded; `filter`: what the address asks of them and what there is to choose ([filters](specs/filters.md)) |
| `shop/search.blade.php` | `q`: the words, empty at first; `records` and `filter` as a category's, null without words; `catalogueUrl` ([search](specs/search.md)) |
| `resources/shop-products/show.blade.php` | `variants`: those sold; `variant`: the chosen one, null when nothing is sold; `characteristics`: `name`, `value`, `colors` of what it has ([characteristics](specs/characteristics.md)); `sections`: a list of `title` and `html` |
| `shop/cart.blade.php` | nothing: the script fills it |
| `shop/checkout.blade.php` | `methods`: the delivery methods offered |
| `shop/thanks.blade.php` | `order`, its `items` loaded; print nothing of the buyer there, the address may be shared |
| `shop/lines.blade.php` | `quote`: `lines` (each `title()`, `variantName()`, `url()`, `price()`, `total()`, `quantity`, `product` with `publicImage`), `total()`, `count()` |

What a view needs of a product, with no query:

- `$product->priceLine()`: "from 120 ₴", or "Not available"
- `$product->defaultVariant()`: null when nothing is sold
- `$variant->name()`, `$variant->price()->format()`, `$variant->oldPrice()?->format()`, `$variant->unitPrice()?->format()` (one pack of a box)

And of the catalogue, for a menu, cards or chips (`HataShop\Shop::catalogue()`, three queries a page at most):

- `->top()`, `->below($category)`: the public categories, `publicImage` loaded
- `->count($category)`: how many products its page lists

A product describes itself to search engines (schema.org `Product`, an `Offer` for each variant sold) whatever draws it.

## Taking money online

1. Add a gateway in "Payment gateways" (Hata's; monobank, WayForPay, LiqPay, Stripe, PayPal, Paddle or your own class).
2. In the shop's settings, "Payment", tick its method and say when the buyer pays: at checkout or after confirmation.
3. The queue and the cron must run: money received is told by a queued listener, and `hata:payments-check` asks the
   service about what it did not say.

A gateway in test mode is not offered to buyers in production.

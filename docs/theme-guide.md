# Adding the shop to a site's theme

For a site that already has its theme and now sells. What to add to the layout, which pages to draw, what each must have.
Hata's own [theme guide](https://github.com/sliusardev/hata/blob/main/docs/theme-guide.md) comes first: it explains what a
theme is. Install the shop by [setup.md](setup.md).

## What you have before drawing anything

The package draws every page of the shop, so it sells from the first day. Those pages wear **Hata's plain layout, not your
theme's**: no header, menu or footer of yours. Replace them one at a time by putting a view with the same name into your
theme's folder. A view of yours that fails to render falls back to the package's.

So work in this order, and the shop looks like the site after each step:

1. The layout: script, cart, search, account.
2. Catalogue, category, product: what a visitor sees.
3. Cart, checkout, "Buy now", thank-you page: where money is.
4. Search and the buyer's account.

Every view below starts with your layout, as your other pages do (`@extends('theme::layouts.main')`).

## 1. The layout

```blade
<head>
    ...
    {{ HataShop\Shop::scripts() }}
</head>
<body>
    <header>
        ...
        @include('hata-shop::site.partials.search')
        @include('hata-shop::site.partials.cart-link')
        @if (HataShop\Shop::accountUrl())
            <a href="{{ HataShop\Shop::accountUrl() }}">...</a>
        @endif
    </header>
    ...
    @stack('overlays')
</body>
```

- `scripts()` is **required**: without it no button works. It needs no build.
- The three partials print nothing while their part is switched off. Each may be your own markup instead.
- `@stack('overlays')` is for your dialogs, outside any element that clips or moves them.
- Using the package's partials or class names (`shop-*`)? Add `<link rel="stylesheet" href="{{ HataShop\Shop::stylesheet() }}">`
  before your own stylesheet. With markup of your own you need neither.

A cart button of your own:

```blade
@if (HataShop\Shop::cartUrl() !== null)
    <div data-shop-peek>
        <a href="{{ HataShop\Shop::cartUrl() }}">Cart <span data-shop-count hidden></span></a>
        @include('hata-shop::site.partials.peek')   {{-- the cart at a glance, optional --}}
    </div>
@endif
```

```
| logo   menu            [ search      ]  account  Cart (2) |
                                                  +---------------+
                                                  | last added    |  <- data-shop-panel
                                                  | total  [open] |
                                                  +---------------+
```

## 2. The pages

| Page | Your file in the theme | The package's view to start from |
|---|---|---|
| Catalogue (top categories) | `resources/shop-categories/list.blade.php` | `site/catalog` |
| Category | `resources/shop-categories/show.blade.php` | `site/category` |
| Product | `resources/shop-products/show.blade.php` | `site/product` |
| Search | `shop/search.blade.php` | `site/search` |
| Cart | `shop/cart.blade.php` | `site/cart` |
| Lines of the cart | `shop/lines.blade.php` | `site/lines` |
| Checkout | `shop/checkout.blade.php` | `site/checkout` |
| "Buy now" | `shop/quick-order.blade.php` | `site/quick-order` |
| Thank you | `shop/thanks.blade.php` | `site/thanks` |
| Buyer's orders | `shop/account/orders.blade.php` | `site/account/orders` |
| One order | `shop/account/order.blade.php` | `site/account/order` |
| Buyer's details | `shop/account/details.blade.php` | `site/account/details` |

The views are in the package's `resources/views/`. Copy one, give it your layout and change the markup: the attributes are
already in place. No view needs a query of its own.

### Catalogue

Gets `$records`: the top categories with `publicImage`, a paginator.

```
| Our products                              |
| [picture]   [picture]   [picture]         |
| Cereals     Drinks      Snacks            |
```

Must: a link to each (`$category->publicUrl()`), a line for an empty list. May: counts
(`HataShop\Shop::catalogue()->count($category)`), subcategories (`->below($category)`).

### Category

Gets `$record` (the category), `$subcategories`, `$records` (products of the whole branch, a paginator) and `$filter`
(null when there is nothing to filter).

```
| Home > Our products > Cereals                     |
| Cereals        [subcategory] [subcategory]        |
| +----------+   sort: [ cheap first v ]            |
| | filters  |   chosen: (sugar free x)  clear      |
| |          |   [card] [card] [card]               |
| |  [apply] |   [card] [card] [card]    < 1 2 >    |
| +----------+                                      |
```

Must: the products, pagination, "nothing found" when `$records` is empty. With filters: **one `<form method="get">`** around
filters and sorting, so they work without a script. Ready pieces: `hata-shop::site.partials.goods` (all of the list),
`.filters`, `.sort`, `.chosen`; what `$filter` gives a form of your own is in [filters](specs/filters.md#in-a-theme).

### A product card

Used by the category and the search; keep it in a partial of your own. `$product` comes with `publicImage` and `variants`
loaded.

```blade
@php($found = isset($filter) ? $filter->matched($product) : null)
<a href="{{ $product->publicUrl() }}@if ($found)?variant={{ $found->id }}@endif">
    ...picture, {{ $product->title }},
    {{ $found ? $found->price()->format() : $product->priceLine() }}
</a>
```

`priceLine()` says "from 120 ₴", or "Not available". A buy button on a card is
`data-shop-add="{{ $product->defaultVariant()->id }}"`, when `defaultVariant()` is not null.

### Product

Gets `$record`, `$pictures`, `$variants` (those sold), `$variant` (the chosen one, **null when nothing is sold**),
`$characteristics` (`name`, `value`, `colors`), `$sections` (`title`, `html`) and `$fields` (the body among them).

```
| Home > Cereals > Oat flakes                       |
| +-----------+   Oat flakes                        |
| |  picture  |   120 ₴  ~~140~~                    |
| |           |   [400 g] [1 kg]      <- links      |
| +-----------+   [-] 1 [+]  [Add to cart]          |
|  o o o                     [Buy now]              |
| Characteristics ... Description ... Sections ...  |
```

Must:
- the price (`$variant->price()->format()`) and, with no variant, "not available";
- a choice of variants as **links** to `?variant=<id>`, the chosen one marked;
- the buy buttons: `@include('hata-shop::site.partials.buy')`, or your own `data-shop-add` and `data-shop-buy` with
  `data-shop-qty="#<id of the quantity input>"`, offered only when `HataShop\Shop::sells()`; "Buy now" only when
  `hata_feature('quick-order')`;
- "Buy now"'s dialog (below), when you offer it.

May: old price (`oldPrice()`), price of one pack (`unitPrice()`), weight, a gallery, the shop's phones
(`HataShop\Shop::phones()`). Do not add your own schema.org `Product`: the package prints it.

**Analytics:** include `hata-shop::site.partials.view-item` on the product page (it takes `$record` and `$variant`), so
`view_item` is sent; the other three events come from the script by themselves.

**More goods:** `$related` on the product page (draw them as your cards); `HataShop\Shop::popular()` wherever the best
sellers belong, the home page too.

### Cart and its lines

`shop/cart` gets nothing: the cart lives in the browser and the script fills it.

```
| Cart                                              |
| (message)                          data-shop-status
| [lines]                            data-shop-cart |
| Your cart is empty  [to the shop]  data-shop-empty|
| Total: 240 ₴   [Check out]         data-shop-filled
```

Must: all four attributes above, `data-shop-total` inside the filled part, the status **outside** hidden parts, a link to
`HataShop\Shop::checkoutUrl()`, and a `<noscript>` with the phones.

`shop/lines` gets `$quote`, and draws the lines of the cart page, the cart at a glance, the checkout and "Buy now". Each line:
an element with `data-shop-line="{{ $line->variant->id }}"`, inside it two `data-shop-step` buttons (`-1`, `1`), an input
`data-shop-quantity` and a button `data-shop-remove`. A line gives `title()`, `variantName()`, `url()`, `price()`, `total()`,
`quantity`, `product->publicImage`. Without this file the package's lines are used.

### Checkout

Gets `$methods`: the delivery methods offered.

```
| Checkout                     (message)            |
| Name    [          ]     | Your goods             |
| Phone   [          ]     |  [lines]               |
| Email   [          ]     |  Total: 240 ₴          |
| Delivery (o) .. ( ) ..   |                        |
| Payment  (o) .. ( ) ..   |                        |
| Comment [          ]     |                        |
| [robot check]  [ Order ] |                        |
```

Around the form: `data-shop-empty`, `data-shop-filled`, `data-shop-cart`, `data-shop-total`, `data-shop-status`, as on the
cart page. The form itself is the easy part to reuse:

```blade
@include('hata-shop::site.partials.order-form', ['source' => 'cart'])
```

A form of your own:

| What | Markup |
|---|---|
| the form | `<form data-shop-form="cart" novalidate>`, no `action` |
| fields | `name`, `phone` (required), `email`, `comment` |
| delivery | `delivery_method` (radios, or hidden when there is one); each method's fields in `<div data-shop-method="<key>">`, inputs named by `$method->fields()`; `data-shop-suggest="<key>/<field>"` where `$method->suggests($field)`, its wrapper `position: relative` |
| payment | `payment_method`, from `HataShop\Shop::paymentMethods()->enabled()` |
| trap for bots | `<div hidden><input name="_gotcha" tabindex="-1" autocomplete="off"></div>`: hidden with `hidden`, never moved off screen |
| robot check | `{{ HataShop\Shop::botCheck() }}` and `<p data-shop-error="_bot_check"></p>` |
| errors | for each field an element `id="x-error" data-shop-error="<field>"` (`delivery.<field>` for a delivery's), the field with `aria-describedby="x-error"` |
| terms | `@include('hata-shop::site.partials.terms', ['source' => 'cart'])` under the button; `'quick'` in the dialog |
| sending | a `type="submit"` button, and a `data-shop-status` |

**Do not leave out the robot check**: once it is switched on in the shop's settings, a form without it gets no order through.

### "Buy now"

A `<dialog data-shop-dialog>` with a `data-shop-close` button, `data-shop-cart`, `data-shop-total` and a form
`data-shop-form="quick"` with the same fields as the checkout. It gets no variables: take `$methods` from
`HataShop\Shop::deliveryMethods()->enabled()`. Put the phones under the button: a buyer whose browser blocks something needs
a way out. Include it on the product page (or push it to `overlays`):

```blade
@if ($variant !== null && hata_feature('quick-order') && HataShop\Shop::sells())
    @include(app(Hata\Themes\ThemeViews::class)->page('shop.quick-order', 'hata-shop::site.quick-order'))
@endif
```

### Thank you

Gets `$order` with `items`, `$money` (or null), `$accountUrl` and `$registerUrl` (each may be null).

```
| Thank you! Order No. 15. We will call you.        |
| Oat flakes  400 g × 2                     240 ₴   |
| Payment: online   [ Pay 240 ₴ ]                   |
| Total 240 ₴    [back to the shop]                 |
```

Must: the number, the goods, the total, and `@include('hata-shop::site.partials.payment')`: it holds the "Pay" button.
**Never print the buyer's name, phone, delivery or comment**: the address may be shared.

### Search

Gets `$q` (empty at first), `$records` and `$filter` (both null without words), `$catalogueUrl`. A search box
(`method="get"`, `name="q"`, to `HataShop\Shop::searchUrl()`), the same list as a category's, and "nothing found for …" with
a link to the catalogue.

### The buyer's account

Only with the feature "Customer accounts" ([setup.md](setup.md#customer-accounts)). All three get `$user`, `$ordersUrl`,
`$detailsUrl`, and draw a menu of two pages and "Sign out" (`hata-shop::site.partials.account-nav`).

| View | Gets | Must |
|---|---|---|
| orders | `$orders` (paginator, `pieces`), `$again`, `$askToConfirm` | number, status (`$order->status->buyerLabel()`), sum, a link; "no orders yet"; pages; the "confirm your email" form when asked |
| order | `$order`, `$steps`, `$pictures`, `$links`, `$again`, `$money` | goods, total, steps, delivery, payment with `hata-shop::site.partials.money` |
| details | `$customer`, `$methods` | four forms (details, email, password, delete), each with `@csrf` and its errors |

"Order again": `<a href="{{ HataShop\Shop::cartUrl() }}" data-shop-again="{{ json_encode($again[$order->id]) }}">` (on one
order `$again`), left out when the list is empty. Start from the package's views: the forms' routes and error bags are there.

## 3. What is not in the theme

Letters to the buyer and the team are Hata's "Templates": their layouts live in `resources/views/hata/mail/`
([messages](specs/messages.md)). Sign-in pages are Hata's too (`auth.blade.php`, Hata's guide).

## Check before you finish

At 390 and 1280 px, in every language of the site:

- [ ] header: the count changes on adding, the cart at a glance opens
- [ ] a category: filters and sorting work with JavaScript off; nothing found
- [ ] a product: another variant; one with nothing sold; a variant out of stock (`$variant->in_stock`): no buy buttons
- [ ] cart: empty; change a quantity; remove the last line
- [ ] checkout: send empty (every error shows at its field); order with each delivery and payment
- [ ] "Buy now": open twice, order; the cart is untouched
- [ ] thank-you page: no buyer's data; "Pay" for an online payment
- [ ] the robot check switched on: both forms still take an order
- [ ] terms and privacy pages set, then "Require a tick": both forms show them and take an order
- [ ] search: words that find nothing
- [ ] account: no orders; an order; a wrong password on the details page
- [ ] features "Cart" and "Buy now" switched off: no buttons left over, the phones instead

After updating the package publish its files again (`php artisan vendor:publish --tag=hata-shop-assets --force`), unless the
site does it on every `composer update`.

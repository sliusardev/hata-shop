# Cart and checkout

## The cart

Lives in the browser (`localStorage`, key `hata-shop`): variant ids and quantities only. At most 50 lines, 999 of one.
The script is `resources/js/shop.js` (no dependencies, no build); the markup it looks for is in
[setup.md](../setup.md#in-a-theme).

Two features (admin, "Features") switch the ways in: `cart` and `quick-order` ("Buy now", one variant in a dialog, the
cart untouched). Both off: nothing can be ordered. A language without `cart_bases` takes no orders.

Pages under `cart_bases`: the cart, `/<checkout_segments>`, and `/<token>` (thank you). Never cached, never indexed. The
thank-you page stays open when the cart is switched off and shows nothing about the buyer.

## Endpoints

Under `/_shop/<language>/`, without session or cookies (two of them read who is signed in, below). A POST must be JSON and from the site's own pages
(`Sec-Fetch-Site`, else `Origin`); this stands in for a CSRF token (`Http\Middleware\ShopRequest`).

| Request | Answer | Limit |
|---|---|---|
| `POST quote` | current lines, total, ids no longer sold, the lines' HTML (`shop.lines`) | none |
| `POST orders` | 201 `{url}`; 409 changed, with a new quote; 422 field errors; 429 | 5 orders in 10 minutes per visitor; 30 new ones a minute for the whole site (`max_orders_per_minute`, 0 is no ceiling) |
| `GET buyer` | name, phone, email and usual delivery of whom the form is filled in for (below), else `{}` | none |
| `GET delivery/<method>/<field>` | suggestions while typing | 60 a minute |

A quote prices in the page's language, else in the first language that has the product, in three queries for any number
of lines. A variant is gone when it is switched off, out of stock, unknown or its product has no public page.

The ceiling of the whole site keeps a script with many addresses from flooding the list and the channels. The price: while
it is reached real buyers are turned away too, with a message of their own, and the log gets a line once a minute. A
repeat of an order already placed is not held by it.

**Who is signed in** (`Http\Middleware\KnowsBuyer`, on `orders` and `buyer`, with the feature `customer-accounts`). Only for a request with a session
or "remember me" cookie: the session is read in a pipeline of its own, whose answer is thrown away, so no cookie goes out. A session that
ended, a password changed elsewhere, or a session store that fails means a guest: an order is never refused because of an account.

## The buyer's details

`shop_customers`: phone, delivery method and its fields of a user. The first order placed while signed in fills what is empty (`Actions\RememberBuyer`), no
later one changes it. The script asks `buyer` once a page, when an order form is there (the checkout with goods, or "Buy now" opened), and
fills in only empty fields. A delivery is filled in whole or not at all: not when a method was chosen or a field of it typed, nor when the
shop has stopped offering the method. Only their page has the address in the script's config.

**Whom it is filled in for** (`KnowsBuyer::filledIn()`): a signed-in buyer, and also who may `shop-orders.view`, once they
saved details in their own account (a `shop_customers` row): a manager's own order is filled in, while one who never saved
any gets an empty form for the buyer on the phone. A manager's order stays tied to nobody ([orders](orders.md)).

## The form

Name and phone are required; email, delivery, comment are not. A field `_gotcha` in a `<div hidden>` catches bots. An order
that has it filled in is stored and marked (`is_suspect`, [orders](orders.md)), never dropped: a browser's autofill may fill it in too, and a
buyer who saw "thank you" would never learn of it. A theme's own form must hide it with `hidden`, not by moving it off the screen, which autofill does not notice. Phones are stored
as `+` and digits (`Support\Phone`): Ukrainian numbers in any usual form, others with `+` or `00`; typographic spaces and
dashes, slashes and invisible marks of a pasted number are taken. A phone that is typed but wrong has a message of its own.

In a language without a cart address, or with the cart and "Buy now" both off, nothing can be ordered: the product page shows the shop's phones and no buttons.

## What the buyer agrees to

The shop's settings, "Orders", name a page of the terms and one of the privacy policy per content language (a path or a
full address; a language without one takes the default's; the privacy page of Analytics where the shop names none).
`Support\Terms::links()`. With either set, `site.partials.terms` under the order button says that ordering accepts them;
a theme's own forms include it. With "Require a tick" it is a required box (`accept`, 422 without it; a repeat of a placed
order is not asked). The order keeps `terms` (the addresses shown, `tick`) and `terms_accepted_at`, shown on the order's
page. Neither page: nothing shown, asked or kept. The partial sends `terms_shown`: a form that does not include it keeps no
agreement.

## What the trackers are told

Hata's `window.hataTrack()` (only while a tracker is on, and only what the visitor agreed to): `view_item` (a product's
page, `site.partials.view-item`, which a theme's own page includes), `add_to_cart`, `begin_checkout` (once a checkout page,
and each opening of "Buy now") and `purchase`. The data is `Support\ShopEvents`': goods with SKU (else variant id) and
prices, never the buyer. The answer to `POST orders` carries `purchase`; the script keeps it in `localStorage`
(`hata-shop-purchase`, a day) and sends it on the next page of the shop, once per order number, so leaving for a payment
service loses nothing. With online payment it is counted when the order is taken, paid or not. `add_to_cart` asks one
quote more, only while a tracker is on.

## The check for robots

With the switch of the shop's settings on and Hata's `BotCheck` set up (`Shop::asksBotCheck()`), an order is taken only from
who passes it: asked after the fields are right and before anything is stored, once a request (an answer is good for one
call). The repeat of an order already placed is not asked, unless it corrects the order (contacts, delivery, payment). A refusal is a 422 with `errors._bot_check`, counted on "Site
security" as a refused sign-up is; twenty in ten minutes from one address end in 429 without asking. A question counts from the moment it is asked and is given back to who passes, so requests sent at once do not get past the twenty. The script sends the
answer as `_bot_check` and, after every attempt that did not leave the page, dispatches `hata-bot-check-reset` on the form.
The widget is `Shop::botCheck()`, in the order form both ways of ordering share; Cloudflare's script loads once it is on
screen, so a closed "Buy now" dialog asks for nothing.

## Placing an order (`Actions\PlaceOrder`)

1. The browser makes a key (UUID) for one set of goods and sends it with the order. The key lives three hours: the same
   goods ordered later are a new order, though the first answer was lost.
2. In one transaction: the order numbers are locked; an order with this key is looked for.
3. New key: the goods are priced again. If anything is gone or the total differs from what the buyer saw, nothing is
   stored and the answer is 409.
4. The order is stored with a snapshot of its goods (name, variant, sku, address, prices). A later change of a product
   changes no order. The IP is stored masked.
5. After the transaction `Events\OrderPlaced` is fired. A listener that fails does not fail the order.

**The same key again** (the answer was lost): no second order. While the order is `new`, other contacts, delivery or
payment sent with it are written over it, an event `corrected` is recorded and `OrderCorrected` fired. A field the repeat
does not name (no delivery or payment method) is left as it was. The delivery is checked by the method the order has,
switched off since or not. Once somebody works on the order, nothing changes.

When the quantity was changed and "Order" pressed at once, the script sends only if prices and goods are those the buyer
saw; else it shows them and waits for a second press.

## Paying at checkout

For a method paid or held at checkout (`delivery-payment.md`) the payment is made after the order is stored and before
`OrderPlaced`, and the answer's `url` is the service's own address, else the payment's page. Whatever fails, the order
stands and the `url` is the thank-you page. The same key sent again leads the same way; a corrected method cancels the
open payment of the old one, and the method stays once money is taken or reserved. An order that looks like spam, and one paid after confirmation, is asked for nothing.

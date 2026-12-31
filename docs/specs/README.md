# Hata Shop: how it works

What the package does today, by section. Read the section before changing it, and change its spec in the same commit.

| Spec | What is in it |
|---|---|
| [catalogue](catalogue.md) | categories, products, variants, their public pages |
| [filters](filters.md) | filters and order of a list of goods, their settings, a site's own filter |
| [search](search.md) | the search of goods, its address and how a site replaces the engine |
| [characteristics](characteristics.md) | what a manager describes goods by: colour, size, weight; they are filters too |
| [cart-checkout](cart-checkout.md) | the cart, "Buy now", the endpoints the script asks, placing an order |
| [orders](orders.md) | the order, its numbers, statuses, history, the admin screen, export, dashboard |
| [account](account.md) | the buyer's account: pages, forms, ways in |
| [delivery-payment](delivery-payment.md) | the methods, how to add one, its settings |
| [messages](messages.md) | what is sent about an order, to whom, and the bell |
| [settings](settings.md) | the settings tabs and the config |

Elsewhere: [setup.md](../setup.md) is the site developer's guide (install, addresses, a theme's markup and views).
`docs/superpowers/` holds the designs and plans as they were written; where they differ from these specs, the specs are
right.

## The whole in one picture

```
catalogue            cart (browser)           order                    after it
---------            --------------           -----                    --------
categories  ─┐       ids and quantities  ──►  PlaceOrder          ──►  bell, messages (Hata's outbox)
products    ─┼─► public pages   │             server's prices,         admin: card, statuses, note
variants    ─┘       quote ◄────┘             snapshot of goods        export, dashboard widgets
```

- The package is a Composer package on top of Hata. A site lists `ShopPlugin` in its panel; the service provider adds
  what exists without a panel (config, tables, routes, texts, features, settings keys, messages).
- One currency (`hata-shop.currency`, default `UAH`); an order keeps the one it was placed in. Money is counted in whole minor units (`Support\Money`) and stored
  as decimal text.
- The browser never decides a price. It sends ids, quantities and the total it showed; the server compares.
- Money paid online goes through Hata's payments; the shop keeps none of it. There is no stock: an active variant of a public product can be ordered.

## Where the code is

| Folder of `src/` | What |
|---|---|
| `Models`, `Resources` | the catalogue's and orders' records and their admin screens |
| `Cart`, `Actions`, `Http` | quote, placing an order, status change, endpoints |
| `Delivery`, `Payment` | the two method registries |
| `Pages` | the settings tabs |
| `Messages`, `Listeners`, `Events` | what happens after an order |
| `Exports`, `Widgets` | export and dashboard |
| `Support` | money, phone, order numbers, category tree, public pages of the cart and of the account |

## Tables

`shop_categories`, `shop_products`, `shop_variants`, `shop_orders`, `shop_order_items`, `shop_order_events`,
`shop_customers` (a user's phone and usual delivery),
`shop_sequences` (the next order number).

## Tests

`composer test` (Pint, PHPStan, Pest on SQLite); `vendor/bin/pest --testsuite=Browser` for the cart and checkout. Before a
release also MySQL and PostgreSQL, by `DB_*` variables.

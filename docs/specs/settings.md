# Settings

Admin → Shop → Settings (`/admin/shop-settings`), permission `shop-settings.edit`. A cluster of Hata's settings pages:

| Tab | Page | Holds |
|---|---|---|
| Delivery | `ShopDeliverySettingsPage` | the methods offered; a card per method that has settings (Nova Poshta key) |
| Payment | `ShopPaymentSettingsPage` | the methods offered; a card per method with the buyer's words per language |
| Contacts | `ShopContactsSettingsPage` | the shop's phones, one a line. Where the site gives them with `Shop::phonesUsing()`, they are shown and cannot be edited |

A module adds a tab with a page that extends `Pages\ShopSettingsPage` and is listed in the panel's `pages()`.

What is saved is written over the config, only for what was changed:

| Setting key | Config |
|---|---|
| `shop_delivery`, `shop_payment` | `hata-shop.delivery`, `hata-shop.payment` |
| `shop_payment_<key>` | `hata-shop.payment_instructions.<key>` |
| `shop_delivery_<key>_<name>`, `shop_payment_<key>_<name>` | `hata-shop.delivery_options.…`, `payment_options.…` |
| `shop_phones` | `hata-shop.phones` |

## Only in the config or the site's code

`currency`, `catalog_bases`, `cart_bases`, `checkout_segments`, `max_orders_per_minute`, `reply_to`, `resources` (a site's subclasses of the three
resources). The cart and "Buy now" are switched in "Features". Letter words, layouts and channels are in "Templates" and
"Channels".

A config published by a site is not merged key by key below the first level: after an update compare it with the
package's.

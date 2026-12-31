# Settings

Admin → Shop → Settings (`/admin/shop-settings`), permission `shop-settings.edit`. A cluster of Hata's settings pages:

| Tab | Page | Holds |
|---|---|---|
| Delivery | `ShopDeliverySettingsPage` | the methods offered; a card per method that has settings (Nova Poshta key) |
| Payment | `ShopPaymentSettingsPage` | the methods offered; a card per method with the buyer's words per language; for a gateway's also the name and when the buyer pays (at checkout, hold, after confirmation); without a gateway a link to "Payment gateways" |
| Orders | `ShopOrderSettingsPage` | the check for robots at checkout, off by default ([cart](cart-checkout.md#the-check-for-robots)) |
| Contacts | `ShopContactsSettingsPage` | the shop's phones, one a line. Where the site gives them with `Shop::phonesUsing()`, they are shown and cannot be edited |
| Catalogue | `ShopCatalogueSettingsPage` | the filters in their order, the orders of a list, goods on a page, whether unsold goods are listed ([filters](filters.md)) |

A module adds a tab with a page that extends `Pages\ShopSettingsPage` and is listed in the panel's `pages()`.

What is saved is written over the config, only for what was changed:

| Setting key | Config |
|---|---|
| `shop_delivery`, `shop_payment` | `hata-shop.delivery`, `hata-shop.payment` |
| `shop_payment_<key>` | `hata-shop.payment_instructions.<key>` |
| `shop_payment_online-<id>_name` | `hata-shop.payment_names.online-<id>`, per language |
| `shop_delivery_<key>_<name>`, `shop_payment_<key>_<name>` | `hata-shop.delivery_options.…`, `payment_options.…` |
| `shop_phones` | `hata-shop.phones` |
| `shop_bot_check` | `hata-shop.bot_check` |
| `shop_terms_link`, `shop_privacy_link`, `shop_terms_tick` | `hata-shop.terms.…`, the links per language ([cart-checkout](cart-checkout.md#what-the-buyer-agrees-to)) |
| `shop_filters`, `shop_filter_counts`, `shop_sorts`, `shop_sort`, `shop_per_page`, `shop_unsold` | `hata-shop.catalogue.…` |

## Only in the config or the site's code

`currency`, `catalog_bases`, `cart_bases`, `checkout_segments`, `max_orders_per_minute`, `reply_to`, `resources` (a site's subclasses of the three
resources). The cart and "Buy now" are switched in "Features". Letter words, layouts and channels are in "Templates" and
"Channels".

A config published by a site is not merged key by key below the first level: after an update compare it with the
package's.

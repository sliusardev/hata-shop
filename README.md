<h1 align="center">Hata Shop</h1>

<p align="center">
  <strong>A shop for <a href="https://github.com/sliusardev/hata">Hata</a>, the content management framework for Laravel.</strong><br>
  A multilingual catalogue, a cart, orders and online payment, in the same admin as the rest of the site.
</p>

<p align="center">
  <a href="https://github.com/sliusardev/hata-shop/actions/workflows/tests.yml"><img src="https://github.com/sliusardev/hata-shop/actions/workflows/tests.yml/badge.svg?branch=main" alt="Tests"></a>
  <img src="https://img.shields.io/badge/php-%5E8.4-777BB4" alt="PHP 8.4 or newer">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="MIT license"></a>
</p>

<p align="center">
  <a href="docs/setup.md">Setup</a> ·
  <a href="docs/theme-guide.md">Theme guide</a> ·
  <a href="docs/specs/README.md">How it works</a> ·
  <a href="https://sliusardev.github.io/hata/">Hata documentation</a>
</p>

<p align="center">
  <img src="docs/images/category.webp" alt="A category of goods with filters, order of the list and product cards" width="100%">
</p>

## About

Hata Shop turns a Hata site into an online shop. It is a Composer package with one plugin: add it to your admin panel
and the site gets categories, products, a cart and orders. Its code stays in the package, so fixes reach your site with
`composer update`, and your theme draws whatever pages you want to look your own way.

The project is **in development** and has no tagged release yet.

## The shop

<table>
  <tr>
    <td width="50%"><img src="docs/images/product.webp" alt="A product page with its variants, old price, Add to cart and Buy now"></td>
    <td width="50%"><img src="docs/images/cart.webp" alt="The cart with quantities and the total"></td>
  </tr>
  <tr>
    <td><sub>A product with its variants</sub></td>
    <td><sub>The cart</sub></td>
  </tr>
</table>

- **Catalogue** in several languages: nested categories, products with variants, photos and extra sections.
- **Filters, sorting and search.** A manager describes goods by characteristics (colour, size, weight) and they become
  filters.
- **Cart, checkout and "Buy now".** Prices and totals are always the server's.
- **Delivery** by Nova Poshta (with city and branch suggestions) or Ukrposhta. A site adds its own method as a class.
- **Payment** on delivery, to a card or a bank account, or online through any of Hata's payment gateways: taken at
  checkout, reserved until the order is confirmed, or paid by a link after confirmation.
- **Customer accounts** (off at the start): orders and their statuses, "order again", saved delivery details.

## The admin

<p align="center">
  <img src="docs/images/admin-orders.webp" alt="The list of orders with status tabs and filters" width="100%">
</p>

<table>
  <tr>
    <td width="50%"><img src="docs/images/admin-product.webp" alt="A product's variants and prices in the admin"></td>
    <td width="50%"><img src="docs/images/admin-dashboard.webp" alt="The dashboard with new orders, sales and a chart"></td>
  </tr>
  <tr>
    <td><sub>Variants and prices of a product</sub></td>
    <td><sub>The dashboard</sub></td>
  </tr>
</table>

- **Orders** with statuses, history, notes, changing the goods, payments and export.
- **Messages** about orders to the buyer by email, and to the team by email, Telegram or a webhook. Their words and
  channels are edited in the admin.
- **Settings** of the catalogue, orders, delivery, payment and contacts, without touching code.

## Installing

You need a Laravel site with [Hata](https://github.com/sliusardev/hata) already installed. Until the package is on
Packagist, take it from GitHub:

```bash
composer config repositories.hata-shop vcs https://github.com/sliusardev/hata-shop
composer require sliusardev/hata-shop:dev-main
```

Then add the plugin to your panel:

```php
return parent::panel($panel)->plugins([\HataShop\ShopPlugin::make()]);
```

and finish:

```bash
php artisan vendor:publish --tag=hata-shop-config
php artisan vendor:publish --tag=hata-assets --force
php artisan migrate
php artisan hata:permissions-sync
```

[docs/setup.md](docs/setup.md) has every step, the public addresses and the settings.

## Development

```bash
composer install
composer test                      # Pint, PHPStan, Pest on SQLite
vendor/bin/pest --testsuite=Browser   # the cart, checkout and account in Chromium
```

The screenshots show the package's own pages with invented goods and buyers.

## License

MIT, see [LICENSE](LICENSE).

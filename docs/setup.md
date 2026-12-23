# Setting up Hata Shop

## Install

1. `composer require sliusardev/hata-shop` (a site on Hata 0.42 or newer).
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

The stylesheet is published with Hata's own (`--tag=hata-assets`), or alone with `--tag=hata-shop-assets`.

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
| `resources/shop-categories/show.blade.php` | `subcategories` (public, `publicImage` loaded); `records`: the products of the category and of everything below it, 24 a page, `publicImage` and `variants` loaded |
| `resources/shop-products/show.blade.php` | `variants`: those sold; `variant`: the chosen one, null when nothing is sold; `sections`: a list of `title` and `html` |

What a view needs of a product, with no query:

- `$product->priceLine()`: "from 120 ₴", or "Not available"
- `$product->defaultVariant()`: null when nothing is sold
- `$variant->name()`, `$variant->price()->format()`, `$variant->oldPrice()?->format()`, `$variant->unitPrice()?->format()` (one pack of a box)

And of the catalogue, for a menu, cards or chips (`HataShop\Shop::catalogue()`, three queries a page at most):

- `->top()`, `->below($category)`: the public categories, `publicImage` loaded
- `->count($category)`: how many products its page lists

A product describes itself to search engines (schema.org `Product`, an `Offer` for each variant sold) whatever draws it.

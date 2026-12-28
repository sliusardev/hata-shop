# Search of goods

`/search?q=…` (`hata-shop.search_bases`, one per content language). Code: `Support\SearchPages`, `src/Search`. Switched by
the feature `goods-search`, on at the start; off, or in a language without a base, the page is a 404 and
`Shop::searchUrl()` is null.

## Rules

- Every word must be found: in what the product is searched by (its title and what a site makes `searchable()` in the
  product's form) or in the SKU of a variant on sale. Letter case does not matter.
- 100 characters and 6 words at most, the rest is left out. `%` and `_` are text.
- Goods with the text as it was typed come first, then the shop's order. Another order chosen by the buyer replaces both.
- [Filters](filters.md), orders and goods on a page are those of a category. "Category" offers the top ones.
- Only public goods of the page's language, without unsold ones when the settings leave them out.
- Without a word there is the box alone. When nothing is found the page says so and links the catalogue.
- `noindex`, no canonical address, not in the sitemap. Its answer may be cached as any public page.

A product made in code is found by its title at once. After a change of titles by a query, or of what is `searchable()`:
`php artisan hata:resources-reindex-search`.

## Another engine

`Search\GoodsSearch` narrows and orders the query; the package's `DatabaseSearch` reads every title, which is fine for some
tens of thousands of goods. A larger shop binds its own in a provider's `register()`:

```php
$this->app->bind(GoodsSearch::class, MeilisearchGoods::class);
```

## In a theme

`shop/search` gets `$q`, `$records`, `$filter`, `$catalogueUrl`. The box: `hata-shop::site.partials.search`.

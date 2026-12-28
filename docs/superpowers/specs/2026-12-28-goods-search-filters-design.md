# Search, filters and sorting of goods: design and plan

Date: 2026-12-28. Status: waits for the owner's approval. Packages: `sliusardev/hata` (one hook, v0.51.0), then `sliusardev/hata-shop`.
"Call" marks a decision made by the author, open to correction.

## Intent

A buyer finds goods by a word and narrows a category by what matters, in any shop on Hata Shop. Today the package has neither; the one
site that needed filters wrote them itself, and the next one would write them again.

**Goals**
- Search over the whole shop: by title and by SKU, whatever the case.
- Filters of a category and of the search results: category, price, packs in a box, on sale.
- Sorting: usual, cheaper first, dearer first, by name, newest.
- A site adds a filter over a field of its own in one line of code.
- Everything works without JavaScript and lives in the address, so a narrowed page can be sent to somebody.

**Non-goals now:** suggestions while typing, the number of goods beside each value, correction of misspellings and word endings, characteristics
created in the admin, search over pages and news.

**Anti-goals:** a slower category page for who filters nothing; filtered pages in a search engine; a filter that offers nothing to choose.

## Approaches

1. Only the ready filters. Quickest, but a clothes or shoe shop is left without its size and colour.
2. **Ready filters, and a site's own declared in code: chosen by the owner (2026-12-28).** It is how sites are changed anyway.
3. Characteristics made by a manager in the admin. New tables, translations and import; may be added over 2 when a shop needs it, as one
   more kind of filter.

## 1. What Hata needs first (v0.51.0)

`Resource::getPublicRecordsQuery()` gives the goods of a category to its page, but also to `resource_records(under:)`, which a theme uses for
"other goods of the category". A filter applied there would narrow both; the site's own code compares addresses to tell them apart.

New hook: `Resource::filterPublicRecords(Builder $query, Model $record): Builder`, by default the query as it is. Hata calls it only when it
draws the record's own page, before the count and the page. Nothing changes for a resource without it.

## 2. Filters

`HataShop\Filters\`:

| Class | What |
|---|---|
| `Filter` | the base: `key()`, `label()`, reads its part of the address, narrows the query, says what it offers |
| `CategoryFilter` (`kind[]`) | on a category's page its subcategories; in the search the top categories of what is found. A value stands for its whole branch |
| `UnitsFilter` (`units[]`) | packs in a box |
| `PriceFilter` (`min`, `max`) | the price of what is sold |
| `SaleFilter` (`sale=1`) | goods with an old price |
| `FieldFilter` | a field of the site's own |
| `GoodsFilter` | the whole request: the filters with their values, the order, the word |

**Which there are:** `ProductResource::publicFilters()`, a map a site's class extends, as Hata's other maps are:

```php
public function publicFilters(): array
{
    return [...parent::publicFilters(), 'size' => FieldFilter::make('size')->ofVariant()];
}
```

- `FieldFilter` reads a column of the product, or with `ofVariant()` of the variant: the site adds the column and the form's field. A single
  value and a list (`CheckboxList`) both work. Labels come from the field's options, else the value itself.
- **One variant meets everything asked of a variant together** (packs, price, sale, own fields): "20 packs" and "up to 500" does not find a
  product whose box of 20 costs 900. The list shows that variant's price (`$filter->variantOf($product)`).
- Values of one filter are "or", filters among themselves are "and".
- A filter is offered when there is a choice in the category: two values or more; prices that differ; some goods on sale, not all. It is
  looked at before narrowing, so a chosen value never hides the others. One that is on is always shown, to be taken off.
- What makes no sense in the address is left out, never an error: an unknown value, text for a price. `min` above `max` are swapped; a comma
  is a point. At most 50 values of a filter.
- A key that the address already uses (`page`, `variant`, `q`, `sort`) or that is taken twice is refused as the class is read.

**Order** (`sort`): none (the shop's own), `cheap`, `dear`, `name`, `new`. By price, a product that is not sold comes last both ways.

## 3. Search

- An address of its own per language, `search_bases`: `/search?q=`, `/poshuk?q=`, `/poisk?q=`. `HataShop\Shop::searchUrl()`; null in a language
  without a base and while the feature is off. Feature `goods-search`, on at the start. Call: a page of its own, not the catalogue's first
  page, whose view lists categories.
- Every word must be found, in the title or in the SKU of an active variant. At most 100 characters and 6 words. `%` and `_` are text.
- First those whose title holds the whole phrase, then the shop's order; another order when asked.
- The same filters, sorting and 24 goods a page. Without a word: the search box alone. Nothing found: says so, with a link to the catalogue.
- Only public goods of the page's language.

## 4. What a theme gets

| View | Gets |
|---|---|
| `resources/shop-categories/show` | as now, and `$filter` |
| `shop/search` | `$filter`, `$records` (null without a word) |
| any | `Shop::searchUrl()`, the partials `hata-shop::site.partials.{search,filters,sort}` |

`$filter`: `offered()` (what to draw, with labels and what is chosen), `count()`, `query([...])` (the address with something changed), `sorts()`, `sort`,
`word`, `variantOf($product)`. The package's own pages draw all of it plainly: filters beside the goods, folded on a phone.

## 5. Search engines, load

- A page with a filter, an order or a word: `noindex`, no canonical. Links that sort carry `rel="nofollow"`. Without them a category is as now.
- An unfiltered category gains one query for what the variants offer (packs, prices, sale together) and one for each `FieldFilter`. The
  search is a count and a page over a text index without a word index: fine for thousands of goods; tens of thousands would need a full-text one.
- No new tables and no migration.

## 6. The site that has filters of its own

Its `GoodsFilter` and the changes of its category class go; the addresses (`kind`, `units`, `min`, `max`, `sort`) are the same, so its links live.
Its look stays. Call: its header gets a search icon that opens the field; the owner looks at it before the release.

## Plan

One branch in each repository, tests first, suites on SQLite, MySQL and PostgreSQL, one final review.

- [ ] **1. Hata: the hook.** `Resource::filterPublicRecords()`, called by `ResourcePage` for the record's own page alone. Tests: the page is narrowed,
      its pager too, `resource_records(under:)` is not. Specs, the website's guide, roadmap.
- [ ] **2. hata-shop: filters and sorting.** `src/Filters`, `publicFilters()`, the category page, its plain view, `noindex`. Tests: each filter,
      one variant meets all, a wrong address, what is offered, sorting with goods not sold, `FieldFilter` over a product's and a variant's
      column with one value and a list, the number of queries, texts in uk, ru and en. `docs/specs/catalogue.md`, `setup.md`.
- [ ] **3. hata-shop: search.** The page, the feature, the box, `Shop::searchUrl()`. Tests: title, SKU, case in Cyrillic, several words, `%`, no word,
      hidden goods and goods of another language, filters over the results, the feature off.
- [ ] **4. The site.** Its own filters go, its tests stay green; the search in its theme; a browser at desktop and phone width; the owner looks.
- [ ] **5. Final review, one fix pass,** then the owner's yes for the release: Hata v0.51.0, this package, the site.

## Review focus

- A crafted address: lists where a word is expected, hundreds of values, very long text, another language's category.
- A product without variants, or with none active, under every filter and order.
- A category page of a site that adds nothing: same goods, same address, same place in search engines as before.
- `FieldFilter` over an empty column, and over a value that has left the field's options.

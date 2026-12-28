# Search, filters and sorting of goods: design and plan

Date: 2026-12-28. Status: approved by the owner on 2026-12-28; the four points marked "after approval" were added when the
owner asked for the best approach there is. Packages: `sliusardev/hata` (one hook, v0.51.0), then `sliusardev/hata-shop`.
"Call" marks a decision made by the author, open to correction.

## Intent

A buyer finds goods by a word and narrows a category by what matters, in any shop on Hata Shop. Today the package has neither; the one
site that needed filters wrote them itself, and the next one would write them again.

**Goals**
- Search over the whole shop: by title and by SKU, whatever the case.
- Filters of a category and of the search results: category, price, packs in a box, on sale.
- Sorting: usual, cheaper first, dearer first, by name, newest.
- A manager makes the characteristics the shop needs (colour, size, age, material), fills them in for goods and decides which are filters,
  in which order and how they look. No code.
- A site may still add a filter in code, for what is not a characteristic.
- Everything works without JavaScript and lives in the address, so a narrowed page can be sent to somebody.

**Non-goals now:** suggestions while typing, correction of misspellings and word endings, search over
pages and news, separate choosers of size and of colour on a product's page (a variant is chosen from one list, as now), import of characteristics from a file.

**Anti-goals:** a slower category page for who filters nothing; filtered pages in a search engine; a filter that offers nothing to choose.

## Approaches

1. Only the ready filters. Quickest, but a clothes or shoe shop is left without its size and colour.
2. Ready filters, and a site's own declared in code.
3. **Both, and characteristics made by a manager in the admin: chosen by the owner (2026-12-28): "the manager makes what is needed and then
   filters", "the settings must be very flexible".** New tables and a tab in the product's form; more work, and no shop has to wait for code.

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
| `CharacteristicFilter` (`<code>[]`, `<code>[min]`, `<code>[max]`) | a characteristic of the shop (part 3), one filter each |
| `FieldFilter` | a column of the site's own, declared in code |
| `GoodsFilter` | the whole request: the filters with their values, the order, the word |

**Which there are:** the ready ones, every characteristic marked as a filter, and those of `ProductResource::publicFilters()`, a map a site's
class extends, as Hata's other maps are:

```php
public function publicFilters(): array
{
    return [...parent::publicFilters(), 'size' => FieldFilter::make('size')->ofVariant()];
}
```

- `FieldFilter` reads a column of the product, or with `ofVariant()` of the variant: the site adds the column and the form's field. A single
  value and a list (`CheckboxList`) both work. Labels come from the field's options, else the value itself.
- **One variant meets everything asked of a variant together** (packs, price, sale, characteristics that differ by variant, own fields): "20 packs" and "up to 500" does not find a
  product whose box of 20 costs 900. The list shows that variant's price (`$filter->variantOf($product)`).
- Values of one filter are "or", filters among themselves are "and".
- A filter is offered when there is a choice in the category: two values or more; prices that differ; some goods on sale, not all. It is
  looked at before narrowing, so a chosen value never hides the others. One that is on is always shown, to be taken off.
- **The number of goods beside each value** (after approval), with the other filters taken into account; a value that would find nothing is
  drawn switched off. Filters that are off share one query, each that is on needs one of its own. A setting hides the numbers.
- **What is chosen** (after approval) stands above the goods, each with a link that takes it off, and one that clears all.
- What makes no sense in the address is left out, never an error: an unknown value, text for a price. `min` above `max` are swapped; a comma
  is a point. At most 50 values of a filter.
- A key that the address already uses (`page`, `variant`, `q`, `sort`) or that is taken twice is refused as the class is read.

**Order** (`sort`): none (the shop's own), `cheap`, `dear`, `name`, `new`. By price, a product that is not sold comes last both ways.

### The settings: Shop → Settings → Catalogue

One list of all the filters, ready ones and characteristics together:

- each is switched on or off, dragged to its place, and opened or folded at the start;
- how it looks: a list with ticks, buttons, colour swatches (where values have colours), a dropdown; a number and the price: "from" and "to";
- a title of its own per language, else the usual one.

Beside it: which orders a buyer may choose and which one a category opens with, how many goods are on a page (24), and whether goods that are not
sold are shown. A new characteristic appears at the end of the list. Everything has a value from the start, so nothing must be set up.

## 3. Characteristics

**Admin → Shop → Characteristics** (`shop-characteristics`, permissions of its own). A characteristic:

| Field | What |
|---|---|
| Name | per content language; one that is empty takes the default language's |
| Kind | a choice from values; a number with a unit (weight, volume, height); yes or no |
| Values | for a choice: rows with a name per language and, if wanted, a colour; dragged into order |
| Several values | a product may have more than one (materials) |
| Differs by variant | it is filled in for each variant (size, colour), not for the whole product |
| Categories | all, or chosen ones with everything below them |
| Show on the product's page | in the table of characteristics |
| Filter | on or off; the rest of it is in the list above |
| Code | its name in the address, made from the name; may be changed until goods use it |

**In the product's form** a tab "Characteristics" shows those of its category and changes with the category; those that differ by variant are in
the variant's row. A value may be added right there, without leaving the product. All of it is one for all languages.

**On the product's page:** a table of name and value. A variant without a label is called by its values ("42, black"); two active variants
may not have the same name, as now.

- The kind and "differs by variant" cannot be changed once goods use the characteristic: what was entered would lose its meaning.
- Deleting a characteristic or a value says how many goods use it, asks, and takes it off them.
- Moving a product to another category keeps what was entered; what the new category does not have is not shown and comes back with it.
- Schema.org: a characteristic shown on the page is an `additionalProperty` of the `Product`.

**Tables:** `shop_characteristics`, `shop_characteristic_values`, `shop_characteristic_category` (by the category's group of translations),
`shop_product_characteristics` (the product's group, the variant or null, the characteristic, the value or the number). Names are kept per language
in one record: a characteristic is not a page, and separate records per language would fall apart.

## 4. Search

- An address of its own per language, `search_bases`: `/search?q=`, `/poshuk?q=`, `/poisk?q=`. `HataShop\Shop::searchUrl()`; null in a language
  without a base and while the feature is off. Feature `goods-search`, on at the start. Call: a page of its own, not the catalogue's first
  page, whose view lists categories.
- Every word must be found, in the title or in the SKU of an active variant. At most 100 characters and 6 words. `%` and `_` are text.
- First those whose title holds the whole phrase, then the shop's order; another order when asked.
- The same filters, sorting and 24 goods a page. Without a word: the search box alone. Nothing found: says so, with a link to the catalogue.
- Only public goods of the page's language.
- The word is looked up behind a contract, `Search\GoodsSearch` (after approval): it narrows and orders the query. The package's own asks the
  database; a site with a very large catalogue binds another (Meilisearch through Scout) and nothing else changes.

## 5. What a theme gets

| View | Gets |
|---|---|
| `resources/shop-categories/show` | as now, and `$filter` |
| `shop/search` | `$filter`, `$records` (null without a word) |
| `resources/shop-products/show` | as now, and `$characteristics`: name, value, colour |
| any | `Shop::searchUrl()`, the partials `hata-shop::site.partials.{search,filters,sort}` |

`$filter`: `offered()` (what to draw, with labels and what is chosen), `count()`, `query([...])` (the address with something changed), `sorts()`, `sort`,
`word`, `variantOf($product)`. The package's own pages draw all of it plainly: filters beside the goods, folded on a phone.

## 6. Search engines, load

- A page with a filter, an order or a word: `noindex`, no canonical. The filters and the order are one form, not links, and the links that
  take a filter off carry `rel="nofollow"` (after approval): Google advises to keep robots from crawling such addresses. Without them a category is as now.
- An unfiltered category gains one query for what the variants offer (packs, prices, sale together) one for all the
  characteristics together, and one for each `FieldFilter`. The
  search is a count and a page over a text index without a word index: fine for thousands of goods; tens of thousands would need a full-text one.
- Four new tables (part 3); nothing in the present ones changes. A product's page gains one query for its characteristics.

## 7. The site that has filters of its own

Its `GoodsFilter` and the changes of its category class go; the addresses (`kind`, `units`, `min`, `max`, `sort`) are the same, so its links live.
Its look stays. Call: its header gets a search icon that opens the field; the owner looks at it before the release.

## Plan

One branch in each repository, tests first, suites on SQLite, MySQL and PostgreSQL, one final review.

- [x] **1. Hata: the hook.** `Resource::filterPublicRecords()`, called by `ResourcePage` for the record's own page alone. Tests: the page is narrowed,
      its pager too, `resource_records(under:)` is not. Whatever the forms lack for part 3 (names per language in rows) is added here too. Specs, the
      website's guide, roadmap.
- [x] **2. hata-shop: ready filters, sorting, the settings.** `src/Filters`, `publicFilters()`, the category page and its plain view, `noindex`, the
      "Catalogue" tab. Tests: each filter, one variant meets all, a wrong address, what is offered and how many, goods not sold, `FieldFilter` over a product's and a
      variant's column, switched off and reordered, the number of queries, texts in uk, ru and en.
- [x] **3. hata-shop: characteristics.** Tables, the resource, the product's form, the product's page, `CharacteristicFilter`. Tests: each kind, by
      product and by variant, categories and what is below them, names per language, what is locked once used, deletion, a change of category, a copy
      of a product (Replicate), rights.
- [x] **4. hata-shop: search.** The page, the feature, the box, `Shop::searchUrl()`. Tests: title, SKU, case in Cyrillic, several words, `%`, no word,
      hidden goods and goods of another language, filters over the results, the feature off.
- [x] **5. The site.** Its own filters go, its tests stay green; the search and the filters in its theme; a browser at desktop and phone width, the
      admin screens too; the owner looks.
- [ ] **6. Final review, one fix pass** (done), then the owner's yes for the release: Hata v0.51.0, this package, the site.

## Review focus

- A crafted address: lists where a word is expected, hundreds of values, very long text, another language's category.
- A product without variants, or with none active, under every filter and order.
- A category page of a site that adds nothing: same goods, same address, same place in search engines as before.
- `FieldFilter` over an empty column, and over a value that has left the field's options.
- A characteristic with a hundred values, with a name in one language only, or with the code of a ready filter.
- Two managers saving the same product, one of them with a characteristic that was deleted meanwhile.

## Changes while building

- The values goods have are kept on the product and the variant (a JSON column each); the table is an index of them for
  filters, rebuilt on save. The forms, translations, copies and the trash then work as for any other field. Values and
  categories of a characteristic are JSON in its own row, so there are two new tables and not four.
- "Several values" is locked too once goods have it: switching it off would lose all but one.
- `CharacteristicFilter` became three, one for each kind.

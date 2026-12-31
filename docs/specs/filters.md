# Filters and order of goods

A buyer narrows a list of goods and puts it in order through the page's address, so everything works without a script
and a narrowed page can be sent to somebody. Code: `src/Filters`; one request is a `GoodsFilter`.

| Filter | In the address | What it asks |
|---|---|---|
| `CategoryFilter` | `kind[]=<category id>` | the categories right below the page's own, each with everything under it |
| `PriceFilter` | `min`, `max` | the price of what is sold |
| `UnitsFilter` | `units[]` | packs in a box |
| `SaleFilter` | `sale=1` | a variant with an old price |
| `FieldFilter` | `<key>[]` | a column of the site's own |
| `ChoiceCharacteristicFilter` | `<code>[]` | a [characteristic](characteristics.md) with values |
| `NumberCharacteristicFilter` | `<code>[min]`, `<code>[max]` | one that is a number |
| `FlagCharacteristicFilter` | `<code>=1` | goods that have it |

A characteristic marked as a filter is offered by itself, after the filters in code. A filter in code with its name takes
its place.

Orders (`sort`): `default` (the shop's own), `cheap`, `dear`, `name`, `new`. By price it is the lowest one that fits, as
a card shows it: in these two orders the card has the cheapest variant that fits, not the first. What is not sold comes
last both ways. An order a buyer chose replaces the one a site gives its goods in `getPublicEloquentQuery()`.

**Stock:** an order by price goes by the cheapest variant in stock; goods with nothing in stock stand last. The price
filter still counts a variant out of stock, whose card says so.

## Rules

- Values of one filter are "or", filters among themselves are "and".
- What is asked of a variant (`isOfVariant()`) is met by **one** variant together. The card then shows and opens that
  variant (`$filter->matched($product)`).
- A filter is offered where there is a choice: two values, prices that differ, some goods on sale but not all. It is
  looked at before narrowing. One that is on is always shown.
- The number beside a value counts the goods it gives with the other filters on; a value with none is switched off.
- What makes no sense in the address is left out: an unknown value, a text for a price. `min` above `max` are swapped, a
  comma is a point, 50 values of a filter at most.
- `page`, `variant`, `q`, `sort` and a name given twice are refused with an `InvalidArgumentException`.
- A page with a filter or another order has `noindex` and no canonical address. The filters are a form, the links that
  take one off are `nofollow`.

## The settings

Shop → Settings → Catalogue ([settings](settings.md)): each filter on or off, its place, look, fold and title per
language; the numbers; the orders and the one a list opens with; goods on a page; whether goods that are not sold are
listed. Rows cannot be added or removed, so a filter that has appeared since stands at the end, switched on.

## A site's own filter

```php
class ProductResource extends \HataShop\Resources\ProductResource
{
    public function publicFilters(): array
    {
        return [
            ...parent::publicFilters(),
            'brand' => FieldFilter::make('brand')->label('Brand'),
            'taste' => FieldFilter::make('taste', 'tastes')->ofVariant()->multiple()->options(['honey' => 'Honey']),
        ];
    }
}
```

The class is named in `hata-shop.resources.products`; the column and the form's field are the site's. Another kind of
filter extends `Filters\Filter` or `Filters\ListFilter`.

## In a theme

`resources/shop-categories/show` gets `$filter` (null when the category lists no goods):

| Call | Gives |
|---|---|
| `offered()` | what to draw: `Offer` (`key`, `label`, `look`, `open`, `active`, `options`; for "from" and "to" `from`, `to`, `lowest`, `highest`, `fromName`, `toName`) with `Option` (`name`, `value`, `label`, `count`, `selected`, `color`, `isDisabled()`) |
| `chosen()`, `clearUrl()` | what is on, each with the address without it; the address without any |
| `sorts()`, `sort` | the orders with their names, the present one |
| `kept` | what a form of your own sends as hidden inputs: the words of a search |
| `action()`, `query([...])`, `url([...])` | the page's plain address; the address with something changed |
| `count()`, `isNarrowed()`, `value('price')` | how many are on; whether the page is not the plain one; a filter's value |
| `variantOf($product)`, `matched($product)` | the variant a card shows; the one that was found, or null |

Ready pieces: `hata-shop::site.partials.goods` (the whole list), `.filters`, `.sort`, `.chosen`.

## Load

A category with goods makes two queries more than without filters (packs; prices and sale), three more when it has subcategories.
With filters on, every offered filter counts its values again beside the others. A `multiple()` field is counted in PHP.
The characteristics are one query together, however many there are, and one to read them.
Variants and prices are looked up once for the whole list, never for each of the goods: a filter's `narrow()` in a site must
not tie its subquery to the outer row either. Measured with 5,000 goods of three variants, 8 characteristics of 20 values,
the queries of a page on MySQL: a plain category 0.4 s, one value 0.4 s, every filter with every value 7 s (PostgreSQL 0.2,
0.2 and 2.8 s).

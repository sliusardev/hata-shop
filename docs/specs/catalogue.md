# Catalogue

## Records

**Category** (`Models\Category`, admin `shop-categories`): `title`, `parent_id`, `description`, `seo_title`, `seo_description`, picture, order.
A record per content language, linked in a group. The parent is of the same language. The picture and the place in the
order are one for the group. The parent list in the form leaves out the category and everything below it.

**Product** (`Models\Product`, admin `shop-products`): `title`, `category_id`, `summary`, `body`, `sections` (rows of
title and rich text), picture, gallery, `weight_g`, `is_featured` ("Best seller"), `related`, order, `seo_title`, `seo_description`. A record per language. Texts and category are
each language's own; variants, pictures, gallery, weight, "featured" and order are shared.

**Variant** (`Models\Variant`, rows inside the product's form): `units` (a box of N packs), `label`, `sku` (unique),
`price`, `old_price`, `is_active`, `in_stock`, order. It belongs to the product's **translation group**, so a price is entered once.

## Rules

- A product has at least one variant row.
- `price` has at most two decimals after a point (`120,50` is refused). `old_price` must be higher than `price`.
- With two or more active variants each needs a name of its own in every language (`Rules\DistinctVariant`).
- A variant's name is "Box of N packs" when it has `units`, else its `label`, else the values of its
  [characteristics](characteristics.md).
- A category or product keeps its translations: they cannot be unlinked or moved to another language.
- New records go last (`HasPosition`); a translation takes its group's place. The list is ordered by drag.
- A product is copied with Replicate; the copy goes last.
- Categories and products have a trash. Deleting a category for good leaves its products and subcategories without a
  category. The variants go with the last product of their group.

## Related goods and best sellers

`Shop::related($product, 4)` and `Shop::popular(4)` (`Support\Recommendations`): public goods of the page's language with
something in stock.

- **Related:** those ticked in the product's "Related" tab (translation groups, shared by the languages), in the order of
  the list's ticks; with none of them to show, those of its category and below, in the shop's order. Never itself.
- **Best sellers:** those marked `is_featured`, then the most ordered of the last 90 days (orders not cancelled, not
  suspect). The count of orders is cached for an hour.
- The package's product page shows the related goods, the catalogue's first page the best sellers. A theme's product page
  gets `$related`.

## Public pages

Addresses start at `catalog_bases`, per language: `/catalog`, `/catalog/<category>`, `/catalog/<category>/<product>`. A
category's parents are in the trail, not in the address. `?variant=<id>` preselects a variant and is not canonical.

- **Search texts** (`Forms\SearchTexts`): `seo_title` (up to 255, printed with " - " and the site's name, and alone as
  `og:title`) and `seo_description` (up to 500) replace the record's own title and summary or description in the head.
  Each is the language's own; an empty one changes nothing. A product has them on a tab of its own, a category in a
  section, both with Hata's search preview.
- The catalogue's first page lists the top categories.
- A category lists its subcategories and the products of **itself and everything public below it**, 24 a page, narrowed and ordered by the address
  ([filters](filters.md)).
- A category that is not public takes its products off the lists; their own pages still open.
- A product with no active variant says it is not available.
- A variant out of stock (`in_stock` off, shared by the languages; no quantities are kept) is shown marked, with no way to
  buy it. The page and a card open on the first in stock; a product with none says "Out of stock".
- A product page prints schema.org `Product` with an `Offer` per active variant, `InStock` or `OutOfStock`.
- Sections are cleaned again before printing (`Support\ProductSections`), since a row may be written past the form.

`HataShop\Shop::catalogue()` gives a theme the category tree with counts in three queries a request. The trees are read by
one recursive query each (`Support\CategoryTree`), safe against a loop in the data.

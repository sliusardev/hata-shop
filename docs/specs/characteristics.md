# Characteristics

What goods are told apart by, made by a manager: colour, size, weight, "vegan". Shop → Characteristics
(`shop-characteristics`, permissions `view`, `create`, `edit`, `delete`). Code: `Models\Characteristic`,
`src/Characteristics`, `Resources\CharacteristicResource`.

| Setting | Meaning |
|---|---|
| Name | one for each content language; an empty one falls back to the default language's |
| Kind | a choice of values, a number with a unit, or yes and no |
| Values | for a choice: a name per language, a colour for swatches, in the dragged order; 500 at most |
| Differs by variant | each variant has its own: a size. Otherwise it is the product's |
| Several values | a product may have more than one; not for what differs by variant |
| Categories | those chosen with everything below them, in every language; none is all |
| Show on the product's page | in the table and, for the product's own, in schema.org `additionalProperty` |
| Filter | offered to buyers ([filters](filters.md)) |
| Name in the address | `code`, made from the name; never the name of another filter |

## Rules

- The kind, "differs by variant", "several values" once on, and the code stay as they are while goods have the
  characteristic, those in the trash too.
- A value removed in the form, or a characteristic deleted, is taken off the goods. Both say how many goods lose it and
  ask first.
- Its categories are listed with those in the trash and those deleted for good, named so, until a manager takes them off:
  none chosen means every category, so they are never dropped silently.
- The product's form has a tab with the characteristics of the chosen category; those by variant are in the variants'
  rows. Another category shows others. What is not shown keeps its value, on no page and in no filter, and comes back
  with the category.
- "Add a value" beside them makes a new value without leaving the product; it needs `shop-characteristics.edit`.
- Values are one for all languages of a product. A copy of a product takes them.
- A variant without a name of its own is called by its values: "42, black"; with packs, "Box of 10 packs, black". Two
  variants on sale may not share a name.
- A number has at most nine digits before the point and three after; a comma is a point.
- What was deleted while a product was being edited is left out as it is saved.

## Storage

A product and a variant hold their values in their JSON column `characteristics`: by the characteristic's id the keys of
the values, a number as text or `true`. `shop_characteristic_index` repeats them, a row for a value, and is what filters
ask; the models write it on every save (`Models\Concerns\HasCharacteristics`). Code that changes the column by a query
update writes the index itself: `app(CharacteristicIndex::class)->write($record)`.

## In a theme

`resources/shop-products/show` gets `$characteristics`, a list of `Fact`: `code`, `name`, `value` (in words, with the
unit), `colors`. They are the product's and those of the variant shown.

## Load

One small query a page for the shop's characteristics, one more of the categories' ids when some characteristic belongs to
certain ones. A product without any asks nothing.

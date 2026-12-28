# Changing the goods of an order

## Why

While an order is `new` or `confirmed`, the manager settles it by phone: another quantity, one product instead of
another. The shop's design (2026-12-22, "Admin") promised this; the card is read only for goods today.

Not the goal: orders made by hand, discounts, prices typed by hand, delivery cost, telling the buyer of a change.

## Approaches

- **A, chosen (owner, 2026-12-28):** Hata's action dialogs learn rows (`Repeater`); the shop adds one "Change goods"
  dialog. One save, one history entry, and every site gets lists in dialogs. Costs a Hata release first.
- **B:** an action per line. Replacing a product takes several steps and leaves several history entries.
- **C:** a page of its own for the goods. No Hata change, but a one-off screen.

## Part 1: Hata, rows in an action's form

- `Repeater` is accepted in `Action::schema()` and in a step: add, remove, move, duplicate, fold, `minItems()`,
  `maxItems()`, `itemLabel()`, validation per row with the failing row opened, as on a page.
- The row actions take the form's root (`mountedActionsData.<n>`) as field actions and the server search do already.
  A root that is no mounted action, a hidden or unknown list and an unknown item stay a 404; a read-only list only folds.
- Still refused in a dialog: the relationship `Repeater`, `Builder`, `MenuItems` (nothing needs them yet).
- Docs: the forms spec, the guide, a decision; tests; release as the next minor.

## Part 2: the shop

**The dialog.** A header action "Change goods" on the order's card, shown for `new` and `confirmed`, with
`shop-order-changes.edit`. Rows of two fields: the product variant (a searchable list) and the quantity. It opens filled
with the order's lines; a line is added, removed or given another variant.

**Prices.** A variant that was already in the order keeps the price and names it was sold at, whatever its quantity.
A newly added variant gets today's price and the names in the order's language. The buyer agreed to the old prices.

**Rules.**
- At least one line (to drop everything, cancel the order), at most 50, 1 to 999 of one. A variant named twice is one line
  with the sum.
- Only variants that are sold can be added. A line whose variant was switched off or deleted stays, and can be
  removed or recounted.
- The total is counted again on the server; nothing from the browser is a price.
- The order is locked while saving. If its lines or status changed since the dialog opened, nothing is written and the
  manager is told.
- Saving unchanged writes nothing.

**History.** One event "goods changed": who, when, and the lines and total before. The card shows the old and new total.

**Afterwards.** The thank-you page, export and widgets read the order, so they show the new goods. No letter, channel
message or bell: the manager made the change.

**Code.** `Actions\ChangeOrderGoods` (lock, compare, price, write), beside `ChangeOrderStatus`. No migration: events
already hold `data`. The orders spec is updated with the code; tests on three databases.

## Left to the builder

Class layout, wording (en, uk), how the two fields sit in a row on a narrow dialog.

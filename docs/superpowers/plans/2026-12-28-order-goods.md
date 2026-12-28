# Changing the goods of an order: plan

> Execution: native (superpowers:executing-plans), one final review of both branches.

**Goal:** the manager changes an order's goods in a dialog while it is `new` or `confirmed`.

**Spec:** `docs/superpowers/specs/2026-12-28-order-goods-design.md`

**Constraints:** no migration; no Flux Pro; translations en and uk (shop public lines also ru, none new here); Hata never
names the shop; public repositories, invented data only; merge, push and tag only on the owner's word.

**Review focus**
1. Rows in a dialog opened from a list or a table widget (no page form on the component) work as on a record page.
2. A forged row call (`data` form of another component, unmounted index, unknown list or item) is a 404.
3. A variant of the order deleted or switched off after the dialog opened: the save keeps the line, never a 500.
4. The order corrected by a repeated checkout or confirmed by a colleague while the dialog is open: stale, nothing written
   when lines or status differ.
5. Quantities as typed: empty, 0, 1.5, 1000, two rows of one variant summing over 999: a field error, nothing written.

## Task 1: Hata, rows in an action's form (branch `dialog-rows` in ../hata)

**Files:** `src/Forms/Components/Field.php` (`problemInAction()`: refuse rows but a non-relationship `Repeater`),
`src/Livewire/Admin/Concerns/HasRows.php` (row actions work on any form root),
`src/Actions/Concerns/InteractsWithActions.php` (action-form targets resolve `RowsPath` and give row built-ins),
`src/Forms/Concerns/InteractsWithForm.php`, `resources/views/partials/admin/content/fields/rows.blade.php` (the context's
`form` comes from `$model`'s root), `src/Forms/Form.php` (`fill()` of a second form folds `collapsed()` lists, keeps
the page's folded items), `docs/specs/forms.md`, `website/` guide, `docs/decisions.md` (140), `CLAUDE.md` index.
**Test:** `tests/Feature/Actions/ActionRowsTest.php`.

**Produces:** `Repeater::make(..)->schema([..])` accepted in `Action::schema()` and `Step`; context
`['placement' => 'field', 'form' => 'mountedActionsData.<n>', 'path' => <list>]` runs `add`, `delete`, `clone`,
`reorder`, `collapse`.

- [ ] Failing tests, on a list page and on a record page: `fillForm()` shows the rows; `add`, `delete`, `clone`,
  `reorder` change `mountedActionsData.0.lines` only; `collapse` folds; submit hands the closure
  `$data['lines']` as a list without `_key`; `required()` in a row puts the error at
  `mountedActionsData.0.lines.0.qty` and opens that row; `minItems()`/`maxItems()` hold; rows in a step are checked on
  Next; forged calls are 404; `Builder`, `MenuItems` and a relationship `Repeater` are still refused.
- [ ] Run: `vendor/bin/pest tests/Feature/Actions/ActionRowsTest.php` — fails on "holds rows (Repeater)".
- [ ] Implement; update the refusal tests that used a `Repeater` as the refused action field.
- [ ] Green: the new file, `tests/Feature/Forms`, `tests/Feature/Actions`; `vendor/bin/phpstan`, `vendor/bin/pint --test`.
- [ ] Spec, guide, decision 140; commit. Then full `composer test`; MySQL, PostgreSQL, browser suites before release.
- [ ] A browser check in the demo (a dialog with rows: add, drag, remove). Release v0.46.0 on the owner's yes.

## Task 2: shop, `Actions\ChangeOrderGoods` (branch `order-goods`)

**Files:** create `src/Actions/ChangeOrderGoods.php`; modify `src/Models/OrderEvent.php` (`GOODS = 'goods'`).
**Test:** `tests/Feature/OrderGoodsTest.php`.

**Produces:**
- `ChangeOrderGoods::fingerprint(Order $order): string` — status and lines (id, variant, quantity, price).
- `ChangeOrderGoods::rows(Order $order): list<array{item: string, qty: int}>` — `item` is the variant id as a string, or
  `line:<order item id>` where the variant is gone.
- `ChangeOrderGoods::handle(Order $order, array $rows, ?int $userId, string $expected): bool` — false when the
  fingerprint differs or status is not `new`/`confirmed`; true and nothing written when unchanged; throws
  `ValidationException` on `lines` for no lines, over 50, quantity outside 1–999 (after summing), a variant not sold.

A line already in the order keeps `title`, `variant_name`, `sku`, `url`, `unit_price`; a new one comes from
`Quote::of([...], $order->locale)`. Lock the order row. Event data: `lines` (before), `total`, `new_total`.

- [ ] Failing tests: kept price after the product's price rose (quantity 1→3 counts the old price); added variant gets
  today's price and the order language's name; same variant twice sums; removed line; deleted variant's line survives and
  recounts; switched-off variant cannot be added; `shipped` and a stale fingerprint write nothing; unchanged writes no
  event; no `OrderPlaced`/`OrderCorrected` and no delivery; event data and user; the errors above.
- [ ] Implement; green on SQLite, MySQL, PostgreSQL; phpstan, pint; commit.

## Task 3: shop, the dialog, the card, docs

**Files:** modify `src/Resources/OrderResource.php`, `resources/views/admin/order/history.blade.php`,
`resources/lang/{en,uk}/orders.php`, `composer.json` (`sliusardev/hata` ^0.46), `docs/specs/orders.md`, `README.md`.
**Test:** `tests/Feature/OrderResourceTest.php`.

Header action `changeGoods` after `changeStatus`: `Repeater::make('lines')->minItems(1)->maxItems(50)` of
`Select::make('item')->searchable()->required()` and `TextInput::make('qty')->numeric()->required()` with
`integer|min:1|max:999`. Options: sold variants as "product · variant", plus the order's own lines by their stored names.
`mountUsing` fills `rows()` and `mergeArguments(['from' => fingerprint])`, as `changeStatus` does. History shows
"Goods changed · old total → new total".

- [ ] Failing tests: shown for `new`/`confirmed` with `shop-order-changes.edit` only; dialog filled; save changes the
  card and history; stale notification; row errors; a constant number of queries for the options.
- [ ] Implement; full shop suite on three databases; commit.
- [ ] Browser pass on nyam-nyam (desktop, phone, dark), with Hata's released version.
- [ ] Final review of both branches, fixes, then ask for merge and push.

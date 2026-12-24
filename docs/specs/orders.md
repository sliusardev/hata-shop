# Orders

## The record

`shop_orders`: number, token (the thank-you address), idempotency key, status, source (`cart`, `quick`), language, name,
phone, email, delivery method and its fields, payment method, comment, currency, total, manager's note, page, masked IP.
Lines in `shop_order_items`, history in `shop_order_events`.

**Numbers** go up by one from a locked row (`shop_sequences`): two orders at once get two numbers, a refused one leaves no
gap. `php artisan hata:shop-order-number N` sets the next one, only above the highest taken.

## Statuses

`new`, `confirmed`, `shipped`, `completed`, `cancelled`. The usual next step has its own button; "Change status" sets any
of them (a small shop corrects its own mistakes). Every change is recorded with who did it. A step or a dialog opened
before someone else's change writes nothing (`Actions\ChangeOrderStatus` locks the row and compares).

## Admin

Menu "Shop" → "Orders". An order is not created or edited by hand: the card shows summary, goods, buyer, history and
where the messages went. Only the status and the manager's note change.

- List: a tab per status with counts; search by number, name, phone (typed any way); filters by date, delivery, payment,
  source.
- Export (XLSX, CSV): a row an order, goods in one cell; the note is off by default (`Exports\OrderExporter`).

| Permission | Gives |
|---|---|
| `shop-orders.view` | the list, the card, the bell, the dashboard widgets |
| `shop-orders.export` | export |
| `shop-order-changes.edit` | status and note |
| `shop-order-messages.send` | "Send again" |

## Dashboard

For `shop-orders.view`, first on the dashboard. Keys for `Hata::dashboard()`: `order-stats` (new orders; this month's
orders and sum, cancelled aside), `orders-chart` (30 days, cancelled aside, days in the site's timezone), `latest-orders`.

## Known limits

- The history shows the new status of a change, not the old one (both are stored).
- Goods of an order cannot be changed in the admin yet.
- The month's sum adds amounts as they are stored: after a change of currency it would mix them.
- The chart counts its days in PHP from every order of the 30 days.

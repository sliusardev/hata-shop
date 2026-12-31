# Orders

## The record

`shop_orders`: number, token (the thank-you address), idempotency key, status, source (`cart`, `quick`), language, name,
phone, email (in lower case), the buyer's account (`user_id`), delivery method and its fields, payment method and, when paid online, when it was to be paid (`payment_moment`; its money is in Hata's `payments`), comment, currency, total, manager's note, page, masked IP, and what the buyer agreed to (`terms`, `terms_accepted_at`,
[cart-checkout](cart-checkout.md#what-the-buyer-agrees-to)).
Lines in `shop_order_items`, history in `shop_order_events`.

**Numbers** go up by one from a locked row (`shop_sequences`): two orders at once get two numbers, a refused one leaves no
gap. `php artisan hata:shop-order-number N` sets the next one, only above the highest taken.

## An order that looks like spam

`is_suspect`: the form's hidden field was filled in. While such an order is `new`, a red badge stands beside its status in the list, on the card
(with what to do) and in the dashboard's latest orders. The team's message and the bell say it; the buyer is sent no letter, since a robot
may name a stranger's address. Confirming or cancelling the order ends the warning. It counts in the statistics as any order until cancelled.

## Whose order it is

With the feature `customer-accounts` on (off at the start), an order placed by a signed-in buyer keeps their `user_id`. It is
written once, from the session and never from the request; a repeat with the same key does not change it. Not kept for who has yet to
confirm the email, nor for who may `shop-orders.view`: a manager types in orders for buyers who phone.

A buyer sees (`Order::ofBuyer($user)`) the orders with their `user_id`, and a guest's orders (`user_id` null) with the same email, only while
`hasConfirmedEmail()`. Asked on reading, so changing the email changes which guest orders are seen. Not by email: an order
marked as spam, until the shop confirms it (new or cancelled, it is nobody's). Never by phone: nobody checks it.

A deleted account leaves its orders (`nullOnDelete`). From then on they are as a guest's: seen by whoever has
confirmed the email the order names, which is how the same person finds them again. An unconfirmed account with an order is not cleaned up (the foreign key).

The pages: [account](account.md).

## Statuses

`new`, `confirmed`, `shipped`, `completed`, `cancelled`. The usual next step has its own button; "Change status" sets any
of them (a small shop corrects its own mistakes). Every change is recorded with who did it. A step or a dialog opened
before someone else's change writes nothing. `Actions\MoveOrder` takes one change of an order at a time, settles reserved
money, writes the status (`ChangeOrderStatus` locks the row and compares) and follows with the letters.

## Admin

Menu "Shop" → "Orders". An order is not created or edited by hand: the card shows summary, goods, buyer, history and
where the messages went. The status, the manager's note and, while the order is `new` or `confirmed`, the goods change. A
note saved over one someone else has changed meanwhile is refused, and the dialog keeps what was typed.

- The card, after the team's letter: at the top the status, when, from where, three tiles (to pay, goods, delivery), the
  buyer's comment and the manager's note; then the goods, each with its picture, a link to its page on the site and to
  the product in the admin, variant, SKU, quantity × price and sum, and the total. Beside them the buyer with "Call" and
  "Write", and the history. Names, prices and the link are the order's own; the picture is the product's now (an order
  keeps none), and an icon stands in its place once the variant is deleted.
- A row of the list: number and date, status, buyer and phone, how many pieces and positions, total, delivery; a click
  on it opens the order. What was ordered, with its pictures, is on the order's page alone.
- List: a tab per status with counts; search by number, name, phone (typed any way); filters by date, delivery, payment,
  payment state (awaiting payment, reserved, paid, needs a check; an order paid another way is in none) and source.
- A badge of the payment's state stands beside the status; the list costs three queries more, whatever the rows.
- Export (XLSX, CSV): a row an order, goods in one cell; the note is off by default (`Exports\OrderExporter`).

| Permission | Gives |
|---|---|
| `shop-orders.view` | the list, the card, the bell, the dashboard widgets |
| `shop-orders.export` | export |
| `shop-order-changes.edit` | status, note, goods and "Send payment link" |
| `shop-order-messages.send` | "Send again" |
| `shop-order-buyers.erase` | "Erase the buyer's data" |

## Changing the goods

A manager may add a variant that is out of stock.

"Change goods" (the header's menu, `new` and `confirmed`) opens a dialog with a row a line: what is sold and how many
(`Actions\ChangeOrderGoods`).

- A variant that was in the order keeps the price and names it was sold at, whatever its quantity. An added one gets
  today's price and the names in the order's language. The browser never names a price.
- At least one line (to drop everything, cancel the order), at most 50, 1 to 999 of one. A variant named twice is one
  line with the sum.
- Only variants on sale can be added. A line whose variant was switched off or deleted stays, to be recounted or removed
  (a deleted one is named by its line).
- The order is locked while saving. If its lines or status changed since the dialog opened, nothing is written and the
  manager is told. Saving unchanged writes nothing.
- History gets "Goods changed" with the old and new total; the event keeps the lines and total before.
- Not offered when the order's currency is not the shop's now.
- Nobody is told: no letter, channel message or bell. The thank-you page, export and widgets show the new goods.

## Payment

Money is read from Hata's payments of the order (`delivery-payment.md`); the shop writes them only through `Cashier`.

- **Leaving `new`** for confirmed, shipped or completed, with something owed on an online method and no link sent yet:
  the payment is made and the buyer gets "Pay for the order", if it was to be paid after confirmation or the buyer was
  never taken to a service (a start that failed counts as never taken; `Actions\FollowOrderStatus`, `SendPaymentLink`).
  Without an email, with the letter switched off, or when no payment can be made, the status changes all the same and the
  manager is told.
- **Reserved money** (`Actions\SettleHold`, before the status changes). Leaving `new` for a working status captures, per
  payment, the smaller of what it holds and what the order still owes, payments without a flag first; `cancelled` releases every hold, and money that lands while it does is told to the manager. A clear refusal
  keeps the status and shows the service's reason. No answer, or the same operation already asked for, changes the
  status and says it is being checked. A hold with a wrong sum, or one the order no longer needs, is left and told. Where the gateway cannot be used
  (its service is gone, its keys or settings are refused) or the hold's time is over, the status changes and the manager
  is told. A release gives back every hold of a payment.
- **A hold order** also has its unpaid hold payment closed as it leaves `new`. The link goes by itself only when nothing
  was taken or reserved and the hold was never opened or was released; a link already sent that now leads to a closed or released
  payment is sent anew; a buyer sent to pay who did not gets no letter,
  but a payment to take at once replaces the closed one, so "Pay" stays. What is owed beyond money taken is the
  manager's to ask for, and they are told.
- **Cancelling** closes the open payments, and nothing is asked of a cancelled order: with nothing taken it has no
  payment state at all. Money taken stays; the manager is told to give it back.
- **Changing the goods** brings an open payment to the new sum and cancels one for money no longer owed. Nothing is sent.
- **The buyer** sees on the thank-you page and in the account: what is to pay or left, "Paid", or what was given back,
  and "Pay" while there is a payment to pay. A page makes no payment. A theme's view gets `$money`: `state`, `url`,
  `owed`, or null.
- **Money received** is heard from `PaymentChanged` by a queued listener (`Listeners\RecordPayment`): a history line
  with what was reserved (or that the reserve ended), taken and given back; money reserved for a `new` order sends
  `shop.order-held` and the bell, for one already in work only the bell, as when a hold of such an order ends untaken
  (a capture the service never confirms and keeps holding is dropped by Hata without a word: its day-before warning is
  the signal); once the order is paid, `shop.order-paid` and the bell; a flagged payment rings
  the bell. Only money that came in pays an order: an extra payment given back tells nobody it is paid again. A lost
  event costs those, never the order's state.
- **Every change of money** brings the order's open payments to what it now owes: a link must not take money for an
  order that was refunded, or paid by another payment.
- **A suspect order** still new is sent no link, by any way.
- Beside a link to pay, the letter and the pages show the owner's own words of the method only, never the usual "we will
  send a link".

**The card** has a block "Payment" where there is something to say: the state, paid and left, the link to copy, and for
`payments.view` a link to the payment, where money is given back (`payments.manage`). **"Send payment link"** (the header's
menu) is offered for an online method with something owed on an order not cancelled; each press sends the letter again,
or shows the address when the buyer left no email. The export has the state and the sum paid, off at the start.

## Erasing the buyer

"Erase the buyer's data" (the header's menu, `completed` and `cancelled`, after a question) is for a buyer who asks to be
forgotten and for old orders (`Actions\EraseOrderBuyer`). There is no way back.

- Erased: name, phone, email, the tie to the account, delivery, comment, manager's note, page, IP, the contacts kept in the history and the log
  of sent messages. Kept: number, date, goods, sums, payment method; the dashboard and the export count the order as before.
- What was already sent to an email, a messenger, a webhook or a file stays there: that is for the shop to erase.
- The history gets "Buyer's data erased" with who did it. An order itself is never deleted.
- A repeated sending of the order brings nothing back.

## Currency

An order is shown everywhere in the currency it was placed in (`Order::total()`, `OrderItem::unitPrice()`, `total()`);
the month's sum counts only orders in the shop's currency now. The export writes sums as numbers; its column "Currency" is
off at the start.

## Dashboard

For `shop-orders.view`, first on the dashboard. Keys for `Hata::dashboard()`: `order-stats` (new orders; this month's
orders and sum, cancelled aside), `orders-chart` (30 days, cancelled aside, days in the site's timezone), `latest-orders`.

## Known limits

- "Change goods" draws every variant on sale in every row: fine for a small catalogue, slow for hundreds of variants
  and many lines. Hata's rows cannot search on the server yet.
- The history shows the new status of a change, not the old one (both are stored).
- The chart counts its days in PHP from every order of the 30 days.

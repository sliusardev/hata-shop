# Messages

The shop declares five messages to Hata's outbox; their words and channels are edited in the admin ("Templates").

| Key | To | At the start | When |
|---|---|---|---|
| `shop.order-team` | the channels picked for it (email, Telegram, webhook, …) | on, none picked | a new order; a corrected one and one that looks like spam, each marked |
| `shop.order-customer` | the buyer's email, in the order's language | off | a new order that does not look like spam |
| `shop.order-payment` | the buyer's email | **on** | the link to pay: after confirmation, or "Send payment link" (`orders.md`) |
| `shop.order-paid` | the channels picked for it, and the bell | on, none picked | the order became fully paid by a payment |
| `shop.order-held` | the channels picked for it, and the bell | on, none picked | money was reserved for a `new` order, once a payment |

**Placeholders:** `{number}`, `{total}`, `{name}`, `{phone}`, `{delivery}`, `{payment}`, `{comment}`, `{payment_url}` (empty when there is nothing to pay), `{until}` (`shop.order-held` alone: the day the hold ends), `{goods}` (each line's title with the
variant, then quantity × price = sum). The messengers' text ends with the goods, so what a messenger's limit cuts off is never the buyer.

**Layouts:** the team's `hata-shop::mail.shop-order-team.table` (the first, so the default: what to pay, how much of what
and where it goes at the top, the goods in a table) and `.full`, the buyer's `…shop-order-customer.full`, each with a
text version. The buyer's phone stands as text, to be copied. A site
draws its own under `resources/views/hata/mail/` (`php artisan hata:mail-layout`). A layout gets `order`, `items`,
`delivery`, `payment`, `instructions`, `phones`, `payUrl` (null when there is nothing to pay; the buyer's letter draws
  "Pay" with it). The payment letter uses the buyer's layout, the paid and held ones the team's.
- The team's letter of an online order with nothing taken says "awaiting payment".

- The team's letter has everything about the buyer, a link to the card, and replies to the buyer.
- The buyer's letter has goods, delivery, payment with its words, and the shop's phones; replies go to
  `hata-shop.reply_to`, else the site's sender.
- A webhook gets number, total, currency, name, phone, items, the card's address, `corrected` and `suspect`.

**The bell:** a new order notifies everyone with `shop-orders.view`, after the response is sent (`Listeners\RingTheBell`).

Sending is queued by Hata: without a queue worker a delivery stays "pending". Events: `Events\OrderPlaced`,
`Events\OrderCorrected`. A change of status sends nothing but the payment link.

A flagged payment sends no message: the bell warns of it. Money reserved for an order already in work sends none either:
the bell asks to take it in "Payments".

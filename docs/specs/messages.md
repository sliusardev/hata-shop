# Messages

The shop declares two messages to Hata's outbox; their words and channels are edited in the admin ("Templates").

| Key | To | At the start | When |
|---|---|---|---|
| `shop.order-team` | the channels picked for it (email, Telegram, webhook, …) | on, none picked | a new order; a corrected one and one that looks like spam, each marked |
| `shop.order-customer` | the buyer's email, in the order's language | off | a new order that does not look like spam |

**Placeholders:** `{number}`, `{total}`, `{name}`, `{phone}`, `{delivery}`, `{payment}`, `{comment}`, `{goods}` (each line's title with the
variant, then quantity × price = sum). The messengers' text ends with the goods, so what a messenger's limit cuts off is never the buyer.

**Layouts:** the team's `hata-shop::mail.shop-order-team.table` (the first, so the default: what to pay, how much of what
and where it goes at the top, the goods in a table) and `.full`, the buyer's `…shop-order-customer.full`, each with a
text version. The buyer's phone stands as text, to be copied. A site
draws its own under `resources/views/hata/mail/` (`php artisan hata:mail-layout`). A layout gets `order`, `items`,
`delivery`, `payment`, `instructions`, `phones`.

- The team's letter has everything about the buyer, a link to the card, and replies to the buyer.
- The buyer's letter has goods, delivery, payment with its words, and the shop's phones; replies go to
  `hata-shop.reply_to`, else the site's sender.
- A webhook gets number, total, currency, name, phone, items, the card's address, `corrected` and `suspect`.

**The bell:** a new order notifies everyone with `shop-orders.view`, after the response is sent (`Listeners\RingTheBell`).

Sending is queued by Hata: without a queue worker a delivery stays "pending". Events: `Events\OrderPlaced`,
`Events\OrderCorrected`. A change of status sends nothing yet.

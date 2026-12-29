# Online payment in the shop: design

2026-12-29. Release 1 of 2. It builds the section "The shop" of Hata's payments design
(`hata/docs/superpowers/specs/2026-12-29-payments-design.md`) on Hata v0.54.0 (`hata/docs/specs/payments.md`).

## Why

A buyer can only choose how they intend to pay; the money moves outside the site. A shop must be able to take it
online, through any service Hata has a provider for, without the shop knowing anything particular about one.

## Goals

- Each switched-on payment gateway is a payment method of its own, beside the three offline ones.
- Per method: taken **at checkout** or **after confirmation**.
- The order says whether it is paid; the buyer can pay later; the team hears of the money.
- Nothing moves money by itself.

## Non-goals (this release)

Holds (release 2: captured on "Confirm", released on "Cancel"), automatic refunds, cancelling unpaid orders by
themselves, a payment link for an order with an offline method, subscriptions, delivery cost in the total.

## Anti-goals

An order lost because a payment service failed. "Paid" set by the buyer's return. A service's name in the shop's code.
A query on every catalogue page view, or at boot, that exists only for payments.

## Approaches

| | For | Against |
|---|---|---|
| **A. A method per gateway** (chosen by the owner) | no new tables or pages; the approved design | two moments on one service need two gateways |
| B. The shop's own "online method" records pointing at gateways | several methods on one gateway | a table, pages, permissions; methods set up in two places |
| C. One "online" method with a gateway chosen in settings | smallest | the buyer cannot choose between services |

## The methods

A gateway is offered at checkout when it is ticked in the shop's payment settings, is active, its provider is
installed and takes the shop's currency, the feature `payments` is on and, in production, it is not in test mode
(*my call*: nobody at checkout is offered test money; try production with a payment made by hand).

The settings tab "Payment" shows every gateway as a method with a card:

- the name for the buyer, per language; empty, "Pay online ({service})", since a gateway's own name is internal;
- the words for the buyer, per language, as other methods have;
- when to pay: at checkout (the start value) or after confirmation.

"Buy now" draws the methods on the product page, so the offered gateways are kept in the cache and forgotten when a
gateway or the payment settings change (*my call*). A new gateway is not ticked. Without any gateway the tab links to "Payment gateways".

A method's key is made from the gateway's id (no dots: it is used in settings and in the page's script). An order whose
gateway is gone or whose method was switched off keeps the key and shows the name, or "Online payment".

## The order and its payments

`Order` is `Payable` with `HasPayments`: its total, its currency, "Order 1024", its lines for a receipt, its language,
email and phone, and the thank-you page as the address to come back to. The shop writes payments only through
`Cashier`. Whether an order is paid is read from them (`paidAmount()`), not stored on the order.

What the shop shows of it: **awaiting payment**, **paid**, **partly paid** (with what is left), **more than paid**
(with what to give back), **refunded**, **needs a check** (a flagged payment). An order with an offline method and no
payment shows nothing new.

**When to pay is fixed on the order** as it is placed (and set again when a repeat corrects the method): changing the
setting later changes nothing for waiting orders.

## Paying at checkout

1. The order is stored as now.
2. After the transaction, before `OrderPlaced` (the buyer's order letter may carry "Pay"): the payment is requested and
   started. A service that answers with an address: the buyer is
   sent straight there. One that needs a form or its script (LiqPay, Paddle): to the payment's page, one press more.
3. Anything failing: the buyer lands on the thank-you page, which has "Pay". The order is made whatever happens.
4. The same key sent again while the order is unpaid leads the same way. If the method was corrected, the open payment
   of the old one is cancelled.

The cart is emptied when the order is stored, before the buyer leaves (the script does so already). An order that looks
like spam is not sent to pay and gets no "Pay" until it is confirmed. The limits on orders stand as they are.

## Paying after confirmation

The checkout and thank-you page say that the shop will confirm and send a link. When the order leaves `new` for a
working status (`confirmed`, `shipped`, `completed`), the payment is requested and the buyer is sent the letter "Pay for
the order" with the link, once. A status changed back and forth sends nothing again. The same happens to an "at checkout"
order whose buyer was never sent to pay (marked as spam, or the start failed); one who was sent and did not pay gets no
letter by itself. Without an email the manager is
told to copy the link. A payment that cannot be made (the gateway is off, the currency changed) leaves the status
changed and tells the manager why.

## Where "Pay" is

The thank-you page, the order in the buyer's account and the buyer's letters, while something is left to pay and the
order is not cancelled. It leads to the payment's page (`hata_payment_url()`); opening a page starts nothing. The
thank-you page and the account say "paid" or what is left. A page view makes no payment: the payment is the one
made at checkout, at confirmation or by the manager; where there is none that can be paid, there is no button and the
manager makes one. A theme's own views get the same data.

## What an order owes (*my call*)

The first that fits:

1. a flagged payment: **needs a check**;
2. money was refunded and less than the total is left: **refunded** or **partly refunded**. A refund never opens the debt
   again: no "Pay", no link;
3. taken less refunds is over the total: **more than paid**; equal: **paid**;
4. something was taken: **partly paid**; nothing: **awaiting payment**.

`Cashier::request()` would ask for refunded money again, so the shop asks only in the last case. When the total drops to
what is already paid, the shop cancels the open payment for the difference itself (`Cashier` leaves it open).

## The manager

- The list: a badge of the payment beside the status, and a filter: **awaiting payment** (an online method, not
  cancelled, awaiting or partly paid), **paid** (paid or more), **needs a check**. Orders with offline methods are in
  none.
- The card: a block "Payment" with the state, what was paid and what is left, the link to copy, and a link to the
  payment in "Payments" (for `payments.view`). Refunds are made there, under `payments.manage`.
- **"Send payment link"** (`shop-order-changes.edit`): for an order with an online method and something left to pay.
  Makes or refreshes the payment, sends the letter if there is an email and shows the link. It may be pressed again.
- **Cancelling** an order cancels its open payments. Money already taken stays; the card says that it has to be given
  back.
- **Changing the goods** brings an open payment to the new sum. Paid and the total grew: "partly paid", the manager sends
  a link for the difference. Total fell below what was paid: "more than paid", the manager refunds. Nothing is sent by
  itself.
- **Erasing the buyer** leaves the payments, which hold no contacts.
- Export: columns for the payment's state and the sum paid, off at the start.

## Messages

| Key | To | At the start | When |
|---|---|---|---|
| `shop.order-team` (exists) | team | as now | says "awaiting payment" for an online method |
| `shop.order-paid` | team | on; channels as picked, and the bell | the order became fully paid, once per payment |
| `shop.order-payment` | buyer | **on** | after confirmation, and by "Send payment link" |

`shop.order-payment` is on unlike other buyer letters: without it "after confirmation" does nothing. Hata switches every
buyer message off at the start, so **Hata v0.54.1 first**: a message may declare that it starts on.

The team's messages start with no channels, so money also rings the bell (`shop-orders.view`), as a new order does. A
flagged payment (other money, paid twice, paid after cancellation) and a part payment send no message: the bell warns of
a flagged one, the history records both. The order's history
records the link sent, money received and money given back.

Money received is heard from `PaymentChanged`, by a queued listener. The event comes at most once: a lost one costs a
message and a history line, never the order's state, which is read from the payments.

## Constraints

- `sliusardev/hata` `^0.54.1`. A gap found in Hata is fixed in Hata, not worked around.
- The registry of methods is built at boot: gateways are read only when the methods are first asked for. Their settings
  must be applied without a query per gateway at boot.
- Catalogue pages: no new queries. The order list: a fixed number more, whatever the rows. Views make no queries.
- A service is never called inside a database transaction.
- uk and en lines together; the specs `delivery-payment.md`, `cart-checkout.md`, `orders.md`, `messages.md`,
  `account.md`, `settings.md` in the same change.

## Tests

With Hata's test provider: both moments end to end, a failed start, the repeat with a key, a method switched off,
cancel, changed goods up and down, messages sent once. A browser pass of checkout, thank-you, account and the order's
card on nyam-nyam, whose theme has its own checkout, "Buy now", thank-you and account views and an older Hata pin:
changing them is part of the work.

## Left to the builder

Class names, how the gateway methods' settings are stored, the wording, the badges' colours, the letter's layout.

## Release 2: holds

2026-12-29, approved by the owner. No change in Hata: its core captures, releases and warns a day before a hold ends.

**The third moment.** A method's "when to pay" gains **hold at checkout**, offered only where the service holds, with
the days it keeps a hold beside it (PayPal 3, Stripe and LiqPay 7, monobank 9, WayForPay 20; Paddle does not hold). The
buyer goes to the service as with "at checkout"; the sum is reserved, not taken.

**The order.** A new state **held**: nothing is left to pay, so there is no "Pay" and no link. The buyer reads that the
sum is reserved and charged on confirmation; the list filters by it. Goods changed upward leave the difference to pay
(*my call*: shown as "partly paid"). A buyer's repeat cannot change the payment method once money is held or taken
(*my call*).

**Confirm and cancel.** Leaving `new` for a working status captures the smaller of the held sum and what the order
still owes; moving to `cancelled` releases. The service is asked before the status changes. A clear refusal leaves the
status and shows why. No answer changes the status and says the capture is being checked. An open hold payment nobody
paid is cancelled when the order leaves `new`, so money is not reserved after the confirmation.

**A hold that ended** (or was released by hand) before the confirmation: the order awaits payment again, and confirming
it sends the buyer the ordinary payment link.

**The team.** A new message `shop.order-held` ("Money is held, confirm by :date"), on, with the bell. A hold that
arrives for an order already confirmed rings the bell to be captured by hand: nothing moves money by itself. The
history records money held, taken and released.

**Not tried for real:** capture with real keys on monobank and LiqPay; Hata's test provider stands for them.

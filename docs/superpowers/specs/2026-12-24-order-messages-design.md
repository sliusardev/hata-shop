# The shop's order messages and a first orders page

Date: 2026-12-24. Status: **approved by the owner on 2026-12-24**. Part of step 4 of [the shop](2026-12-22-hata-shop-design.md);
the messages themselves were approved in Hata's design of message templates (2026-12-24, "What the shop declares"). This
replaces the shop design's "Letters" where they differ: the words, the channels and the delivery log are Hata's.

## Intent

The manager hears of an order at once and calls the buyer; the buyer, when the owner wants it, gets the order by email. The
message leads to the order in the admin, where a failed sending is seen and sent again.

**Non-goals now** (the next step): statuses, the manager's note, changing goods, export, shop settings, widgets, payment
methods, letters about a confirmed or a sent order.

## Approaches

1. **A read-only orders page with the messages (chosen by the owner).** Links work from the first letter and a failure is seen.
2. The messages alone: no page to link to, no place to see a failure.
3. The whole orders admin first: nothing to revisit, but no letters for long.

## The two messages

| Key | For | Starts |
|---|---|---|
| `shop.order-team` | the team: email and messengers | on |
| `shop.order-customer` | the buyer, by email, when one was left | off |

Placeholders: `{number}`, `{total}`, `{name}`, `{phone}`, `{delivery}`.

- **Team letter:** number, date, source, language; total, positions, delivery; "Call", "Write", "Open in the admin"; buyer,
  delivery, comment; the goods, readable on a phone. Reply-To the buyer. No IP. Short text: number, total, name, phone.
- **Buyer letter:** in the order's language: number, goods, total, delivery, the shop's phones (`Shop::phones()`); what
  happens next is the admin's words. Reply-To `hata-shop.reply_to` (new, null by default).
- **A corrected order** (sent again by the buyer while `new`) goes to the team once more, its subject starting with
  "Corrected"; the buyer gets nothing more. New event `OrderCorrected`.
- A webhook gets number, total, currency, name, phone, goods, the admin link and `corrected`.
- **Look (Call):** the package's layout is neutral and follows the order of the old letter; a site's brand is its own layout
  (`resources/views/hata/mail/shop-order-…`), written in the site.
- The sample for preview and test is an invented order.

## The orders page

Menu "Shop" → "Orders", first in the group. No creating or deleting, nothing to edit.

- **List:** number, date, buyer, phone, total, delivery, source; newest first; search by number, name and phone.
- **One order:** total and source; goods; buyer with "Call" and "Write"; delivery; comment; history; **where the messages
  went**, with "Send again".
- **Permissions:** `shop-orders.view`; `shop-order-messages.send` sends again.
- **The bell:** a new order tells everyone who may view orders, whatever the channels are.

`Order` uses `HasDeliveries`. One migration: the list's search index (see Changes).

## Needed in Hata (v0.45.0)

The shop requires `sliusardev/hata` ^0.45.

1. A message may put words before its subject for a record ("Corrected"), so the admin's words cannot lose it.
2. The deliveries list on a read-only resource may offer "Send again" to who has a permission the resource names.

## Cost

Nothing more on the shop's pages. An order adds, after the response: the messages' rows and the bell; the rest is the queue's.

## Tests

An order sends the team message once; a repeat with the same contacts sends nothing; a correction sends it again, marked;
the buyer gets nothing until switched on, nor without an email; a failing mailer keeps the order; the page shows no create,
edit or delete; who may only view cannot send again. Three databases; a browser pass of the page and both letters.

## Left to the builder

Class names, the look of the neutral layout, language lines (uk, en, and ru for what a buyer reads).

## Changes

- **2026-12-24, while planning:** Hata's lists search a `search_index` column, so the shop has one migration after all.
  The "Corrected" mark goes before the messengers' short text too, which has no subject (`notice()`).
- **2026-12-24, Task 2:** the permission to send again is `shop-order-messages.send`: a read-only resource's key takes no
  further action from a plugin.

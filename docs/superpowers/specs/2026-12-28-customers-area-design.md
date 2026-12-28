# The customers' area: design

Date: 2026-12-28. Status: approved by the owner on 2026-12-28. Packages: `sliusardev/hata` (part 1, v0.50.0), then
`sliusardev/hata-shop`. "Call" marks a decision made by the author, open to correction.

## Intent

A buyer of any shop on Hata Shop has an account, as in any shop: what they ordered, when, for how much, and what has become
of it. The package gives it ready to use; a site changes the look, not the behaviour.

**Goals**
- The buyer's orders with their status, an order's page, "Order again".
- Name, phone and usual delivery kept once and filled in at the checkout.
- The pages look like the shop and speak each of its languages.
- Buying without an account stays exactly as it is.

**Non-goals now:** favourites, bonuses, several addresses, cancelling by the buyer, sign-in by phone or by a social network,
online payment (next, its own design), waybill numbers.

**Anti-goals:** one buyer seeing another's order; an order lost because of the account; a guest's page made slower.

## Approaches

1. **Pages of the public site, as the cart is: chosen by the owner (2026-12-28).** The shop's look and all its languages; a
   theme may replace each page. The pages and small forms are written by hand, and the sign-in pages have to learn the site's languages.
2. A Hata panel (the security design assumed it). Ready tables and forms, but buyers land in what looks like an admin, and only
   in the admin's languages. Panels stay the right tool for partners and wholesale.

## 1. What Hata needs first (v0.50.0)

| Need | Now | Change |
|---|---|---|
| Anyone may confirm their email | Fortify's two controllers ask `hasVerifiedEmail()`, true for old and admin-made users: no letter goes, and the link does nothing | both ask `hasConfirmedEmail()`. The limits of letters stay. Nobody more is held at the notice page |
| Where a person without a panel lands after signing in | always the account's Profile page | `Hata::homeUsing(Closure)`: an address for a user who may enter no panel; null is the Profile page as today. A page the person was sent from still wins |
| Sign-in pages and their letters in the site's languages | only in the admin's languages | a content language that has `hata::auth` lines serves these pages too, without becoming a language of the admin. Hata ships `ru` beside `en` and `uk` (auth, passwords, validation); a site adds others in `lang/vendor/hata/<code>/` |
| The language of letters | `users.locale` takes admin languages only | a sign-up keeps such a language too; the admin goes on ignoring one it does not have |
| Changing the email outside the Profile page | the rules live in the Livewire page | an action `ChangeOwnEmail` (current password, uniqueness, confirmation again), used by both |

These are useful to any site with open sign-up, so none of it is the shop's.

## 2. Whose order it is

`shop_orders.user_id`: nullable, a foreign key to the site's users, `nullOnDelete`, indexed. With the key the clean-up of
unconfirmed accounts sees the orders and keeps their buyer.

**Written once, when the order is placed,** if the buyer is signed in and `hasVerifiedEmail()`. The server takes it from the
session, never from the request. A repeat with the same key does not change it.

**The buyer sees an order when**
- its `user_id` is theirs; or
- it has no `user_id`, its email is theirs, and `hasConfirmedEmail()` is true.

The second is asked on reading; nothing is written into old orders. Changing the email therefore changes which guest orders are
seen. An order marked as spam and still new is not shown by email: a robot may have named the address.

An order with a phone alone, placed as a guest, is never shown: the phone is not checked. A manager can tell the buyer.

- Emails of orders are stored in lower case from now on, and a migration lowers the old ones, so the search uses an index. Call.
- Who may see orders in the admin (`shop-orders.view`) does not get orders attached: a manager types in orders for
  buyers who phone. Call.
- "Erase the buyer's data" empties `user_id` too, and the order leaves the account.

### The checkout learns who is signed in

`POST /_shop/<language>/orders` has no session today. A new middleware reads the session only when the request carries a
session or "remember me" cookie. A password changed elsewhere ends that session here too. Any failure in it means "a guest": **an
order is never refused because of the account.** The rule "from the site's own pages, JSON only" stays in place of a CSRF token.

## 3. The buyer's own data

A table `shop_customers`: `user_id` (unique, foreign key, cascade), `phone`, `delivery_method`, `delivery` (JSON). The name and
the email are the user's own.

- The first order placed while signed in fills what is still empty. Later orders change nothing: a gift to another city must not become the usual
  address. The buyer changes it on "My details". Call.
- **Filling in:** `GET /_shop/<language>/buyer` gives name, phone, email and delivery. Only a signed-in visitor's page names this
  address to the script, which asks when an order form is opened, on the checkout or in "Buy now". What was already typed is never
  overwritten. A delivery method the shop no longer offers is left out.

## 4. The pages

A public source of its own, as `ShopPages`. `hata-shop.account_bases`: `account`, `kabinet`, `kabinet` (en, uk, ru), and
`account_segments` for "My details". A language left out has no account.

| Address | Page | View, replaced by a theme's |
|---|---|---|
| `/kabinet` | My orders | `shop.account.orders` |
| `/kabinet/1024` | An order | `shop.account.order` |
| `/kabinet/moi-dani` | My details | `shop.account.details` |

A guest is led to the sign-in and back; who still has to confirm the email, to the notice page. Another's order and one that
does not exist give the same 404. The pages are never cached and never indexed.

```
My orders                                My details · Sign out
┌────────────────────────────────────────────────────────────┐
│ ! Confirm vira@example.com to see orders made without       │
│   signing in.                           [Send the letter]   │
└────────────────────────────────────────────────────────────┘
№ 1024   28 Dec 2026   3 items   ₴840   ● Shipped
№ 1011    2 Dec 2026   1 item    ₴280   ● Completed   [Order again]
```

- **My orders:** newest first, 20 a page: number, date, pieces, total, status. Empty: a line and a link to the catalogue.
- **An order:** the status with the dates of its steps; goods with picture, variant, quantity, price and sum, and a link while the
  product is on the site; total; delivery; payment with its instructions while the order is open; the buyer's comment; the shop's phones.
  Never: the manager's note, who changed what, the IP, the spam mark.
- **Order again:** adds the order's variants and quantities to the cart in the browser and opens the cart, which prices them
  today and names what is no longer sold. Without the feature `cart` there is no button.
- **My details:** separate small forms: name, phone and delivery; email (current password); password (current password); deleting the
  account (password). The shop keeps the orders of a deleted account, and the page says so.
- Statuses have words of their own for the buyer in `shop.php` (en, uk, ru), apart from the admin's.

The forms are plain POSTs that work without a script: `/_shop/<language>/account/…`, with the session, CSRF, `auth`, `verified` and
a limit of 10 a minute. The password rules, the count of wrong passwords and the end of other sessions are Hata's.

Two-factor and passkeys stay on Hata's own `/settings`, not linked from here. Call: buyers rarely use them, and a second copy
of those screens is not worth it.

### Ways in

- `Shop::accountUrl()` for the header; null when there is no account. One link for everybody, so a guest's header asks nothing.
- The thank-you page: "Your orders" for a signed-in buyer; "Create an account" for a guest while sign-up is open.
- `Hata::homeUsing()` leads a buyer who signed in at `/login` to their orders.

## 5. In the admin

- A feature `customer-accounts` in the category "Shop", **off at the start**. Its description says what it needs: sign-up open and "New users
  confirm their email" on (Site settings → Access). Off: no pages, no links, orders are not attached. Call.
- An order's card, beside the buyer: "Has an account", a link to the user for who may see users.

## 6. Cost

- A guest's page: no query and no request more. A guest's order: one session read, when there is a cookie.
- My orders: the user, the orders with a sum of pieces, the pages' count. An order: a fixed number of queries for any number of lines.

## 7. What it leaves to the standard theme

The owner wants Hata Shop to come with a standard theme, so well adjustable that a shop needs none of its own (2026-12-28). That is a project
with its own design, and comes right after this one, before card payment (owner, 2026-12-28). For it, the views here get ready data and run no query, their markup carries stable `shop-…` classes, and nothing
in them knows of a theme. The site's theme gets its own three pages and `auth.blade.php` for the sign-in pages in this work.

## 8. Order of work

1. Hata: part 1, with specs, the guide and a release, v0.50.0.
2. hata-shop: `user_id`, whose order it is, the checkout's session, the buyer's data and filling in.
3. hata-shop: the pages, the forms, the feature, "Order again", specs (`docs/specs/account.md`) and `setup.md`.
4. the site: the theme's pages and the sign-in frame, looked at in a browser at desktop and phone width.

One final review after step 4, before merging.

## Must be tested

Another's order by number; an order by email before and after confirming, and after the email was changed; a mixed-case email; a spam order
naming the buyer's email; an order while signed in, with an ended session, with a broken session store; a manager's order;
a repeat with the same key; erasing; deleting the account; the clean-up of unconfirmed accounts with an order; an old user confirming
their email; Russian sign-in with an admin that has no Russian; three databases.

## Open questions

None that stop the work.

## Changes

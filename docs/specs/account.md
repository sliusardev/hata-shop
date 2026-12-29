# The buyer's account

Pages of the public site, as the cart is, not a panel. Feature `customer-accounts`, off at the start; off, there are no pages, no links, no
forms, and no order is tied to anybody. Whose order it is: [orders](orders.md). What fills in the checkout: [cart-checkout](cart-checkout.md).

## Pages

`Support\AccountPages`, a public source of its own (`shop-account`). `ShopPages` and it share `PrivatePages`: one base per language, `no-store`,
`noindex`, never in the sitemap.

| Address | Page | View; a theme's own |
|---|---|---|
| `/account` | orders, newest first, 20 a page | `site.account.orders`; `shop/account/orders` |
| `/account/<number>` | an order | `site.account.order`; `shop/account/order` |
| `/account/details` | the buyer's details | `site.account.details`; `shop/account/details` |

`account_bases` and `account_segments` hold the addresses per content language; a language without a base has no account.

- `lookup()` runs before the session and tells only what the address looks like. `respond()` asks who it is: a guest goes to the
  sign-in and back, who has yet to confirm the email (`hasVerifiedEmail()`) to the notice page, whatever the number.
- An order is looked for among the buyer's own (`Order::ofBuyer()`), so another's and one that does not exist are the same 404.
- An order's steps come from its history. A status the manager took back is not shown.
- Never shown: the manager's note, the IP, the spam mark, who changed the order.
- Pictures and links are the product's now, while it is on the site. Payment instructions are shown while the order is open (of an online
  method, until money comes or is reserved). Where the money stands and "Pay" are shown as on the thank-you page (`orders.md`).
- "Order again" needs the cart and a variant that still exists. The script puts the goods beside what is in the cart and opens it;
  the cart prices them and names what is no longer sold. Over 50 different goods nothing is added and the buyer is told.
- The views make no query. The queries of a page do not depend on how many lines an order has.

## Forms

`Http\Controllers\AccountController`: plain POSTs under `/_shop/<language>/account/`, middleware `web`, `auth`, `verified`, `ShopLanguage`, 10 a
minute together, apart from Hata's limit on the link that confirms the email. They work without a script. Errors go back to the form in a bag of its name.

| Form | Changes | Asks for the password |
|---|---|---|
| `details` | name; phone and usual delivery (`shop_customers`) | no |
| `email` | the email, by Hata's `ChangeOwnEmail`: unconfirmed again, a letter goes | yes |
| `password` | the password; other sessions end | yes |
| `confirm` | sends the letter that confirms the email, within Hata's limits | no |
| `delete` | deletes the account by `DeleteOwnAccount`, so the last super admin stays; the orders stay in the shop | yes |

Wrong passwords are counted by Hata (`CurrentPassword`). A delivery with no field filled in is no usual delivery. Two-factor and
passkeys stay on Hata's `/settings`, not linked from here.

## Ways in

- `Shop::accountUrl()`: one link for everybody, null when there is no account in the page's language.
- `Hata::homeUsing()` is set by the package: who signs in and has no panel lands on their orders, in the language they last saw. A site's
  own call wins.
- The thank-you page: "Your orders" to who is signed in, "Create an account" to a guest while sign-up is open.
- In the admin an order's card says "Has an account", with a link for who may see users.

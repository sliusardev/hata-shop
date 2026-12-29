# The check for robots at checkout

Approved by the owner 2026-12-29. A small change.

## Intent
An order, from the checkout page and from "Buy now", passes the same check for robots (`Hata\Contracts\BotCheck`,
Cloudflare Turnstile) as sign-up and public forms, so that bots cannot flood the shop with orders. Today only the limits
and the `_gotcha` field stand there.

## Approaches
1. **Every order, behind a switch** (picked): simple, the same rule as a public form; Turnstile usually passes without a
   click.
2. Only suspicious orders (after the first few of an address): more state and a second trip for the buyer, little gained.
3. Always on once the site has keys, no switch: a theme without the widget would stop all orders with no way out.

## Design
- A switch in the shop's settings, off by default; it works only when the check is set up. Its hint says that a theme's
  own forms must draw the widget.
- **Hata v0.54.2:** the widget also resets on an event from the page, named for no service (`hata-bot-check-reset`,
  dispatched inside the form). An answer is good for one call, and the shop's script sends without a new page. It also
  loads Cloudflare's script only once a widget is on screen, so a product page with a closed "Buy now" dialog asks
  Cloudflare for nothing.
- **Server** (`OrderController`): after the fields are validated and before the order is stored, once a request. The
  repeat of an order already placed (a lost answer) is not asked again. A refusal is a 422 the form shows, counted on
  "Site security" as a refused sign-up is. Twenty refusals in ten minutes from one address end in 429 without asking
  Cloudflare, so refused requests cannot be made to flood it.
- **Forms:** the widget in the package's order form, which the checkout and "Buy now" share; the script sends
  `_bot_check` and asks for a new answer after every attempt that did not leave the page.
- **Themes:** `docs/setup.md` says what a theme's own form needs. nyam-nyam's two forms get the widget.
- Specs `cart-checkout.md` and `settings.md` change in the same commit.

## Goals / not
No adaptive rules, no other service, no change to `quote` or delivery suggestions, no check of the account's forms.

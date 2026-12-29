# Delivery and payment

Both are registries: `Shop::deliveryMethods()`, `Shop::paymentMethods()`. A site or a package adds a class in a
provider's `boot()`; an entry with the same key replaces the earlier one. `hata-shop.delivery` and `hata-shop.payment`
name those offered, in order; the settings tabs write them. The settings tab keeps the order in which it lists the
methods; another order can be set in the config and survives a save that changes nothing.

## Delivery (`Delivery\DeliveryMethod`)

| Member | For |
|---|---|
| `label()`, `fields()`, `fieldLabel()` | what the buyer sees and fills in; only these fields are stored |
| `rules()` | by default nullable text: the manager settles delivery by phone |
| `summary()` | one line for the card and the letters |
| `suggest()`, `suggests()` | a list while the buyer types |

Built in:

- **Nova Poshta** (`nova-poshta`): city and branch suggestions from the carrier, with or without an API key. Each question
  is cached for a day; when the carrier does not answer it is left alone for 30 seconds and the fields take free text. A
  question it refuses is not repeated for 30 seconds, others are asked; the log gets the codes
  of the refusal once a minute. After 100 refusals in a minute the carrier is left alone for 30 seconds too.
- **Ukrposhta** (`ukrposhta`): city, and postcode or address, typed. No suggestions: its directory needs a token given
  under a contract.

The buyer pays the carrier; the total holds goods only. One method: no choice is shown. None: an order has no delivery.

## Payment (`Payment\PaymentMethod`)

`on-delivery`, `card`, `bank` and a method for each payment gateway (`online-<gateway id>`); all off at first. With the
first three nothing is paid on the site. The words of a method are told at checkout, on the thank-you page and in the
letter; they come from the settings per language, else the package's own.

| Enabled | What happens |
|---|---|
| none | the order has no payment method |
| one | taken without asking |
| several | the buyer must choose |

A method switched off later stays on the orders that have it.

## Paying online (`Payment\OnlineMethod`)

Worked out as the registry is read, from `Payment\Gateways` (the gateways, cached until one is saved or deleted; no
query at boot, none on a catalogue page). The shop names no service: the money goes through Hata's
payments (`hata/docs/specs/payments.md`).

- **Name:** the owner's per language, else "Pay online (<service>)". **When:** at checkout (the start), **hold at
  checkout** (the sum is reserved and taken on confirmation) or after the order is confirmed, a setting of the method.
  The hold is offered, with the days the service keeps it, only where the service is a `HoldsPayments`; a saved one whose
  gateway can no longer hold counts as "at checkout".
- **Offered** while ticked, the gateway on, its service installed and taking the shop's currency, the feature `payments`
  on and, in production, the gateway not in test mode. A method whose gateway is gone reads "Online payment".
- **The order** is `Payable`; it keeps when it was to be paid (`payment_moment`), fixed as the method is chosen.
  Whether it is paid is read from its payments, never stored.

`Payment\OrderPayments` is the one place that says what an order owes (the first that fits, of the payments in its
currency that are real money):

| State | When |
|---|---|
| `needs_check` | a flagged payment |
| `refunded`, `partly_refunded` | money was given back and less than the total is left; it is never asked for again |
| `overpaid`, `paid` | taken less refunds is over the total, or equals it |
| `held` | money is reserved, and with what was taken it covers the total |
| `partly_paid` | something was taken or reserved, and more is owed |
| `awaiting` | an online method, nothing taken |

What is owed is the total less what was taken and what is reserved. A payment is a hold (`OrderPayments::mode()`) only
for a new order paid that way with nothing taken or reserved yet; any later one is taken at once. An open payment of
another mode than that is cancelled with the other stale ones.

## A method's own settings

`settings()` returns form fields by short names. They show in the method's card while it is on; a password field is stored
encrypted; `$this->setting('name')` reads it (`delivery_options.<key>.<name>` or `payment_options.…` in the config).
No field may be `required()`: the form holds it while the method is off. Example in [setup.md](../setup.md).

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

`on-delivery`, `card`, `bank`; all off at first. Nothing is paid on the site: the method is noted with the order and its
words are told at checkout, on the thank-you page and in the letter. Words come from the settings per language, else the
package's own.

| Enabled | What happens |
|---|---|
| none | the order has no payment method |
| one | taken without asking |
| several | the buyer must choose |

A method switched off later stays on the orders that have it. Online payment is not built: it will need a method that
starts a payment and takes the carrier's callback.

## A method's own settings

`settings()` returns form fields by short names. They show in the method's card while it is on; a password field is stored
encrypted; `$this->setting('name')` reads it (`delivery_options.<key>.<name>` or `payment_options.…` in the config).
No field may be `required()`: the form holds it while the method is off. Example in [setup.md](../setup.md).

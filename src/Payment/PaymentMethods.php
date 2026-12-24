<?php

namespace HataShop\Payment;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;

/**
 * The payment methods the site knows (`Shop::paymentMethods()`): the package's own and what a site or a module adds.
 * A singleton.
 *
 * @extends Registry<PaymentMethod>
 */
final class PaymentMethods extends Registry
{
    public function __construct()
    {
        $this->add(new CashOnDelivery);
        $this->add(new CardTransfer);
        $this->add(new BankTransfer);
    }

    public function name(): string
    {
        return 'payment method';
    }

    public function describe(Entry $entry): string
    {
        return $entry->label('en');
    }

    /**
     * The methods a buyer is offered, in the order `hata-shop.payment` names them.
     *
     * @return list<PaymentMethod>
     */
    public function enabled(): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $key): ?PaymentMethod => is_string($key) ? $this->find($key) : null,
            array_values(array_unique((array) config('hata-shop.payment', []))),
        )));
    }

    /**
     * A method's name for an order that keeps its key; the key itself once the method is gone.
     */
    public function labelOf(string $key, ?string $locale = null): string
    {
        return $this->find($key)?->label($locale) ?? $key;
    }
}

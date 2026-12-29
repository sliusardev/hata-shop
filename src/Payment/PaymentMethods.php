<?php

namespace HataShop\Payment;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Settings\SiteSettings;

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

    /**
     * A method's settings are known from the moment it is added.
     */
    public function add(Entry $entry): static
    {
        $this->define($entry);

        return parent::add($entry);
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
        ), fn (?PaymentMethod $method): bool => $method?->isOffered() === true));
    }

    /**
     * A method's name for an order that keeps its key; the key itself once the method is gone.
     */
    public function labelOf(string $key, ?string $locale = null): string
    {
        return $this->find($key)?->label($locale)
            ?? (OnlineMethod::is($key) ? (string) __('hata-shop::shop.payment.online.gone', [], $locale) : $key);
    }

    /**
     * A method for each of the site's payment gateways, which are read only when the methods are first asked for.
     */
    protected function extraEntries(): iterable
    {
        foreach (Gateways::all() as $gateway) {
            $method = new OnlineMethod($gateway);
            $settings = app(SiteSettings::class);

            if (! $settings->isDefined("shop_payment_{$method->key}")) {
                $this->define($method);
                $settings->define("shop_payment_{$method->key}_name", "hata-shop.payment_names.{$method->key}", 'array');
            }

            yield $method;
        }
    }

    private function define(PaymentMethod $method): void
    {
        $settings = app(SiteSettings::class);
        $method->defineSettings($settings);
        $settings->define("shop_payment_{$method->key}", "hata-shop.payment_instructions.{$method->key}", 'array');
    }
}

<?php

namespace HataShop\Delivery;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Settings\SiteSettings;

/**
 * The delivery methods the site knows (`Shop::deliveryMethods()`): the package's own and what a site or a module adds.
 * A singleton.
 *
 * @extends Registry<DeliveryMethod>
 */
final class DeliveryMethods extends Registry
{
    public function __construct()
    {
        $this->add(new NovaPoshta);
        $this->add(new Ukrposhta);
    }

    /**
     * A method's settings are known from the moment it is added.
     */
    public function add(Entry $entry): static
    {
        $settings = app(SiteSettings::class);
        $entry->defineSettings($settings);

        return parent::add($entry);
    }

    public function name(): string
    {
        return 'delivery method';
    }

    public function describe(Entry $entry): string
    {
        return $entry->label('en');
    }

    /**
     * The methods a buyer is offered, in the order `hata-shop.delivery` names them.
     *
     * @return list<DeliveryMethod>
     */
    public function enabled(): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $key): ?DeliveryMethod => is_string($key) ? $this->find($key) : null,
            array_values(array_unique((array) config('hata-shop.delivery', []))),
        )));
    }
}

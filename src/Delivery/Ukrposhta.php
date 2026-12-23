<?php

namespace HataShop\Delivery;

/**
 * Ukrposhta: a city, and a postcode or an address.
 */
final class Ukrposhta extends DeliveryMethod
{
    public function __construct()
    {
        parent::__construct('ukrposhta', 20);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.delivery.ukrposhta.label', [], $locale);
    }

    public function fields(): array
    {
        return ['city', 'address'];
    }

    public function fieldLabel(string $field, ?string $locale = null): string
    {
        return (string) __("hata-shop::shop.delivery.ukrposhta.{$field}", [], $locale);
    }
}

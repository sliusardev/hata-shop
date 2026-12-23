<?php

namespace HataShop\Delivery;

/**
 * Nova Poshta: a city and a branch, a parcel locker or an address.
 */
final class NovaPoshta extends DeliveryMethod
{
    public function __construct()
    {
        parent::__construct('nova-poshta', 10);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.delivery.nova_poshta.label', [], $locale);
    }

    public function fields(): array
    {
        return ['city', 'branch'];
    }

    public function fieldLabel(string $field, ?string $locale = null): string
    {
        return (string) __("hata-shop::shop.delivery.nova_poshta.{$field}", [], $locale);
    }
}

<?php

use HataShop\Delivery\DeliveryMethod;
use HataShop\Shop;

it('offers the methods of the config in its order', function () {
    $keys = fn (): array => array_map(fn (DeliveryMethod $method): string => $method->key, Shop::deliveryMethods()->enabled());

    expect($keys())->toBe(['nova-poshta', 'ukrposhta']);

    config(['hata-shop.delivery' => ['ukrposhta', 'pigeon', 'nova-poshta', 'ukrposhta']]);
    expect($keys())->toBe(['ukrposhta', 'nova-poshta']);
});

it('takes a site\'s own method', function () {
    Shop::deliveryMethods()->add(new class('courier') extends DeliveryMethod
    {
        public function label(?string $locale = null): string
        {
            return 'Courier';
        }

        public function fields(): array
        {
            return ['street'];
        }

        public function fieldLabel(string $field, ?string $locale = null): string
        {
            return 'Street';
        }
    });
    config(['hata-shop.delivery' => ['courier']]);

    expect(Shop::deliveryMethods()->enabled()[0]->summary(['street' => 'Main 1']))->toBe('Courier: Main 1');
});

it('writes a delivery in one line', function () {
    $method = Shop::deliveryMethods()->find('nova-poshta');

    expect($method->summary(['branch' => 'No. 5', 'city' => 'Kyiv'], 'en'))->toBe('Nova Poshta: Kyiv, No. 5')
        ->and($method->summary([], 'uk'))->toBe('Нова пошта');
});

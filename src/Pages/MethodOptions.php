<?php

namespace HataShop\Pages;

use HataShop\Delivery\DeliveryMethod;
use HataShop\Payment\PaymentMethod;

/**
 * The list of methods a settings tab ticks.
 */
final class MethodOptions
{
    /**
     * @param  list<DeliveryMethod|PaymentMethod>  $methods
     * @return array<string, string>
     */
    public static function of(array $methods): array
    {
        $options = [];

        foreach ($methods as $method) {
            $options[$method->key] = $method->label();
        }

        return $options;
    }

    /**
     * The ticked methods as the page lists them: the browser sends them in the order they were ticked, and the first one
     * is preselected for the buyer. A key no method answers to would refuse every save.
     *
     * @param  array<string, mixed>  $data
     * @param  list<DeliveryMethod|PaymentMethod>  $methods
     * @return array<string, mixed>
     */
    public static function inOrder(array $data, string $field, array $methods): array
    {
        $data[$field] = array_values(array_intersect(array_column($methods, 'key'), (array) ($data[$field] ?? [])));

        return $data;
    }
}

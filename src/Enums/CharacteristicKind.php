<?php

namespace HataShop\Enums;

/**
 * What a characteristic's value is.
 */
enum CharacteristicKind: string
{
    case Choice = 'choice';
    case Number = 'number';
    case Flag = 'flag';

    /**
     * @return array<string, string> translation keys
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $kind) {
            $options[$kind->value] = "hata-shop::resources.shop-characteristics.kinds.{$kind->value}";
        }

        return $options;
    }
}

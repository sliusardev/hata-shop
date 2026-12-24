<?php

namespace HataShop\Pages;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Section;
use HataShop\Shop;

/**
 * Which delivery methods are offered, and what each of them asks for.
 */
class ShopDeliverySettingsPage extends ShopSettingsPage
{
    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.delivery');
    }

    public function navigationIcon(): string
    {
        return 'truck';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function form(): array
    {
        $methods = Shop::deliveryMethods()->all();
        $cards = [];

        foreach ($methods as $method) {
            if ($method->settings() !== []) {
                $cards[] = Section::make($method->label())->schema($method->settingFields())
                    ->visibleJs("(\$get('shop_delivery') || []).includes('{$method->key}')");
            }
        }

        return [
            Section::make('hata-shop::panel.settings.delivery_methods')->schema([
                CheckboxList::make('shop_delivery')
                    ->label('hata-shop::panel.settings.offered')
                    ->options(MethodOptions::of($methods)),
            ]),
            ...$cards,
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MethodOptions::inOrder($data, 'shop_delivery', Shop::deliveryMethods()->all());
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MethodOptions::inOrder($data, 'shop_delivery', Shop::deliveryMethods()->all());
    }
}

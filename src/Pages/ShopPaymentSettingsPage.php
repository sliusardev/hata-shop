<?php

namespace HataShop\Pages;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use HataShop\Shop;

/**
 * Which payment methods are offered, what the buyer is told of each and what each asks for.
 */
class ShopPaymentSettingsPage extends ShopSettingsPage
{
    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.payment');
    }

    public function navigationIcon(): string
    {
        return 'banknotes';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function form(): array
    {
        $methods = Shop::paymentMethods()->all();
        $cards = [];

        foreach ($methods as $method) {
            $cards[] = Section::make($method->label())->schema([
                Textarea::make("shop_payment_{$method->key}")
                    ->label('hata-shop::panel.settings.instructions')
                    ->helperText('hata-shop::panel.settings.instructions_help')
                    ->translatable()
                    ->rules(['max:1000']),
                ...$method->settingFields(),
            ])->visibleJs("(\$get('shop_payment') || []).includes('{$method->key}')");
        }

        return [
            Section::make('hata-shop::panel.settings.payment_methods')->schema([
                CheckboxList::make('shop_payment')
                    ->label('hata-shop::panel.settings.offered')
                    ->helperText('hata-shop::panel.settings.payment_methods_help')
                    ->options(MethodOptions::of($methods)),
            ]),
            ...$cards,
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MethodOptions::inOrder($data, 'shop_payment', Shop::paymentMethods()->all());
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MethodOptions::inOrder($data, 'shop_payment', Shop::paymentMethods()->all());
    }
}

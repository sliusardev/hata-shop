<?php

namespace HataShop\Pages;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use HataShop\Payment\OnlineMethod;
use HataShop\Shop;
use Illuminate\Support\HtmlString;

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
                ...$method instanceof OnlineMethod ? [
                    TextInput::make("shop_payment_{$method->key}_name")
                        ->label('hata-shop::panel.settings.method_name')
                        ->helperText('hata-shop::panel.settings.method_name_help')
                        ->translatable()
                        ->rules(['max:100']),
                ] : [],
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
                ...array_any($methods, fn (object $method): bool => $method instanceof OnlineMethod) ? [] : [
                    Placeholder::make('shop_online')->content(fn (): HtmlString => new HtmlString(sprintf(
                        '<a class="underline" href="%s">%s</a>',
                        e(route('admin.payment-gateways.index')),
                        e(__('hata-shop::panel.settings.add_gateway')),
                    ))),
                ],
            ]),
            ...$cards,
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (Shop::paymentMethods()->all() as $method) {
            if ($method instanceof OnlineMethod) {
                $data["shop_payment_{$method->key}_when"] = $method->when()->value;
            }
        }

        return MethodOptions::inOrder($data, 'shop_payment', Shop::paymentMethods()->all());
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MethodOptions::inOrder($data, 'shop_payment', Shop::paymentMethods()->all());
    }
}

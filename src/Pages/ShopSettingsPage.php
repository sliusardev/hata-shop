<?php

namespace HataShop\Pages;

use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Pages\SettingsPage;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Payment\PaymentMethod;
use HataShop\Shop;

/**
 * The shop's tab of Site settings: how orders are delivered and paid, and the phones a buyer may call.
 */
class ShopSettingsPage extends SettingsPage
{
    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.title');
    }

    public function navigationIcon(): string
    {
        return 'shopping-bag';
    }

    public function navigationSort(): int
    {
        return 80;
    }

    public function permission(): ?string
    {
        return 'shop-settings.edit';
    }

    public function form(): array
    {
        $delivery = Shop::deliveryMethods()->all();
        $payment = Shop::paymentMethods()->all();

        return [
            Section::make('hata-shop::panel.settings.delivery')->schema([
                CheckboxList::make('shop_delivery')
                    ->label('hata-shop::panel.settings.delivery_methods')
                    ->options(self::options($delivery)),
                TextInput::make('shop_nova_poshta_key')
                    ->label('hata-shop::panel.settings.nova_poshta_key')
                    ->helperText('hata-shop::panel.settings.nova_poshta_key_help')
                    ->password(),
            ]),
            Section::make('hata-shop::panel.settings.payment')->schema([
                CheckboxList::make('shop_payment')
                    ->label('hata-shop::panel.settings.payment_methods')
                    ->helperText('hata-shop::panel.settings.payment_methods_help')
                    ->options(self::options($payment)),
                ...array_map(fn (PaymentMethod $method): Textarea => Textarea::make("shop_payment_{$method->key}")
                    ->label(__('hata-shop::panel.settings.instructions', ['method' => $method->label()]))
                    ->helperText('hata-shop::panel.settings.instructions_help')
                    ->translatable()
                    ->rules(['max:1000'])
                    ->visibleJs("(\$get('shop_payment') || []).includes('{$method->key}')"), $payment),
            ]),
            // a site that gives its phones in code enters them once, where its code reads them
            ...(Shop::phonesInCode() ? [] : [
                Section::make('hata-shop::panel.settings.contacts')->schema([
                    Textarea::make('shop_phones')
                        ->label('hata-shop::panel.settings.phones')
                        ->helperText('hata-shop::panel.settings.phones_help')
                        ->rules(['max:500']),
                ]),
            ]),
        ];
    }

    /**
     * A key the config names and no method answers to would refuse every save.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return self::inOrder($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return self::inOrder($data);
    }

    /**
     * The known methods of both lists as the page lists them: the browser sends them in the order they were ticked, and
     * the first one is preselected for the buyer.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function inOrder(array $data): array
    {
        foreach (['shop_delivery' => Shop::deliveryMethods(), 'shop_payment' => Shop::paymentMethods()] as $field => $methods) {
            $data[$field] = array_values(array_intersect(array_column($methods->all(), 'key'), (array) ($data[$field] ?? [])));
        }

        return $data;
    }

    /**
     * @param  list<DeliveryMethod|PaymentMethod>  $methods
     * @return array<string, string>
     */
    private static function options(array $methods): array
    {
        $options = [];

        foreach ($methods as $method) {
            $options[$method->key] = $method->label();
        }

        return $options;
    }
}

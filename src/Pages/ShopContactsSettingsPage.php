<?php

namespace HataShop\Pages;

use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Textarea;
use HataShop\Shop;

/**
 * The phones a buyer may call. A site that gives them in code enters them once, where its code reads them: the tab only
 * shows them.
 */
class ShopContactsSettingsPage extends ShopSettingsPage
{
    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.contacts');
    }

    public function navigationIcon(): string
    {
        return 'phone';
    }

    public function navigationSort(): int
    {
        return 30;
    }

    public function form(): array
    {
        return [
            Section::make('hata-shop::panel.settings.contacts')->schema([
                Shop::phonesInCode()
                    ? Placeholder::make('phones_in_code')
                        ->label('hata-shop::panel.settings.phones')
                        ->content(implode(', ', Shop::phones()))
                        ->helperText('hata-shop::panel.settings.phones_in_code')
                    : Textarea::make('shop_phones')
                        ->label('hata-shop::panel.settings.phones')
                        ->helperText('hata-shop::panel.settings.phones_help')
                        ->rules(['max:500']),
            ]),
        ];
    }
}

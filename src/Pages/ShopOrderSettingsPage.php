<?php

namespace HataShop\Pages;

use Hata\Contracts\BotCheck;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Toggle;

/**
 * How orders are taken.
 */
class ShopOrderSettingsPage extends ShopSettingsPage
{
    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.orders');
    }

    public function navigationIcon(): string
    {
        return 'shopping-bag';
    }

    public function navigationSort(): int
    {
        return 25;
    }

    public function form(): array
    {
        return [
            Section::make('hata-shop::panel.settings.orders')->schema([
                Toggle::make('shop_bot_check')
                    ->label('hata-shop::panel.settings.bot_check')
                    ->helperText(app(BotCheck::class)->isActive() ? 'hata-shop::panel.settings.bot_check_help' : 'hata-shop::panel.settings.bot_check_off'),
            ]),
        ];
    }
}

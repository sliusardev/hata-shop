<?php

namespace HataShop\Pages;

use Closure;
use Hata\Blocks\MenuLink;
use Hata\Contracts\BotCheck;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Livewire\Admin\Settings\Concerns\KeepsTextsPerLanguage;

/**
 * How orders are taken.
 */
class ShopOrderSettingsPage extends ShopSettingsPage
{
    use KeepsTextsPerLanguage;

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
                TextInput::make('shop_terms_link')->label('hata-shop::panel.settings.terms_link')
                    ->helperText('hata-shop::panel.settings.terms_help')->translatable()->rules([$this->linkRule()]),
                TextInput::make('shop_privacy_link')->label('hata-shop::panel.settings.privacy_link')
                    ->translatable()->rules([$this->linkRule()]),
                Toggle::make('shop_terms_tick')->label('hata-shop::panel.settings.terms_tick')
                    ->helperText('hata-shop::panel.settings.terms_tick_help'),
            ]),
        ];
    }

    protected function persist(array $changed): void
    {
        foreach (['shop_terms_link' => 'terms', 'shop_privacy_link' => 'privacy'] as $key => $name) {
            if (array_key_exists($key, $changed)) {
                $changed[$key] = $this->perLanguage("hata-shop.terms.{$name}", $changed[$key]);
            }
        }

        parent::persist($changed);
    }

    private function linkRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! MenuLink::isAllowedUrl($value)) {
                $fail('hata-shop::panel.settings.link_invalid')->translate();
            }
        };
    }
}

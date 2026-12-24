<?php

namespace HataShop\Pages;

use Hata\Pages\Cluster;
use Hata\Pages\SubNavigationPosition;

/**
 * "Settings" in the shop's menu: a column of tabs, each a settings page. A module adds a tab with a page that extends
 * `ShopSettingsPage`.
 */
final class ShopSettingsCluster extends Cluster
{
    public function key(): string
    {
        return 'shop-settings';
    }

    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.title');
    }

    public function navigationIcon(): string
    {
        return 'cog-6-tooth';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 90;
    }

    public function subNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Start;
    }
}

<?php

namespace HataShop\Pages;

use Hata\Pages\SettingsPage;
use Illuminate\Support\Str;

/**
 * A tab of the shop's settings. A module extends it and lists the page in its panel; the fields are named by site
 * settings it has defined (`SiteSettings::define()`), as on any settings page.
 */
abstract class ShopSettingsPage extends SettingsPage
{
    public function cluster(): ?string
    {
        return ShopSettingsCluster::class;
    }

    public function permission(): ?string
    {
        return 'shop-settings.edit';
    }

    /**
     * `ShopPaymentSettingsPage` is at `…/shop-settings/payment`.
     */
    public function slug(): string
    {
        return Str::replaceStart('shop-', '', parent::slug());
    }
}

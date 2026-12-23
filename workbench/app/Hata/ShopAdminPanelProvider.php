<?php

namespace App\Hata;

use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;
use HataShop\ShopPlugin;

/**
 * The host's admin with the shop connected, as a site writes it.
 */
class ShopAdminPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugins([ShopPlugin::make()]);
    }
}

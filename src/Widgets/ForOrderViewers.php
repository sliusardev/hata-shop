<?php

namespace HataShop\Widgets;

use Hata\Resources\Resources;

/**
 * A widget about orders, for those who may see them.
 */
trait ForOrderViewers
{
    public static function canView(): bool
    {
        return auth()->user()?->can('shop-orders.view') === true;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected static function ordersUrl(array $parameters = [], string $page = 'index'): ?string
    {
        return app(Resources::class)->find('shop-orders')?->getUrl($page, $parameters);
    }
}

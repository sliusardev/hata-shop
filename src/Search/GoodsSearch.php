<?php

namespace HataShop\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * How words find goods. The package's own asks the database (`DatabaseSearch`); a site with a very large catalogue binds
 * another in a provider: `$this->app->bind(GoodsSearch::class, …)`. Filters, orders and pages stay the same.
 */
interface GoodsSearch
{
    /**
     * Keeps the goods the text finds. The query gives public goods of the page's language.
     *
     * @param  Builder<Model>  $goods
     */
    public function narrow(Builder $goods, string $text): void;

    /**
     * Puts the best first; the shop's own order follows. Not called when the buyer chose an order.
     *
     * @param  Builder<Model>  $goods
     */
    public function order(Builder $goods, string $text): void;
}

<?php

namespace HataShop\Support;

use Closure;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceImages;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The goods shown beside others. Only public goods of the page's language with something in stock, with their variants and
 * pictures loaded.
 */
final class Recommendations
{
    /** Days of orders the best sellers are counted over. */
    private const int DAYS = 90;

    /** How many best sellers are kept: more than a block shows, since some may not be shown. */
    private const int KEPT = 50;

    public const string CACHE = 'hata-shop:bestsellers';

    public function __construct(private readonly Resources $resources, private readonly CategoryTree $tree) {}

    /**
     * The goods picked in the product, in the order of the pick; with none of them to show, those of its category and
     * below, in the shop's order.
     *
     * @return Collection<int, Product>
     */
    public function related(Product $product, int $limit): Collection
    {
        $others = fn (Builder $goods): Builder => $goods->where('translation_group', '!=', $product->translation_group);
        $picked = array_values(array_filter((array) $product->related, is_string(...)));

        if ($picked !== []) {
            $found = $this->inOrder($this->goods(fn (Builder $goods) => $others($goods)->whereIn('translation_group', $picked)), $picked, $limit);

            if ($found->isNotEmpty()) {
                return $this->pictured($found);
            }
        }

        $category = $product->category_id === null ? null : Category::query()->find($product->category_id);

        return $category === null ? new Collection : $this->pictured($this->goods(
            fn (Builder $goods) => $others($goods)->whereIn('category_id', $this->tree->subtreeIds($category))->orderBy('position')->orderBy('id')->limit($limit),
        ));
    }

    /**
     * The goods marked as best sellers, then the most ordered of the last days.
     *
     * @return Collection<int, Product>
     */
    public function popular(int $limit): Collection
    {
        $found = $this->goods(fn (Builder $goods) => $goods->where('is_featured', true)->orderBy('position')->orderBy('id')->limit($limit));
        $ordered = $found->count() < $limit ? array_values(array_diff($this->ordered(), $found->pluck('translation_group')->all())) : [];

        if ($ordered !== []) {
            // which of them can be shown is asked first, so only those shown are read
            $shown = $this->query()?->whereIn('translation_group', $ordered)->pluck('translation_group')->all() ?? [];
            $chosen = array_slice(array_values(array_intersect($ordered, $shown)), 0, $limit - $found->count());

            if ($chosen !== []) {
                $found = $found->concat($this->inOrder($this->goods(fn (Builder $goods) => $goods->whereIn('translation_group', $chosen)), $chosen, count($chosen)));
            }
        }

        return $this->pictured($found);
    }

    /**
     * The groups of the goods by how many were ordered, the most first. Kept for an hour.
     *
     * @return list<string>
     */
    private function ordered(): array
    {
        return Cache::remember(self::CACHE, now()->addHour(), fn (): array => array_values(DB::table('shop_order_items')
            ->join('shop_orders', 'shop_orders.id', '=', 'shop_order_items.order_id')
            ->join('shop_variants', 'shop_variants.id', '=', 'shop_order_items.variant_id')
            ->where('shop_orders.created_at', '>=', now()->subDays(self::DAYS))
            ->where('shop_orders.status', '!=', OrderStatus::Cancelled->value)
            ->where('shop_orders.is_suspect', false)
            ->groupBy('shop_variants.product_group')
            ->orderByRaw('sum(shop_order_items.quantity) desc')
            ->orderBy('shop_variants.product_group')
            ->limit(self::KEPT)
            ->pluck('shop_variants.product_group')
            ->all()));
    }

    /**
     * @param  Closure(Builder<Model>): mixed  $narrow
     * @return Collection<int, Product>
     */
    private function goods(Closure $narrow): Collection
    {
        $query = $this->query()?->with('variants');

        if ($query === null) {
            return new Collection;
        }

        $narrow($query);

        /** @var Collection<int, Product> */
        return $query->get();
    }

    /**
     * What may be shown: public, of the page's language, with something in stock.
     *
     * @return Builder<Model>|null
     */
    private function query(): ?Builder
    {
        return $this->resources->byClass(Shop::resource('products'))?->getPublicEloquentQuery()
            ->where('locale', app(ContentLocales::class)->current()->code)
            ->whereNotNull('path')
            ->whereHas('variants', fn (Builder $variants) => $variants->where('is_active', true)->where('in_stock', true));
    }

    /**
     * @param  Collection<int, Product>  $goods
     * @param  list<string>  $groups
     * @return Collection<int, Product>
     */
    private function inOrder(Collection $goods, array $groups, int $limit): Collection
    {
        $places = array_flip($groups);

        return $goods->sortBy(fn (Product $product): int => $places[$product->translation_group] ?? count($places))->take($limit)->values();
    }

    /**
     * @param  Collection<int, Product>  $goods
     * @return Collection<int, Product>
     */
    private function pictured(Collection $goods): Collection
    {
        $resource = $this->resources->byClass(Shop::resource('products'));

        if ($resource !== null) {
            app(ResourceImages::class)->load([[$resource, $goods]]);
        }

        return $goods;
    }
}

<?php

namespace HataShop\Filters;

use HataShop\Models\Category;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;

/**
 * The categories right below the page's own, or the top ones where the list belongs to no category. Each stands for
 * everything below it too, as its own page does.
 */
class CategoryFilter extends ListFilter
{
    /**
     * @param  mixed  $value  list<string>
     */
    public function narrow(Builder $query, mixed $value): void
    {
        $ids = [];

        foreach ((array) $value as $id) {
            $ids = [...$ids, ...Shop::catalogue()->branchIds((int) $id)];
        }

        $query->whereIn($query->qualifyColumn('category_id'), $ids);
    }

    protected function tally(GoodsFilter $goods, bool $narrowed): array
    {
        $categories = $this->categories($goods);

        if ($categories === []) {
            return [];
        }

        $counts = $goods->remember('categories', $this, $narrowed, function () use ($goods, $narrowed): array {
            $products = $goods->products($this, $narrowed);
            $column = $products->qualifyColumn('category_id');

            return $products->reorder()->toBase()->select("{$column} as value")->selectRaw('count(*) as goods')->groupBy($column)->pluck('goods', 'value')->all();
        });
        $tally = [];

        foreach ($categories as $category) {
            $count = 0;

            foreach (Shop::catalogue()->branchIds($category->id) as $id) {
                $count += (int) ($counts[$id] ?? 0);
            }

            if ($count > 0) {
                $tally[$category->id] = $count;
            }
        }

        return $tally;
    }

    protected function names(array $values, GoodsFilter $goods): array
    {
        $names = [];

        foreach ($this->categories($goods) as $category) {
            if (in_array((string) $category->id, $values, true)) {
                $names[$category->id] = $category->title;
            }
        }

        return $names;
    }

    /**
     * @return list<Category>
     */
    private function categories(GoodsFilter $goods): array
    {
        // the page has asked for them already, so a category with nothing below it does not read the whole tree
        $categories = $goods->category === null
            ? Shop::catalogue()->top()
            : resource_records(app(Shop::resource('categories'))->key(), under: $goods->category);

        return array_values(array_filter($categories->all(), fn (mixed $category): bool => $category instanceof Category));
    }
}

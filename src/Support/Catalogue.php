<?php

namespace HataShop\Support;

use Hata\Resources\Resources;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Resources\ProductResource;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Collection;

/**
 * The public categories of the page's language as a tree, each with the number of products a visitor finds in it, for a
 * theme's menus, cards and chips. Three queries for the whole page (the categories, their images, the counts), none
 * for what a page does not ask. One per request (`Shop::catalogue()`).
 */
final class Catalogue
{
    /**
     * @var array<int, Collection<int, Category>>|null by the parent's id, 0 for the top ones
     */
    private ?array $branches = null;

    /**
     * @var array<int, int>|null by the category's id, its own products only
     */
    private ?array $products = null;

    /**
     * @return Collection<int, Category>
     */
    public function top(): Collection
    {
        return $this->under(0);
    }

    /**
     * The categories right below one, in the order the shop gave them, their `publicImage` loaded.
     *
     * @return Collection<int, Category>
     */
    public function below(Category $category): Collection
    {
        return $this->under($category->id);
    }

    /**
     * How many public products the category's page lists: its own and those of every public category below it.
     */
    public function count(Category $category): int
    {
        $this->products ??= $this->countProducts();
        $count = 0;

        foreach ($this->branchIds($category->id) as $id) {
            $count += $this->products[$id] ?? 0;
        }

        return $count;
    }

    /**
     * The category's key and those of every public one below it.
     *
     * @return list<int>
     */
    public function branchIds(int $category): array
    {
        $seen = [];
        $next = [$category];

        // each category once, so a loop in the table (two parents changed at the same moment) ends
        while (($id = array_pop($next)) !== null) {
            if (! isset($seen[$id])) {
                $seen[$id] = true;

                foreach ($this->under($id) as $child) {
                    $next[] = $child->id;
                }
            }
        }

        return array_keys($seen);
    }

    /**
     * @return Collection<int, Category>
     */
    private function under(int $parent): Collection
    {
        if ($this->branches === null) {
            $this->branches = [];

            foreach (resource_records(app(Shop::resource('categories'))->key()) as $category) {
                if ($category instanceof Category) {
                    ($this->branches[$category->parent_id ?? 0] ??= new Collection)->add($category);
                }
            }
        }

        return $this->branches[$parent] ?? new Collection;
    }

    /**
     * @return array<int, int>
     */
    private function countProducts(): array
    {
        $products = app(Resources::class)->byClass(Shop::resource('products'));

        if (! $products instanceof ProductResource) {
            return [];
        }

        $table = (new Product)->getTable();

        return $products->getPublicGoodsQuery()
            ->where("{$table}.locale", content_language()->code)
            ->whereNotNull("{$table}.path")
            ->reorder()
            ->toBase()
            ->select(["{$table}.category_id"])
            ->selectRaw('count(*) as products')
            ->groupBy("{$table}.category_id")
            ->pluck('products', 'category_id')
            ->map(intval(...))
            ->all();
    }
}

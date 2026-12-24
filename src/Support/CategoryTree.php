<?php

namespace HataShop\Support;

use HataShop\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The categories below and above a category, each in one recursive query. The recursion is joined by `union`, which
 * drops a row it has already seen, so a loop in the table (two parents changed at the same moment) ends.
 */
final class CategoryTree
{
    /**
     * The keys of the category and of every public one below it, as a subquery for `whereIn()`. What sits in a category
     * that is not public is left out, however public it is itself.
     */
    public function subtreeIds(Category $category): QueryBuilder
    {
        return $this->below($category, Category::query()->public());
    }

    /**
     * The same with drafts and the trash: where the category may not be moved.
     */
    public function branchIds(Category $category): QueryBuilder
    {
        return $this->below($category, Category::withTrashed());
    }

    /**
     * The public categories above the category, the top one first. No query for a top category.
     *
     * @return Collection<int, Category>
     */
    public function parents(Category $category): Collection
    {
        if ($category->parent_id === null) {
            return new Collection;
        }

        $table = $category->getTable();
        $above = $this->recursive(
            Category::withTrashed()->whereKey($category->parent_id)->select("{$table}.id", "{$table}.parent_id"),
            Category::withTrashed()->join('shop_tree', 'shop_tree.parent_id', '=', "{$table}.id")->select("{$table}.id", "{$table}.parent_id"),
        );
        $found = Category::withTrashed()->whereIn('id', $above)->get()->keyBy('id');
        $parents = [];
        $next = $category->parent_id;

        // each is taken out as it is met, so a loop ends here too
        while ($next !== null && $next !== $category->id && ($parent = $found->pull($next)) !== null) {
            if ($parent->isPublic()) {
                array_unshift($parents, $parent);
            }

            $next = $parent->parent_id;
        }

        return new Collection($parents);
    }

    /**
     * @param  Builder<Category>  $children  the categories the recursion may step into
     */
    private function below(Category $category, Builder $children): QueryBuilder
    {
        $table = $category->getTable();

        return $this->recursive(
            Category::withTrashed()->whereKey($category->id)->select("{$table}.id"),
            $children->join('shop_tree', 'shop_tree.id', '=', "{$table}.parent_id")->select("{$table}.id"),
        );
    }

    /**
     * The `id`s of `with recursive shop_tree as (<first> union <step>)`; both select the same columns.
     *
     * @param  Builder<Category>  $first
     * @param  Builder<Category>  $step
     */
    private function recursive(Builder $first, Builder $step): QueryBuilder
    {
        $connection = $first->getModel()->getConnection();
        $tree = $connection->getQueryGrammar()->wrapTable('shop_tree');

        return $connection->query()
            ->fromSub("with recursive {$tree} as ({$first->toSql()} union {$step->toSql()}) select * from {$tree}", 'shop_branch')
            ->addBinding([...$first->getBindings(), ...$step->getBindings()], 'from')
            ->select('id');
    }
}

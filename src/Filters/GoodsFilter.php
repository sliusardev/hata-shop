<?php

namespace HataShop\Filters;

use Closure;
use Hata\Resources\Resources;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Characteristics\Characteristics;
use HataShop\Enums\CharacteristicKind;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Resources\ProductResource;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * What a buyer asks a list of goods for, read from the address: the filters with their values and the order. Values of one
 * filter are "or", filters among themselves are "and", and what is asked of a variant is met by one variant together: "20
 * packs" and "up to 500" do not find a product whose box of 20 costs 900.
 *
 * What makes no sense in the address is left out. Every query it makes is made once.
 */
final class GoodsFilter
{
    /**
     * The orders there are, as they are listed.
     */
    public const array SORTS = ['default', 'cheap', 'dear', 'name', 'new'];

    /**
     * What the address already says something else with.
     */
    private const array RESERVED = ['page', 'variant', 'q', 'sort'];

    /**
     * The order the goods are in.
     */
    public readonly string $sort;

    /**
     * Whether the number of goods is shown beside each value.
     */
    public readonly bool $counts;

    /**
     * What is on, by the filter's key.
     *
     * @var array<string, mixed>
     */
    private array $values = [];

    /**
     * @var array<string, mixed>
     */
    private array $results = [];

    /**
     * @param  Builder<Model>  $goods  the list before anything is asked of it, public goods of the page's language
     * @param  string  $url  the page's address without a query
     * @param  array<string, Filter>  $filters
     * @param  array<array-key, mixed>  $query  the address's
     * @param  array<string, string>  $kept  what every address of the list and its form carry too: the words of a search
     */
    public function __construct(
        private readonly Builder $goods,
        public readonly ?Category $category,
        private readonly string $url,
        private readonly array $filters,
        array $query,
        public readonly array $kept = [],
    ) {
        $sort = $query['sort'] ?? null;
        $this->sort = is_string($sort) && in_array($sort, self::sortKeys(), true) ? $sort : self::openingSort();
        $this->counts = (bool) config('hata-shop.catalogue.filter_counts', true);

        foreach ($filters as $key => $filter) {
            $value = $filter->read($query, $this);

            if ($value !== null) {
                $this->values[$key] = $value;
            }
        }
    }

    /**
     * The shop's filters in the order of its settings, those that are switched off left out.
     *
     * @return array<string, Filter>
     */
    public static function configured(): array
    {
        $filters = self::all();
        $configured = [];

        foreach (self::rows() as $row) {
            if ($row['on']) {
                $configured[$row['filter']] = $filters[$row['filter']]->look($row['look'])->open($row['open'])->label($row['title'] ?? $filters[$row['filter']]->getLabel());
            }
        }

        return $configured;
    }

    /**
     * Every filter of the shop as the settings list it: the stored rows, then what has appeared since.
     *
     * @return list<array{filter: string, on: bool, look: string, open: bool, title: string|null, titles: array<string, string>}>
     */
    public static function rows(): array
    {
        $filters = self::all();
        $rows = [];

        foreach ((array) config('hata-shop.catalogue.filters') as $stored) {
            $key = is_array($stored) && is_string($stored['filter'] ?? null) ? $stored['filter'] : null;

            if ($key !== null && isset($filters[$key]) && ! isset($rows[$key])) {
                $rows[$key] = self::row($filters[$key], (array) $stored);
            }
        }

        foreach ($filters as $key => $filter) {
            $rows[$key] ??= self::row($filter, []);
        }

        return array_values($rows);
    }

    /**
     * The usual names of every filter there is, by its key.
     *
     * @return array<string, string>
     */
    public static function names(): array
    {
        return array_map(fn (Filter $filter): string => $filter->getLabel(), self::all());
    }

    /**
     * The names in the address a characteristic may not take: what the lists use themselves and the filters in code.
     *
     * @return list<string>
     */
    public static function takenNames(): array
    {
        return self::namesOf(self::inCode());
    }

    /**
     * The filters by their keys, checked.
     *
     * @param  iterable<Filter>  $filters
     * @return array<string, Filter>
     *
     * @throws InvalidArgumentException when a name in the address is not one, is taken or is given twice
     */
    public static function named(iterable $filters): array
    {
        $named = [];
        $taken = self::RESERVED;

        foreach ($filters as $filter) {
            foreach (array_unique([$filter->key, ...$filter->parameters()]) as $name) {
                if (preg_match('/^[a-z][a-z0-9_-]*$/D', $name) !== 1) {
                    throw new InvalidArgumentException("The filter [{$filter->key}] cannot be named [{$name}] in the address: small latin letters, digits, - and _ only.");
                }

                if (in_array($name, $taken, true)) {
                    throw new InvalidArgumentException("The filter [{$filter->key}] cannot be named [{$name}] in the address: the name is taken.");
                }

                $taken[] = $name;
            }

            $named[$filter->key] = $filter;
        }

        return $named;
    }

    /**
     * Narrows the list and puts it in order.
     *
     * @param  Builder<Model>  $goods
     * @return Builder<Model>
     */
    public function apply(Builder $goods): Builder
    {
        return $this->order($this->narrow($goods, $this->values));
    }

    /**
     * What to draw of each filter, in the shop's order.
     *
     * @return list<Offer>
     */
    public function offered(): array
    {
        return $this->results['offered'] ??= array_values(array_filter(array_map(
            fn (Filter $filter): ?Offer => $filter->offer($this, $this->values[$filter->key] ?? null),
            array_values($this->filters),
        )));
    }

    /**
     * How many filters are on; the order is not one.
     */
    public function count(): int
    {
        return count($this->values);
    }

    /**
     * Whether the page is another than its plain address gives: such a one is not for search engines.
     */
    public function isNarrowed(): bool
    {
        return $this->values !== [] || $this->sort !== self::openingSort();
    }

    /**
     * The value of a filter that is on, null when it is off: a list of texts, a pair of amounts, true.
     */
    public function value(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /**
     * What is chosen, in words, each with the address of the page without it.
     *
     * @return list<array{label: string, url: string}>
     */
    public function chosen(): array
    {
        $chosen = [];

        foreach ($this->values as $key => $value) {
            foreach ($this->filters[$key]->chosen($this, $value) as $one) {
                $chosen[] = ['label' => $one['label'], 'url' => $this->url($one['query'])];
            }
        }

        return $chosen;
    }

    /**
     * The orders a buyer may choose, the one the list opens with first.
     *
     * @return array<string, string> a name by its key
     */
    public function sorts(): array
    {
        $sorts = [];

        foreach (self::sortKeys() as $sort) {
            $sorts[$sort] = (string) __("hata-shop::shop.sorts.{$sort}");
        }

        return $sorts;
    }

    /**
     * What the address asks for, with other values in place of some of its own; null takes one out. The page's number is
     * never there: what is asked anew starts from the first.
     *
     * @param  array<string, mixed>  $other
     * @return array<string, mixed>
     */
    public function query(array $other = []): array
    {
        $query = [];

        foreach ($this->values as $key => $value) {
            $query = [...$query, ...$this->filters[$key]->toQuery($value)];
        }

        $query = [...$this->kept, ...$query, 'sort' => $this->sort, ...$other];

        if ($query['sort'] === self::openingSort()) {
            unset($query['sort']);
        }

        return array_filter($query, fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * The page's address with `query()`.
     *
     * @param  array<string, mixed>  $other
     */
    public function url(array $other = []): string
    {
        return $this->address($this->query($other));
    }

    /**
     * The page without a filter, in the same order.
     */
    public function clearUrl(): string
    {
        return $this->address(array_intersect_key($this->query(), ['sort' => true, ...$this->kept]));
    }

    /**
     * The page's address without a query, for a form's `action`.
     */
    public function action(): string
    {
        return $this->url;
    }

    /**
     * The variant a card shows: the one that meets what is asked, else the product's default. In an order by price it is the
     * cheapest, since the goods stand by it.
     */
    public function variantOf(Product $product): ?Variant
    {
        return $this->matched($product) ?? $this->shown($product->activeVariants());
    }

    /**
     * The variant that meets what is asked of one, the first or in an order by price the cheapest; null while nothing is
     * asked of a variant.
     */
    public function matched(Product $product): ?Variant
    {
        $asked = array_filter($this->values, fn (string $key): bool => $this->filters[$key]->isOfVariant(), ARRAY_FILTER_USE_KEY);

        return $asked === [] ? null : $this->shown($product->activeVariants()->filter(
            fn (Variant $variant): bool => array_all($asked, fn (mixed $value, string $key): bool => $this->filters[$key]->fits($variant, $value)),
        ));
    }

    /**
     * @param  Collection<int, Variant>  $variants
     */
    private function shown(Collection $variants): ?Variant
    {
        // what can be bought is shown before what cannot
        $variants = $variants->sortBy(fn (Variant $variant): array => [
            $variant->in_stock ? 0 : 1,
            in_array($this->sort, ['cheap', 'dear'], true) ? $variant->price()->minor : 0,
        ]);

        return $variants->first();
    }

    // What a filter counts its values with.

    /**
     * The goods, narrowed by every filter but one or by none.
     *
     * @return Builder<Model>
     */
    public function products(?Filter $except, bool $narrowed): Builder
    {
        return $this->narrow(clone $this->goods, $narrowed ? $this->valuesBut($except) : []);
    }

    /**
     * What is sold of the goods, a row for each variant with its product joined (`productKey()`): only the variants that
     * meet everything asked of one.
     *
     * @return Builder<Variant>
     */
    public function variants(?Filter $except, bool $narrowed): Builder
    {
        $values = $narrowed ? $this->valuesBut($except) : [];
        $ofProduct = array_filter($values, fn (string $key): bool => ! $this->filters[$key]->isOfVariant(), ARRAY_FILTER_USE_KEY);
        $product = $this->goods->getModel();
        $variants = Variant::query();
        $variants->join($product->getTable(), $product->qualifyColumn('translation_group'), '=', $variants->qualifyColumn('product_group'))
            ->whereIn($this->productKey(), $this->narrow(clone $this->goods, $ofProduct)->select($this->productKey()));
        $this->narrowVariants($variants, $values);

        return $variants;
    }

    /**
     * The products' key, qualified.
     */
    public function productKey(): string
    {
        return $this->goods->getModel()->getQualifiedKeyName();
    }

    /**
     * How many goods have each value of a column of theirs, empty ones left out.
     *
     * @return array<array-key, int>
     */
    public function tallyProducts(string $column, Filter $except, bool $narrowed): array
    {
        return $this->tally($this->products($except, $narrowed), $column);
    }

    /**
     * The same of a variants' column: a product counts once for a value, however many of its variants have it.
     *
     * @return array<array-key, int>
     */
    public function tallyVariants(string $column, Filter $except, bool $narrowed): array
    {
        return $this->tally($this->variants($except, $narrowed), $column);
    }

    /**
     * The bounds of the prices, how many goods are sold and how many of them have an old price; one query for all of it.
     *
     * @return array{lowest: string|null, highest: string|null, goods: int, sale: int}
     */
    public function prices(?Filter $except, bool $narrowed): array
    {
        return $this->remember('prices', $except, $narrowed, function () use ($except, $narrowed): array {
            $variants = $this->variants($except, $narrowed);
            $row = $variants->toBase()->newQuery()
                ->fromSub($variants->select([$variants->qualifyColumn('price'), $variants->qualifyColumn('old_price'), $this->productKey().' as product']), 'sold')
                ->selectRaw('min(price) as lowest, max(price) as highest, count(distinct product) as goods, count(distinct case when old_price is not null then product end) as sale')
                ->first();
            $amount = fn (mixed $value): ?string => $value === null ? null : number_format((float) $value, 2, '.', '');

            return ['lowest' => $amount($row?->lowest), 'highest' => $amount($row?->highest), 'goods' => (int) $row?->goods, 'sale' => (int) $row?->sale];
        });
    }

    /**
     * How many goods there are before anything is asked.
     */
    public function total(): int
    {
        return $this->remember('total', null, false, fn (): int => $this->products(null, false)->toBase()->count());
    }

    /**
     * How many goods have each value of each characteristic, and the bounds of the numbers; one query for all of them while the
     * same filters are on.
     *
     * @return array<int, array{values: array<array-key, int>, goods: int, lowest: string|null, highest: string|null}>
     */
    public function characteristics(?Filter $except, bool $narrowed): array
    {
        return $this->remember('characteristics', $except, $narrowed, function () use ($except, $narrowed): array {
            $index = CharacteristicIndex::TABLE;
            $goods = $this->products($except, $narrowed);
            $category = $goods->qualifyColumn('category_id');
            // the goods are narrowed already, so of the variants only what is asked of one is left to ask
            $variants = Variant::query();
            $this->narrowVariants($variants, $narrowed ? $this->valuesBut($except) : []);
            $only = $narrowed && $except !== null && isset($this->values[$except->key]) ? $except->characteristicId() : null;
            $rows = $goods->toBase()
                ->join($index, "{$index}.product_group", '=', $goods->qualifyColumn('translation_group'))
                ->where(fn (QueryBuilder $query) => $query->whereNull("{$index}.variant_id")
                    ->orWhereIn("{$index}.variant_id", $variants->select($variants->qualifyColumn('id'))->toBase()));

            // the counts without one filter that is on are for that filter alone: the other characteristics are not read
            if ($only !== null) {
                $rows->where("{$index}.characteristic_id", $only);
            }

            foreach (app(Characteristics::class)->all() as $id => $characteristic) {
                $categories = app(Characteristics::class)->categoryIds($characteristic);

                if ($categories !== null) {
                    $rows->where(fn (QueryBuilder $query) => $query->where("{$index}.characteristic_id", '!=', $id)->orWhereIn($category, $categories));
                }
            }

            $rows->select(["{$index}.characteristic_id as characteristic", "{$index}.value as choice", "{$index}.number as number", $this->productKey().' as product']);
            $found = [];

            foreach ($rows->newQuery()->fromSub($rows, 'having_it')->selectRaw('characteristic, choice, count(distinct product) as goods, min(number) as lowest, max(number) as highest')->groupBy('characteristic', 'choice')->get() as $row) {
                $id = (int) $row->characteristic;
                $found[$id] ??= ['values' => [], 'goods' => 0, 'lowest' => null, 'highest' => null];

                if ($row->choice === null) {
                    $found[$id] = [...$found[$id], 'goods' => (int) $row->goods, 'lowest' => self::plain($row->lowest), 'highest' => self::plain($row->highest)];
                } else {
                    $found[$id]['values'][$row->choice] = (int) $row->goods;
                }
            }

            return $found;
        });
    }

    /**
     * What a query gave, asked once for the same filters: with none on, the narrowed and the whole are one.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function remember(string $what, ?Filter $except, bool $narrowed, Closure $read): mixed
    {
        $key = $what.':'.implode(',', $narrowed ? array_keys($this->valuesBut($except)) : []);

        return $this->results[$key] ??= $read();
    }

    /**
     * A stored value as the address holds it.
     */
    public static function text(mixed $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : '');
    }

    /**
     * `1.500` of the database as a buyer types it: `1.5`.
     */
    private static function plain(mixed $number): ?string
    {
        return is_numeric($number) ? (string) round((float) $number, 3) : null;
    }

    /**
     * @param  Builder<Model>  $goods
     * @param  array<string, mixed>  $values
     * @return Builder<Model>
     */
    private function narrow(Builder $goods, array $values): Builder
    {
        $variants = false;

        foreach ($values as $key => $value) {
            if ($this->filters[$key]->isOfVariant()) {
                $variants = true;
            } else {
                $this->filters[$key]->narrow($goods, $value);
            }
        }

        if (! $variants) {
            return $goods;
        }

        // the variants are looked up once: asked again for each of the goods, a few filters over a large catalogue take seconds
        $found = Variant::query();
        $this->narrowVariants($found, $values);

        return $goods->whereIn($goods->qualifyColumn('translation_group'), $found->select($found->qualifyColumn('product_group')));
    }

    /**
     * @param  Builder<Variant>|Builder<Model>  $variants
     * @param  array<string, mixed>  $values
     */
    private function narrowVariants(Builder $variants, array $values): void
    {
        $variants->where($variants->qualifyColumn('is_active'), true);

        foreach ($values as $key => $value) {
            if ($this->filters[$key]->isOfVariant()) {
                $this->filters[$key]->narrow($variants, $value);
            }
        }
    }

    /**
     * By price it is the lowest one a buyer is shown, and what is not sold comes last both ways. An order a buyer chose
     * goes in place of a site's own.
     *
     * @param  Builder<Model>  $goods
     * @return Builder<Model>
     */
    private function order(Builder $goods): Builder
    {
        if ($this->sort !== 'default') {
            $goods->reorder();
        }

        if ($this->sort === 'cheap' || $this->sort === 'dear') {
            // the prices are read once for all the goods and joined, not looked up for each
            $prices = Variant::query();
            $this->narrowVariants($prices, $this->values);
            $prices->toBase()->select('product_group as priced_group')->selectRaw('min(case when in_stock then price end) as lowest_price')->groupBy('product_group');

            if ($goods->getQuery()->columns === null) {
                $goods->select($goods->qualifyColumn('*'));
            }

            return $goods->leftJoinSub($prices, 'lowest_prices', 'lowest_prices.priced_group', '=', $goods->qualifyColumn('translation_group'))
                ->orderByRaw('case when lowest_prices.lowest_price is null then 1 else 0 end')
                ->orderBy('lowest_prices.lowest_price', $this->sort === 'cheap' ? 'asc' : 'desc');
        }

        return match ($this->sort) {
            'name' => $goods->orderBy($goods->qualifyColumn('title')),
            'new' => $goods->orderByDesc($goods->qualifyColumn('published_at')),
            default => $goods,
        };
    }

    /**
     * @param  Builder<Model>|Builder<Variant>  $query
     * @return array<array-key, int>
     */
    private function tally(Builder $query, string $column): array
    {
        $column = $query->qualifyColumn($column);
        $tally = [];
        $rows = $query->toBase()->newQuery()
            ->fromSub($query->whereNotNull($column)->select(["{$column} as value", $this->productKey().' as product']), 'goods')
            ->selectRaw('value, count(distinct product) as goods')
            ->groupBy('value')
            ->get();

        foreach ($rows as $row) {
            if (($value = self::text($row->value)) !== '') {
                $tally[$value] = (int) $row->goods;
            }
        }

        return $tally;
    }

    /**
     * @return array<string, mixed>
     */
    private function valuesBut(?Filter $except): array
    {
        return $except === null ? $this->values : array_diff_key($this->values, [$except->key => true]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function address(array $query): string
    {
        return $query === [] ? $this->url : $this->url.'?'.http_build_query($query);
    }

    /**
     * @return array<string, Filter>
     */
    private static function all(): array
    {
        $filters = self::inCode();
        $taken = self::namesOf($filters);

        foreach (app(Characteristics::class)->all() as $characteristic) {
            // a filter the site has added in code since keeps its name
            if ($characteristic->is_filter && ! in_array($characteristic->code, $taken, true)) {
                $filters[$characteristic->code] = match ($characteristic->kind) {
                    CharacteristicKind::Choice => ChoiceCharacteristicFilter::of($characteristic),
                    CharacteristicKind::Number => NumberCharacteristicFilter::of($characteristic),
                    CharacteristicKind::Flag => FlagCharacteristicFilter::of($characteristic),
                };
            }
        }

        return $filters;
    }

    /**
     * @return array<string, Filter>
     */
    private static function inCode(): array
    {
        $products = app(Resources::class)->byClass(Shop::resource('products'));

        return $products instanceof ProductResource ? self::named($products->publicFilters()) : [];
    }

    /**
     * @param  array<string, Filter>  $filters
     * @return list<string>
     */
    private static function namesOf(array $filters): array
    {
        $names = self::RESERVED;

        foreach ($filters as $filter) {
            $names = [...$names, $filter->key, ...$filter->parameters()];
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<array-key, mixed>  $stored
     * @return array{filter: string, on: bool, look: string, open: bool, title: string|null, titles: array<string, string>}
     */
    private static function row(Filter $filter, array $stored): array
    {
        $titles = [];

        foreach ($stored as $name => $title) {
            if (is_string($name) && str_starts_with($name, 'title_') && is_string($title) && $title !== '') {
                $titles[substr($name, 6)] = $title;
            }
        }

        return [
            'filter' => $filter->key,
            'on' => (bool) ($stored['on'] ?? true),
            'look' => is_string($stored['look'] ?? null) ? $stored['look'] : $filter->look,
            'open' => (bool) ($stored['open'] ?? $filter->open),
            'title' => $titles[app()->getLocale()] ?? null,
            'titles' => $titles,
        ];
    }

    /**
     * @return list<string>
     */
    private static function sortKeys(): array
    {
        $opening = self::openingSort();
        $offered = array_intersect(self::SORTS, (array) config('hata-shop.catalogue.sorts', self::SORTS));

        return [$opening, ...array_values(array_diff($offered, [$opening]))];
    }

    private static function openingSort(): string
    {
        $sort = config('hata-shop.catalogue.sort');

        return is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'default';
    }
}

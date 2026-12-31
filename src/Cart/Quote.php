<?php

namespace HataShop\Cart;

use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceImages;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Shop;
use HataShop\Support\Money;
use Illuminate\Support\Collection;

/**
 * What the chosen variants cost now, by the server's prices alone. Three queries for any number of lines: the variants,
 * their products, the products' pictures (`publicImage`).
 */
final readonly class Quote
{
    public const int MAX_LINES = 50;

    public const int MAX_QUANTITY = 999;

    /**
     * @param  Collection<int, QuoteLine>  $lines  in the order they were asked for
     * @param  list<int>  $gone  the ids that are not sold: unknown, switched off, or of a product with no public page
     */
    private function __construct(public Collection $lines, public array $gone) {}

    /**
     * @param  list<array{id: int, qty: int}>  $items  a variant named twice is one line with the sum
     * @param  bool  $anyStock  what is out of stock too: a manager writes an order, not a buyer
     *
     * @throws InvalidCart
     */
    public static function of(array $items, string $locale, bool $anyStock = false): self
    {
        $quantities = self::quantities($items);
        $variants = $quantities === [] ? new Collection : Variant::query()->whereKey(array_keys($quantities))->where('is_active', true)->when(! $anyStock, fn ($variants) => $variants->where('in_stock', true))->get()->keyBy('id');
        $products = self::sold(array_values(array_unique($variants->pluck('product_group')->all())), $locale);
        $lines = new Collection;
        $gone = [];

        foreach ($quantities as $id => $quantity) {
            $variant = $variants->get($id);
            [$product, $url] = $products[$variant->product_group ?? ''] ?? [null, null];

            if ($variant === null || $product === null) {
                $gone[] = $id;
            } else {
                $lines->push(new QuoteLine($variant, $product, $quantity, $url, $locale));
            }
        }

        return new self($lines, $gone);
    }

    public function total(): Money
    {
        return $this->lines->reduce(fn (Money $sum, QuoteLine $line): Money => $sum->plus($line->total()), new Money(0));
    }

    /**
     * How many things there are, not how many lines.
     */
    public function count(): int
    {
        return (int) $this->lines->sum('quantity');
    }

    /**
     * @param  list<array{id: int, qty: int}>  $items
     * @return array<int, int> quantity by the variant's id
     */
    private static function quantities(array $items): array
    {
        $quantities = [];

        foreach ($items as ['id' => $id, 'qty' => $quantity]) {
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw new InvalidCart('A quantity is a whole number from 1 to '.self::MAX_QUANTITY.'.');
            }

            $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;

            if ($quantities[$id] > self::MAX_QUANTITY) {
                throw new InvalidCart('A variant is ordered up to '.self::MAX_QUANTITY.' times.');
            }
        }

        if (count($quantities) > self::MAX_LINES) {
            throw new InvalidCart('A cart holds up to '.self::MAX_LINES.' lines.');
        }

        return $quantities;
    }

    /**
     * The public product of each group with its address: in the language asked for, else in the site's first language
     * that has one, so a cart outlives a change of language. What it does not hold is not sold.
     *
     * @param  list<string>  $groups
     * @return array<string, array{Product, string}>
     */
    public static function sold(array $groups, string $locale): array
    {
        $resource = app(Resources::class)->byClass(Shop::resource('products'));

        if ($groups === [] || $resource === null) {
            return [];
        }

        // the default language is the first of the active ones
        $languages = array_flip(array_values(array_unique([$locale, ...app(ContentLocales::class)->activeCodes()])));
        $found = [];

        $products = $resource->getPublicEloquentQuery()
            ->whereIn('translation_group', $groups)
            ->whereIn('locale', array_keys($languages))
            ->get()
            ->sortBy(fn ($product): int => $languages[$product->getAttribute('locale')]);

        foreach ($products as $product) {
            if ($product instanceof Product && ! isset($found[$product->translation_group])) {
                $url = $resource->getPublicUrl($product);

                if ($url !== null) {
                    $found[$product->translation_group] = [$product, $url];
                }
            }
        }

        app(ResourceImages::class)->load([[$resource, array_column($found, 0)]]);

        return $found;
    }
}

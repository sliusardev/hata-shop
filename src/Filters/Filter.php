<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing a buyer narrows a list of goods by. It reads its value from the address, narrows the query with it, and says
 * what there is to choose; it holds no value itself (`GoodsFilter` does), so one object serves every request.
 */
abstract class Filter
{
    /**
     * How the values of a list may be drawn.
     */
    public const array LOOKS = ['list', 'buttons', 'swatches', 'dropdown'];

    protected ?string $label = null;

    public string $look = 'list';

    public bool $open = true;

    final public function __construct(public readonly string $key) {}

    /**
     * The name a buyer reads: a text or a translation key.
     */
    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        $label = $this->label ?? "hata-shop::shop.filters.{$this->key}";
        $text = __($label);

        // a manager's word may be the name of a file of translations
        return is_string($text) ? $text : $label;
    }

    /**
     * How the values are drawn, one of `LOOKS`; the shop's settings are written over it.
     */
    public function look(string $look): static
    {
        $this->look = in_array($look, self::LOOKS, true) ? $look : 'list';

        return $this;
    }

    /**
     * Whether its values are in sight from the start.
     */
    public function open(bool $open = true): static
    {
        $this->open = $open;

        return $this;
    }

    /**
     * The names it takes in the address.
     *
     * @return list<string>
     */
    public function parameters(): array
    {
        return [$this->key];
    }

    /**
     * Whether it asks something of the variant and not of the product: one variant then meets everything of the kind.
     */
    public function isOfVariant(): bool
    {
        return false;
    }

    /**
     * The characteristic it looks goods up by, null for any other filter.
     */
    public function characteristicId(): ?int
    {
        return null;
    }

    /**
     * The value the address holds, null when the filter is off or the address makes no sense.
     *
     * @param  array<array-key, mixed>  $query
     */
    abstract public function read(array $query, GoodsFilter $goods): mixed;

    /**
     * @param  Builder<Model>|Builder<Variant>  $query  of the variants when `isOfVariant()`; other tables may be joined, so
     *                                                  columns are qualified
     */
    abstract public function narrow(Builder $query, mixed $value): void;

    /**
     * As `narrow()`, for a variant already read.
     */
    public function fits(Variant $variant, mixed $value): bool
    {
        return true;
    }

    /**
     * What to draw, null when there is nothing to choose. One that is on is always offered, to be taken off.
     */
    abstract public function offer(GoodsFilter $goods, mixed $value): ?Offer;

    /**
     * The value as the address holds it.
     *
     * @return array<string, mixed>
     */
    abstract public function toQuery(mixed $value): array;

    /**
     * What is chosen, in words, each with what is left of the filter's part of the address without it.
     *
     * @return list<array{label: string, query: array<string, mixed>}>
     */
    abstract public function chosen(GoodsFilter $goods, mixed $value): array;
}

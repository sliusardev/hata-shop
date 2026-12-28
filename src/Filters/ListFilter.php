<?php

namespace HataShop\Filters;

/**
 * A filter by some of several values: any of the chosen ones will do. Its value is a list of texts.
 */
abstract class ListFilter extends Filter
{
    private const int MOST = 50;

    /**
     * The values there are and how many goods have each, by the value.
     *
     * @param  bool  $narrowed  whether the other filters are taken into account
     * @return array<array-key, int>
     */
    abstract protected function tally(GoodsFilter $goods, bool $narrowed): array;

    /**
     * The values in the order they are shown, with their names.
     *
     * @param  list<string>  $values
     * @return array<array-key, string>
     */
    abstract protected function names(array $values, GoodsFilter $goods): array;

    /**
     * @return array<array-key, string> a value's `#rrggbb`
     */
    protected function colors(GoodsFilter $goods): array
    {
        return [];
    }

    public function read(array $query, GoodsFilter $goods): mixed
    {
        $asked = array_filter((array) ($query[$this->key] ?? []), is_string(...));
        $asked = array_slice(array_unique($asked), 0, self::MOST);

        // what the goods do not have is left out
        $known = $asked === [] ? [] : array_values(array_filter($asked, fn (string $value): bool => isset($this->tally($goods, false)[$value])));

        return $known === [] ? null : $known;
    }

    public function offer(GoodsFilter $goods, mixed $value): ?Offer
    {
        $all = $this->tally($goods, false);

        if ($value === null && count($all) < 2) {
            return null;
        }

        $counts = $goods->counts ? $this->tally($goods, true) : [];
        $colors = $this->colors($goods);
        $options = [];

        foreach ($this->names(self::values($all), $goods) as $key => $name) {
            $options[] = new Option("{$this->key}[]", (string) $key, $name, $goods->counts ? $counts[$key] ?? 0 : null, in_array((string) $key, (array) $value, true), $colors[$key] ?? null);
        }

        // swatches without colours would be empty squares
        return new Offer($this->key, $this->getLabel(), $this->look === 'swatches' && $colors === [] ? 'buttons' : $this->look, $this->open, $value !== null, $options);
    }

    public function toQuery(mixed $value): array
    {
        return [$this->key => (array) $value];
    }

    public function chosen(GoodsFilter $goods, mixed $value): array
    {
        $chosen = [];

        foreach ($this->names(array_values((array) $value), $goods) as $key => $name) {
            $chosen[] = ['label' => $name, 'query' => [$this->key => array_values(array_diff((array) $value, [(string) $key]))]];
        }

        return $chosen;
    }

    /**
     * An array's keys as texts: PHP makes numbers of `'5'`.
     *
     * @param  array<array-key, mixed>  $tally
     * @return list<string>
     */
    protected static function values(array $tally): array
    {
        return array_map(strval(...), array_keys($tally));
    }
}

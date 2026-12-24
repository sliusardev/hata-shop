<?php

namespace HataShop\Delivery;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use HataShop\Support\MethodSettings;

/**
 * A way the goods reach the buyer (`Shop::deliveryMethods()`). The buyer pays the carrier; nothing here has a price.
 */
abstract class DeliveryMethod implements Entry
{
    use MethodSettings;

    public string|Closure|null $permission {
        get => null;
    }

    public function __construct(public readonly string $key, public readonly int $order = 0) {}

    protected function kind(): string
    {
        return 'delivery';
    }

    abstract public function label(?string $locale = null): string;

    /**
     * The names of what the buyer fills in, in order. Only these are stored.
     *
     * @return list<string>
     */
    abstract public function fields(): array;

    abstract public function fieldLabel(string $field, ?string $locale = null): string;

    /**
     * Laravel's rules by the field's name. The manager settles the delivery by phone, so nothing has to be required.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return array_fill_keys($this->fields(), ['nullable', 'string', 'max:300']);
    }

    /**
     * The delivery in one line, for the order's page and letters.
     *
     * @param  array<string, string>  $data
     */
    public function summary(array $data, ?string $locale = null): string
    {
        $parts = array_filter(array_map(fn (string $field): string => $data[$field] ?? '', $this->fields()), filled(...));

        return $parts === [] ? $this->label($locale) : $this->label($locale).': '.implode(', ', $parts);
    }

    /**
     * What to offer while the buyer types in a field; none by default. The buyer may always type something else.
     *
     * @param  array<string, string>  $refs  the `ref` of what was chosen in the other fields
     * @return list<array{label: string, ref: string|null}>
     */
    public function suggest(string $field, string $query, array $refs, string $locale): array
    {
        return [];
    }

    /**
     * Whether `suggest()` has anything for the field.
     */
    public function suggests(string $field): bool
    {
        return false;
    }
}

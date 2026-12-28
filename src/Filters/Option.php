<?php

namespace HataShop\Filters;

/**
 * One value of a filter as a page draws it.
 */
final readonly class Option
{
    /**
     * @param  string  $name  the input's name, `units[]`
     * @param  int|null  $count  the goods it would show beside the other filters; null when the shop hides the numbers
     * @param  string|null  $color  `#rrggbb`, for a swatch
     */
    public function __construct(
        public string $name,
        public string $value,
        public string $label,
        public ?int $count,
        public bool $selected,
        public ?string $color = null,
    ) {}

    /**
     * Whether choosing it would find nothing. One that is chosen may always be taken off.
     */
    public function isDisabled(): bool
    {
        return $this->count === 0 && ! $this->selected;
    }
}

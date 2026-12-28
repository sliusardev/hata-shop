<?php

namespace HataShop\Filters;

/**
 * What a page draws of one filter: its name, how it looks, and what there is to choose. `options` are the values of a
 * list; a "from" and "to" pair has none, but `from` and `to` as they are typed, with the bounds of what there is.
 */
final readonly class Offer
{
    /**
     * @param  string  $look  `list`, `buttons`, `swatches`, `dropdown` or `range`
     * @param  list<Option>  $options
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $look,
        public bool $open,
        public bool $active,
        public array $options = [],
        public ?string $from = null,
        public ?string $to = null,
        public ?string $lowest = null,
        public ?string $highest = null,
        public string $fromName = '',
        public string $toName = '',
        public ?string $unit = null,
    ) {}
}

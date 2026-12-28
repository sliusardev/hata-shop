<?php

namespace HataShop\Characteristics;

/**
 * One line of a product's characteristics as a page prints it.
 */
final readonly class Fact
{
    /**
     * @param  list<string>  $colors  `#rrggbb` of the values that have one
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $value,
        public array $colors = [],
    ) {}
}

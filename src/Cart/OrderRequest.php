<?php

namespace HataShop\Cart;

use HataShop\Support\Money;

/**
 * What a buyer sends, already validated. It names variants and quantities: the total is only what the buyer saw, to be
 * compared.
 */
final readonly class OrderRequest
{
    public const string CART = 'cart';

    public const string QUICK = 'quick';

    /**
     * @param  string  $key  a UUID the browser makes for one order: sent again, it is the same order
     * @param  self::CART|self::QUICK  $source
     * @param  list<array{id: int, qty: int}>  $items
     * @param  string  $phone  as `Phone::normalize()` writes it
     * @param  array<string, string|null>  $delivery  the method's fields
     * @param  bool  $suspect  the hidden field no person sees was filled in
     * @param  array{terms: ?string, privacy: ?string, tick: bool}|null  $terms  what the buyer was shown under the button
     * @param  int|null  $userId  the signed-in buyer, from the session and never from what the browser sends
     */
    public function __construct(
        public string $key,
        public string $source,
        public string $locale,
        public array $items,
        public Money $seenTotal,
        public string $name,
        public string $phone,
        public ?string $email = null,
        public ?string $deliveryMethod = null,
        public array $delivery = [],
        public ?string $comment = null,
        public ?string $pageUrl = null,
        public ?string $ip = null,
        public ?string $paymentMethod = null,
        public bool $suspect = false,
        public ?int $userId = null,
        public ?array $terms = null,
    ) {}
}
